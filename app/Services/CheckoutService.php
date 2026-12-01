<?php

namespace App\Services;

use App\DTOs\CheckoutDTO;
use App\Events\PagamentoAprovado;
use App\Models\Classes;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\User;
use App\Services\FunnelService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class CheckoutService
{
    public function __construct(
        private readonly AsaasService $asaas
    ) {}

    // ══════════════════════════════════════════════════════════════════════
    // ENTRY POINT
    // ══════════════════════════════════════════════════════════════════════

    public function processar(CheckoutDTO $dto): array
    {
        Log::info('[Checkout] Iniciando processamento', [
            'email'  => $dto->email,
            'curso'  => $dto->classesId,
            'metodo' => $dto->metodoPagamento,
            'valor'  => $dto->valorFinal,
        ]);

        $cookie = request()->cookie('referral');
    
        Log::info('[Checkout] Cookie referral', [
            'cookie_raw'     => $cookie,
            'all_cookies'    => request()->cookies->all(),
            'has_referral'   => request()->hasCookie('referral'),
        ]);

        // ── Preço calculado no servidor (nunca confia no valor do navegador) ──
        $cursos = Classes::whereIn('id', $dto->classesIds)
            ->where('express', '1')
            ->where('status', 'able')
            ->get()
            ->keyBy('id');

        if ($cursos->count() !== count($dto->classesIds)) {
            throw new \RuntimeException('Uma das minisséries do carrinho não está mais disponível. Remova-a e tente novamente.');
        }

        $total = round($cursos->sum(fn (Classes $c) => $c->preco_venda), 2);

        if ($total <= 0) {
            Log::error('[Checkout] Curso sem preço', ['cursos' => $dto->classesIds]);
            throw new \RuntimeException('Não foi possível calcular o valor do pedido. Entre em contato.');
        }

        if (abs($total - $dto->valorFinal) > 0.01) {
            Log::warning('[Checkout] Valor enviado diverge do preço', [
                'enviado'  => $dto->valorFinal,
                'esperado' => $total,
                'cursos'   => $dto->classesIds,
            ]);
            throw new \RuntimeException('O valor do pedido foi atualizado para R$ ' . number_format($total, 2, ',', '.') . '. Recarregue a página e tente novamente.');
        }

        $dto = $dto->comValores($total, 0, $total);

        $student = $this->resolverAluno($dto);

        $matriculaExistente = Enrollment::where('student_id', $student->id)
            ->whereIn('classes_id', $dto->classesIds)
            ->whereIn('status', ['checked', 'scheduled_billing'])
            ->first();

        if ($matriculaExistente) {
            $titulo = $cursos->get($matriculaExistente->classes_id)?->title;
            throw new \RuntimeException('Você já possui matrícula ativa na minissérie "' . $titulo . '". Remova-a do carrinho e tente novamente.');
        }

        $externalRef    = 'unyflex_' . $student->id . '_' . $dto->classesId . '_' . time();
        $cardNumberFull = preg_replace('/\D/', '', request()->input('card_number', ''));
        $cvv            = request()->input('card_cvv', '');

        // ── Lê a carteira do cookie de referral ───────────────────────────
        // Prioridade: 1) cookie referral, 2) "Matrícula automatica ASAAS"
        $wallet = $this->resolverWallet();

        Log::info('[Checkout] Wallet resolvida', ['wallet' => $wallet]);
        FunnelService::registrar('pagamento', $dto->classesId);
        return DB::transaction(function () use ($dto, $cursos, $student, $externalRef, $cardNumberFull, $cvv, $wallet) {

            $customer   = $this->asaas->findOrCreateCustomer($dto);
            $customerId = $customer['id'];

            if (!$student->fingerprint || !str_starts_with((string) $student->fingerprint, 'cus_')) {
                $student->fingerprint = $customerId;
                $student->save();
            }

            $payment = $this->asaas->createPayment($customerId, $dto, $externalRef, $cardNumberFull, $cvv);

            $statusMatricula = $this->resolverStatusMatricula($dto->metodoPagamento, $payment['status'] ?? '');

            // Uma matrícula por minissérie do carrinho, todas com o mesmo
            // transaction_code (webhook e polling confirmam todas juntas).
            $matriculas = [];
            foreach ($dto->classesIds as $classesId) {
                $preco = $cursos->get($classesId)->preco_venda;

                $enrollment = Enrollment::create([
                    'student_id'       => $student->id,
                    'classes_id'       => $classesId,
                    'modality'         => 'minisserie',
                    'status'           => $statusMatricula,
                    'value'            => $preco,
                    'discount'         => 0,
                    'final_value'      => $preco,
                    'payment_method'   => $this->formatarMetodo($dto->metodoPagamento),
                    'transaction_code' => $payment['id']                     ?? null,
                    'invoice'          => $payment['invoiceUrl']             ?? ($payment['pixCopiaECola'] ?? null),
                    'payment_slip'     => $payment['bankSlipUrl']            ?? ($payment['identificationField'] ?? null),
                    'start_date'       => now()->toDateString(),
                    'end_date'         => now()->addYear()->toDateString(),
                    'plano'            => 'Anual',
                    'wallet'           => $wallet,  // ← vendedor do cookie ou padrão
                    'log'              => 'checkout_automatico',
                ]);
                $matriculas[] = $enrollment;

                if ($statusMatricula === 'checked') {
                    FunnelService::registrar('converteu', $classesId);
                }
                Log::info('[Checkout] Matrícula criada', [
                    'enrollment_id' => $enrollment->id,
                    'classes_id'    => $classesId,
                    'status'        => $statusMatricula,
                    'payment_id'    => $payment['id'] ?? null,
                    'wallet'        => $wallet,
                ]);
            }

            if ($dto->metodoPagamento === 'CREDIT_CARD'
                && in_array($payment['status'] ?? '', ['CONFIRMED', 'RECEIVED'])) {
                foreach ($matriculas as $enrollment) {
                    event(new PagamentoAprovado($enrollment, $student, $payment));
                }
            }

            return $this->montarResposta($dto, $matriculas[0], $payment);
        });
    }

    // ══════════════════════════════════════════════════════════════════════
    // WALLET — resolve pelo cookie de referral
    // ══════════════════════════════════════════════════════════════════════

    private function resolverWallet(): string
    {
        $cookie = request()->cookie('referral');

        if ($cookie && strlen(trim($cookie)) > 0) {
            // Verifica se o token corresponde a um usuário comercial ativo
            $vendedor = User::where('power', 13)
                ->where(fn ($q) => $q
                    ->where('name', trim($cookie))                // token = nome
                    ->orWhereRaw('LOWER(name) = ?', [strtolower(trim($cookie))])
                )
                ->first();

            if ($vendedor) {
                return $vendedor->name;
            }

            // Se não achou usuário mas o token existe, usa o token mesmo
            // (pode ser que o vendedor use token customizado no futuro)
            return trim($cookie);
        }

        return 'Matrícula automatica ASAAS';
    }

    // ══════════════════════════════════════════════════════════════════════
    // ALUNO
    // ══════════════════════════════════════════════════════════════════════

    private function resolverAluno(CheckoutDTO $dto): Student
    {
        // Busca por CPF primeiro, depois por email
        $student = Student::where('cpf', $dto->cpf)->first()
                ?? Student::where('email', $dto->email)->first();
    
        if ($student) {
            // Atualiza email se o CPF bateu mas email mudou
            if ($student->email !== $dto->email) {
                $student->email = $dto->email;
                $student->save();
            }
    
            Log::info('[Checkout] Aluno existente reutilizado', ['id' => $student->id]);
            $this->garantirUser($student, $dto);
            return $student;
        }
    
        $student = Student::create([
            'name'       => $dto->nome,
            'email'      => $dto->email,
            'cpf'        => $dto->cpf,
            'phone'      => $dto->whatsapp,
            'entidade'   => $dto->orgao,
            'password'   => Hash::make($dto->cpf),
            'status'     => 'able',
            'minisserie' => '1',
        ]);
    
        User::create([
            'name'       => $dto->nome,
            'email'      => $dto->email,
            'cpf'        => $dto->cpf,
            'password'   => Hash::make($dto->cpf),
            'student_id' => $student->id,
            'setor'      => $dto->orgao,
            'power'      => 1,
        ]);
    
        Log::info('[Checkout] Novo aluno criado', ['id' => $student->id]);
        return $student;
    }
    
    private function garantirUser(Student $student, CheckoutDTO $dto): void
    {
        $user = User::where('student_id', $student->id)->first()
             ?? User::where('email', $student->email)->first()
             ?? User::where('cpf', $dto->cpf)->first();
    
        if ($user) {
            // Atualiza email e CPF se mudaram
            $dirty = false;
            if ($user->email !== $dto->email) { $user->email = $dto->email; $dirty = true; }
            if ($user->cpf   !== $dto->cpf)   { $user->cpf   = $dto->cpf;   $dirty = true; }
            if (!$user->student_id)            { $user->student_id = $student->id; $dirty = true; }
            if ($dirty) $user->save();
            return;
        }
    
        // Cria novo user somente se não existe nenhum vínculo
        User::create([
            'name'       => $dto->nome,
            'email'      => $dto->email,
            'cpf'        => $dto->cpf,
            'password'   => Hash::make($dto->cpf),
            'student_id' => $student->id,
            'power'      => 1,
        ]);
    }

    // ══════════════════════════════════════════════════════════════════════
    // HELPERS
    // ══════════════════════════════════════════════════════════════════════

    private function resolverStatusMatricula(string $metodo, string $asaasStatus): string
    {
        if ($metodo === 'CREDIT_CARD' && in_array($asaasStatus, ['CONFIRMED', 'RECEIVED'])) {
            return 'checked';
        }
        return 'not_checked';
    }

    private function formatarMetodo(string $metodo): string
    {
        return match ($metodo) {
            'CREDIT_CARD' => 'Cartão de crédito',
            'PIX'         => 'PIX',
            'BOLETO'      => 'Boleto',
            default       => $metodo,
        };
    }

    private function montarResposta(CheckoutDTO $dto, Enrollment $enrollment, array $payment): array
    {
        $base = [
            'success'       => true,
            'enrollment_id' => $enrollment->id,
            'status'        => $enrollment->status,
            'metodo'        => $dto->metodoPagamento,
            'valor'         => $dto->valorFinal,
            'payment_id'    => $payment['id'] ?? null,
        ];

        return match ($dto->metodoPagamento) {
            'PIX' => array_merge($base, [
                'pix_qrcode'     => $payment['pixQrCode']         ?? null,
                'pix_copia_cola' => $payment['pixCopiaECola']     ?? null,
                'pix_expiracao'  => $payment['pixExpirationDate'] ?? null,
                'mensagem'       => 'PIX gerado! Escaneie o QR Code ou copie o código abaixo.',
            ]),
            'BOLETO' => array_merge($base, [
                'boleto_url'          => $payment['bankSlipUrl']         ?? ($payment['invoiceUrl'] ?? null),
                'boleto_linha'        => $payment['identificationField'] ?? ($payment['nossoNumero'] ?? null),
                'boleto_nosso_numero' => $payment['nossoNumero']         ?? null,
                'boleto_barcode'      => $payment['barCode']             ?? null,
                'boleto_vencimento'   => $payment['dueDate']             ?? null,
                'installment_id'      => $payment['installmentId']       ?? null,
                'mensagem'            => 'Boleto gerado! Pague até o vencimento para liberar seu acesso.',
            ]),
            'CREDIT_CARD' => array_merge($base, [
                'aprovado'    => in_array($payment['status'] ?? '', ['CONFIRMED', 'RECEIVED']),
                'invoice_url' => $payment['invoiceUrl'] ?? null,
                'mensagem'    => 'Pagamento aprovado! Seu acesso já está liberado.',
                // Assinante vigente volta para a área do assinante; aluno comum, para o AVA.
                'redirect'    => optional(Student::find($enrollment->student_id))->isAssinante() ? route('assinante.home') : route('dashboard'),
            ]),
            default => $base,
        };
    }
}
