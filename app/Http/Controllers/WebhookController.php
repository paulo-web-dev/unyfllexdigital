<?php

namespace App\Http\Controllers;

use App\Events\PagamentoAprovado;
use App\Models\Enrollment;
use App\Models\Student;
use App\Services\Fornecedores\PagamentoPropostaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    // ── POST /webhooks/asaas ────────────────────────────────────────────
    public function asaas(Request $request)
    {
        // Valida o token do header (o mesmo cadastrado no webhook do painel do Asaas). Falha fechado:
        // sem token configurado, nenhuma chamada é aceita. Comparação em tempo constante.
        $token    = (string) config('asaas.webhook_token');
        $recebido = (string) $request->header('asaas-access-token', '');
        if ($token === '' || $recebido === '' || ! hash_equals($token, $recebido)) {
            Log::warning('[Webhook] Token inválido ou não configurado', ['ip' => $request->ip(), 'configurado' => $token !== '']);
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $payload = $request->all();
        $evento  = $payload['event']   ?? null;
        $payment = $payload['payment'] ?? null;

        Log::info('[Webhook] Evento recebido', ['event' => $evento, 'payment_id' => $payment['id'] ?? null]);

        // Cobrança de proposta do módulo Fornecedores (009): tratada só lá e SEMPRE 200 depois de gravar o
        // evento (falha fica registrada; 15 falhas seguidas pausariam a fila do Asaas, inclusive das minisséries).
        if (is_array($payment) && $this->ehDasPropostas($payload)) {
            $r = $this->propostas()->processarEvento($payload);
            Log::info('[Webhook] Evento de proposta', ['event' => $evento, 'situacao' => $r['situacao']]);

            return response()->json(['received' => true]);
        }

        match($evento) {
            'PAYMENT_CONFIRMED', 'PAYMENT_RECEIVED' => $this->confirmarPagamento($payment),
            'PAYMENT_OVERDUE'                       => $this->marcarVencido($payment),
            'PAYMENT_DELETED', 'PAYMENT_REFUNDED'   => $this->cancelarMatricula($payment),
            default => Log::info('[Webhook] Evento ignorado', ['event' => $evento]),
        };

        return response()->json(['received' => true]);
    }

    /** Nunca derruba o fluxo das minisséries: qualquer falha aqui = "não é de proposta". */
    private function ehDasPropostas(array $payload): bool
    {
        try {
            return (bool) $this->propostas()?->ehDasPropostas($payload);
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /** Serviço das propostas; null se não puder ser montado (o fluxo das minisséries nunca depende dele). */
    private function propostas(): ?PagamentoPropostaService
    {
        try {
            return app(PagamentoPropostaService::class);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    // ──────────────────────────────────────────────────────────────────────

    private function confirmarPagamento(array $payment): void
    {
        // Um pagamento pode cobrir várias minisséries (uma matrícula por curso).
        $matriculas = Enrollment::where('transaction_code', $payment['id'])->get();
        if ($matriculas->isEmpty()) {
            Log::warning('[Webhook] Matrícula não encontrada', ['payment_id' => $payment['id']]);
            return;
        }

        foreach ($matriculas as $enrollment) {
            if ($enrollment->status === 'checked') {
                Log::info('[Webhook] Matrícula já confirmada, ignorando', ['id' => $enrollment->id]);
                continue;
            }

            $enrollment->status = 'checked';
            $enrollment->save();

            $student = Student::find($enrollment->student_id);

            Log::info('[Webhook] Matrícula confirmada via webhook', [
                'enrollment_id' => $enrollment->id,
                'student_id'    => $enrollment->student_id,
            ]);

            // Dispara evento para enviar e-mail, liberar acesso, etc.
            event(new PagamentoAprovado($enrollment, $student, $payment));
        }
    }

    private function marcarVencido(array $payment): void
    {
        foreach (Enrollment::where('transaction_code', $payment['id'])->get() as $enrollment) {
            $enrollment->status = 'not_checked';
            $enrollment->log    = 'boleto_vencido_' . now()->toDateString();
            $enrollment->save();

            Log::info('[Webhook] Boleto vencido', ['enrollment_id' => $enrollment->id]);
        }
    }

    private function cancelarMatricula(array $payment): void
    {
        foreach (Enrollment::where('transaction_code', $payment['id'])->get() as $enrollment) {
            $enrollment->status      = 'canceled';
            $enrollment->canceledLog = 'cancelado_via_asaas_' . now()->toDateString();
            $enrollment->save();

            Log::info('[Webhook] Matrícula cancelada via webhook', ['enrollment_id' => $enrollment->id]);
        }
    }
}
