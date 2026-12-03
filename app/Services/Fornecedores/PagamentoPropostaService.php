<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\AsaasEvento;
use App\Models\Fornecedores\Empresa;
use App\Models\Fornecedores\Execucao;
use App\Models\Fornecedores\Lead;
use App\Models\Fornecedores\LeadAtividade;
use App\Models\Fornecedores\Pagamento;
use App\Models\Fornecedores\Proposta;
use App\Models\Fornecedores\Usuario;
use App\Services\AsaasService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Pagamento das propostas pelo Asaas (009).
 *
 * Por que não um link único do Asaas: uma cobrança tem um só billingType e o "discount" do Asaas vale
 * para a cobrança inteira (por prazo), não só para o Pix. Então o cliente escolhe a forma na NOSSA
 * página (/proposta/{token}/pagar) e a cobrança é criada sob demanda:
 *   Pix à vista (valor do Pix do snapshot) · Cartão 1x a 10x sem juros (o pagador digita o cartão na
 *   invoiceUrl do Asaas; nada de cartão passa por aqui) · Boleto à vista (hoje + N dias úteis).
 *
 * Valores SEMPRE do snapshot da proposta, em centavos, calculados aqui. Nada do navegador vale.
 * externalReference = número da proposta + "-P" + id local (ex.: PROP-FORN-2026-0007-P12).
 *
 * Webhook: o WebhookController (único, POST /webhooks/asaas) desvia para processarEvento() quando o
 * pagamento é nosso. Confirmação → proposta paga (PropostaService::pagar, lead matriculado e vendas
 * recalculadas) + cobranças irmãs removidas no Asaas. Vencido → alerta ao vendedor. Estorno, chargeback
 * e remoção fora do sistema → alerta ao admin, sem desfazer a venda. Evento repetido (mesmo id) é ignorado.
 */
class PagamentoPropostaService
{
    public const PREFIXO = 'PROP-FORN-';

    /** Propostas que aceitam pagamento (expirada aceita, como no "Marcar como paga"). */
    public const STATUS_PAGAVEIS = ['pronta', 'enviada', 'visualizada', 'aceita', 'expirada'];

    public const EVENTOS_CONFIRMACAO = ['PAYMENT_CONFIRMED', 'PAYMENT_RECEIVED'];

    /** Eventos que só registram e alertam o admin (nunca desfazem a venda). */
    public const EVENTOS_ESTORNO = ['PAYMENT_REFUNDED', 'PAYMENT_PARTIALLY_REFUNDED', 'PAYMENT_REFUND_IN_PROGRESS'];

    public const EVENTOS_CHARGEBACK = ['PAYMENT_CHARGEBACK_REQUESTED', 'PAYMENT_CHARGEBACK_DISPUTE', 'PAYMENT_AWAITING_CHARGEBACK_REVERSAL'];

    /** Status do Asaas que significam dinheiro confirmado (consulta manual "Atualizar status"). */
    public const STATUS_ASAAS_PAGOS = ['CONFIRMED', 'RECEIVED', 'RECEIVED_IN_CASH'];

    public function __construct(
        private AsaasService $asaas,
        private PropostaService $propostas,
        private ConfigService $config,
        private AtividadeService $atividades,
    ) {}

    // ================================================================ opções e valores

    /**
     * Valores da página, em centavos, a partir do snapshot. Lança se o snapshot estiver zerado ou
     * divergente das colunas da proposta (alguém mexeu no banco: não cobra nada).
     *
     * @return array{final:int, pix:int, pix_aplicavel:bool, pix_percentual:float, parcelas_max:int, parcelas:array<int,array{parcela:int,ultima:int}>, boleto_vencimento:string}
     */
    public function opcoes(Proposta $p): array
    {
        $v = (array) (($p->snapshot ?? [])['valores'] ?? []);
        $final = (int) ($v['final'] ?? 0);
        $pix = (int) ($v['pix'] ?? 0);
        if ($final <= 0 || $pix <= 0 || $pix > $final) {
            throw new InvalidArgumentException('Esta proposta está sem valor válido. Fale com o seu consultor.');
        }
        if ($final !== PropostaPrecoService::centavos($p->valor_final) || $pix !== PropostaPrecoService::centavos($p->valor_pix)) {
            throw new InvalidArgumentException('Os valores desta proposta não conferem. Fale com o seu consultor.');
        }
        $max = max(1, min((int) config('fornecedores.pagamentos.parcelas_max', 10), (int) ($v['parcelas'] ?? 10)));
        $parcelas = [];
        for ($n = 1; $n <= $max; $n++) {
            $parcelas[$n] = self::parcelamento($final, $n);
        }

        return [
            'final' => $final,
            'pix' => $pix,
            'pix_aplicavel' => (bool) ($v['pix_aplicavel'] ?? false) && $pix < $final,
            'pix_percentual' => (float) ($v['pix_percentual'] ?? 0),
            'parcelas_max' => $max,
            'parcelas' => $parcelas,
            'boleto_vencimento' => $this->vencimento('boleto')->toDateString(),
        ];
    }

    /** Valor que será cobrado (centavos) para a forma escolhida. */
    public function valorDa(array $opcoes, string $forma): int
    {
        return $forma === 'pix' ? $opcoes['pix'] : $opcoes['final'];
    }

    /** Como o Asaas divide com totalValue: parcelas iguais (arredondadas para baixo) e a diferença na última. */
    public static function parcelamento(int $total, int $n): array
    {
        $parcela = intdiv($total, $n);

        return ['parcela' => $parcela, 'ultima' => $total - $parcela * ($n - 1)];
    }

    /** Motivo pelo qual a proposta não aceita pagamento, ou null. */
    public function bloqueio(Proposta $p): ?string
    {
        return match (true) {
            $p->status === 'paga' => 'Esta proposta já está paga. Obrigado!',
            $p->status === 'cancelada' => 'Esta proposta foi cancelada. Fale com o seu consultor.',
            $p->status === 'recusada' => 'Esta proposta foi encerrada. Fale com o seu consultor para receber uma nova.',
            in_array($p->status, ['rascunho', 'aguardando_aprovacao'], true) => 'Esta proposta ainda não está liberada para pagamento.',
            ! in_array($p->status, self::STATUS_PAGAVEIS, true) => 'Esta proposta não aceita pagamento.',
            default => null,
        };
    }

    // ================================================================ vencimento

    /** Boleto: hoje + N dias úteis (sem fim de semana nem feriado fixo). Pix/cartão: amanhã. Nunca depois da última data de venda. */
    public function vencimento(string $forma, ?Carbon $hoje = null): Carbon
    {
        $hoje = ($hoje ?? Tempo::agora())->copy()->startOfDay();
        $cfg = (array) config('fornecedores.pagamentos');
        if ($forma === 'boleto') {
            $d = self::somarDiasUteis($hoje, max(1, (int) ($cfg['boleto_dias_uteis'] ?? 3)), (array) ($cfg['feriados'] ?? []));
        } else {
            $d = $hoje->copy()->addDays(max(0, (int) ($cfg['pix_cartao_dias'] ?? 1)));
        }
        $limite = Carbon::parse($this->config->comercial()['ultima_data_venda'], Tempo::TZ)->startOfDay();
        if ($d->gt($limite)) {
            $d = $limite;
        }
        if ($d->lt($hoje)) {
            throw new InvalidArgumentException('O período de inscrições terminou em '.$limite->format('d/m/Y').'. Fale com o seu consultor.');
        }

        return $d;
    }

    public static function somarDiasUteis(Carbon $inicio, int $dias, array $feriados): Carbon
    {
        $d = $inicio->copy();
        while ($dias > 0) {
            $d->addDay();
            if (! self::diaUtil($d, $feriados)) {
                continue;
            }
            $dias--;
        }

        return $d;
    }

    public static function diaUtil(Carbon $d, array $feriados): bool
    {
        return ! $d->isWeekend() && ! in_array($d->format('d/m'), $feriados, true);
    }

    // ================================================================ pagador

    /**
     * Normaliza e valida os dados do pagador. Lança InvalidArgumentException com a mensagem do campo.
     *
     * @return array{nome:string, cpf_cnpj:string, email:string, telefone:string}
     */
    public static function pagador(array $d): array
    {
        $nome = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($d['nome'] ?? ''))), 0, 150);
        $doc = preg_replace('/\D/', '', (string) ($d['cpf_cnpj'] ?? ''));
        $email = mb_strtolower(trim((string) ($d['email'] ?? '')));
        $tel = preg_replace('/\D/', '', (string) ($d['telefone'] ?? ''));
        if (strlen($tel) > 11 && str_starts_with($tel, '55')) {
            $tel = substr($tel, 2);
        }
        if (mb_strlen($nome) < 3) {
            throw new InvalidArgumentException('Informe o nome ou a razão social de quem vai pagar.');
        }
        if (! self::cpfValido($doc) && ! self::cnpjValido($doc)) {
            throw new InvalidArgumentException('CPF ou CNPJ inválido. Confira os números.');
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
            throw new InvalidArgumentException('Informe um e-mail válido.');
        }
        if (strlen($tel) < 10 || strlen($tel) > 11) {
            throw new InvalidArgumentException('Informe um telefone com DDD.');
        }

        return ['nome' => $nome, 'cpf_cnpj' => $doc, 'email' => $email, 'telefone' => $tel];
    }

    public static function cpfValido(string $cpf): bool
    {
        if (! preg_match('/^\d{11}$/', $cpf) || preg_match('/^(\d)\1{10}$/', $cpf)) {
            return false;
        }
        for ($t = 9; $t < 11; $t++) {
            $s = 0;
            for ($i = 0; $i < $t; $i++) {
                $s += (int) $cpf[$i] * (($t + 1) - $i);
            }
            if ((int) $cpf[$t] !== ((10 * $s) % 11) % 10) {
                return false;
            }
        }

        return true;
    }

    public static function cnpjValido(string $cnpj): bool
    {
        if (! preg_match('/^\d{14}$/', $cnpj) || preg_match('/^(\d)\1{13}$/', $cnpj)) {
            return false;
        }
        foreach ([12, 13] as $t) {
            $pesos = $t === 12 ? [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2] : [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
            $s = 0;
            for ($i = 0; $i < $t; $i++) {
                $s += (int) $cnpj[$i] * $pesos[$i];
            }
            $r = $s % 11;
            if ((int) $cnpj[$t] !== ($r < 2 ? 0 : 11 - $r)) {
                return false;
            }
        }

        return true;
    }

    /** Pré-preenchimento: empresa do lead (razão social e CNPJ), contato do lead e o último pagador usado. */
    public function pagadorSugerido(Proposta $p): array
    {
        $lead = $p->lead()->with('empresa')->first();
        $ultimo = Pagamento::where('proposta_id', $p->id)->orderByDesc('id')->first();
        $empresa = $lead?->empresa;

        return [
            'nome' => $ultimo->pagador_nome ?? ($empresa?->razao_social ?: ($lead?->empresa_nome_informada ?: ($lead?->contato_nome ?? ''))),
            'cpf_cnpj' => $ultimo->pagador_cpf_cnpj ?? ($empresa?->cnpj ?? ''),
            'email' => $ultimo->pagador_email ?? (($lead?->principal()?->email ?: $lead?->contato_email) ?: ($empresa?->email ?? '')),
            'telefone' => $ultimo->pagador_telefone ?? (($lead?->principal()?->telefoneValido() ?: $lead?->contato_whatsapp) ?: ($empresa?->telefone ?? '')),
        ];
    }

    // ================================================================ criar a cobrança

    /**
     * O cliente escolheu a forma: reaproveita a cobrança pendente igual (mesma forma, parcelas, valor e
     * pagador) ou cria cliente + cobrança no Asaas. A linha da proposta fica travada (FOR UPDATE) até o
     * fim: dois cliques não criam duas cobranças. Devolve o pagamento (com invoice_url).
     */
    public function pagar(Proposta $proposta, string $forma, int $parcelas, array $dadosPagador): Pagamento
    {
        if (! array_key_exists($forma, Pagamento::BILLING)) {
            throw new InvalidArgumentException('Escolha a forma de pagamento.');
        }
        $pagador = self::pagador($dadosPagador);
        $inicio = now();

        try {
            $resultado = DB::transaction(function () use ($proposta, $forma, $parcelas, $pagador) {
                $p = Proposta::whereKey($proposta->id)->lockForUpdate()->first();
                $this->propostas->atualizarExpiracao($p);
                if ($motivo = $this->bloqueio($p)) {
                    throw new InvalidArgumentException($motivo);
                }
                $op = $this->opcoes($p);
                $parcelas = $forma === 'cartao' ? $parcelas : 1;
                if ($parcelas < 1 || $parcelas > $op['parcelas_max']) {
                    throw new InvalidArgumentException("Escolha de 1 a {$op['parcelas_max']} parcelas.");
                }
                $valor = $this->valorDa($op, $forma);
                $vencimento = $this->vencimento($forma);

                $igual = Pagamento::where('proposta_id', $p->id)->where('status', 'pendente')->where('forma', $forma)
                    ->where('parcelas', $parcelas)->where('valor_centavos', $valor)->where('pagador_cpf_cnpj', $pagador['cpf_cnpj'])
                    ->whereNotNull('invoice_url')->whereDate('vencimento', '>=', Tempo::hoje())->orderByDesc('id')->first();
                if ($igual) {
                    return ['pagamento' => $igual, 'reaproveitado' => true];
                }

                $lead = Lead::with('empresa')->find($p->lead_id);
                $pg = Pagamento::create([
                    'proposta_id' => $p->id, 'lead_id' => $p->lead_id, 'forma' => $forma, 'parcelas' => $parcelas,
                    'valor_centavos' => $valor, 'external_reference' => 'TMP-'.bin2hex(random_bytes(8)), 'status' => 'pendente',
                    'vencimento' => $vencimento->toDateString(), 'pagador_nome' => $pagador['nome'], 'pagador_cpf_cnpj' => $pagador['cpf_cnpj'],
                    'pagador_email' => $pagador['email'], 'pagador_telefone' => $pagador['telefone'],
                ]);
                $pg->external_reference = self::referencia($p, $pg);
                $pg->save();

                $cliente = $this->cliente($lead, $pagador);
                $cobranca = $this->asaas->criarCobranca($this->payloadCobranca($p, $pg, $cliente, $vencimento));
                if (empty($cobranca['id']) || empty($cobranca['invoiceUrl'])) {
                    throw new RuntimeException('Asaas: cobrança criada sem id ou sem invoiceUrl.');
                }
                $pg->forceFill([
                    'asaas_customer_id' => $cliente, 'asaas_payment_id' => $cobranca['id'], 'asaas_installment_id' => $cobranca['installment'] ?? null,
                    'invoice_url' => mb_substr((string) $cobranca['invoiceUrl'], 0, 255), 'status_asaas' => $cobranca['status'] ?? null,
                ])->save();
                $this->atividade($p, null, "Cliente gerou cobrança no Asaas: {$pg->formaLabel()} · ".PropostaPrecoService::brl($valor)." ({$pg->external_reference})");

                return ['pagamento' => $pg, 'reaproveitado' => false];
            }, 1);
        } catch (InvalidArgumentException $e) {
            throw $e;
        } catch (Throwable $e) {
            $this->execucao('asaas:criar_cobranca', $proposta->id, Execucao::ERRO, ['forma' => $forma, 'parcelas' => $parcelas], $e->getMessage(), $inicio);
            report($e);

            throw new RuntimeException('Não foi possível gerar a cobrança agora. Tente de novo em alguns minutos ou fale com o seu consultor.', 0, $e);
        }

        $pg = $resultado['pagamento'];
        $this->execucao('asaas:criar_cobranca', $proposta->id, Execucao::SUCESSO, [
            'pagamento_id' => $pg->id, 'forma' => $pg->forma, 'parcelas' => $pg->parcelas, 'valor_centavos' => $pg->valor_centavos,
            'asaas_payment_id' => $pg->asaas_payment_id, 'reaproveitado' => $resultado['reaproveitado'],
        ], null, $inicio);

        return $pg;
    }

    public static function referencia(Proposta $p, Pagamento $pg): string
    {
        return $p->numero.'-P'.$pg->id;
    }

    /**
     * Cliente do Asaas: o guardado no lead/empresa (se ainda existir e for do mesmo CPF/CNPJ), senão
     * o encontrado por cpfCnpj (sem alterar nada nele), senão um novo. O id fica no lead e, quando o
     * documento é o CNPJ da empresa do lead, na empresa também.
     */
    private function cliente(Lead $lead, array $pagador): string
    {
        $doc = $pagador['cpf_cnpj'];
        $empresa = $lead->empresa;
        $id = null;
        foreach (array_unique(array_filter([$lead->asaas_customer_id, $empresa?->asaas_customer_id])) as $guardado) {
            $c = $this->asaas->cliente($guardado);
            if ($c && preg_replace('/\D/', '', (string) ($c['cpfCnpj'] ?? '')) === $doc) {
                $id = $c['id'];
                break;
            }
        }
        if (! $id) {
            $id = $this->asaas->buscarClientePorCpfCnpj($doc)['id'] ?? null;
        }
        if (! $id) {
            $novo = $this->asaas->criarCliente([
                'name' => $pagador['nome'],
                'cpfCnpj' => $doc,
                'email' => $pagador['email'],
                'mobilePhone' => $pagador['telefone'],
                'externalReference' => 'FORN-LEAD-'.$lead->id,
                // só nos clientes que NÓS criamos; cliente existente não é alterado
                'notificationDisabled' => ! (bool) config('fornecedores.pagamentos.notificar_cliente', false),
            ]);
            $id = $novo['id'] ?? null;
            if (! $id) {
                throw new RuntimeException('Asaas: cliente criado sem id.');
            }
        }
        $lead->forceFill(['asaas_customer_id' => $id])->save();
        if ($empresa && $empresa->cnpj === $doc && $empresa->asaas_customer_id !== $id) {
            $empresa->forceFill(['asaas_customer_id' => $id])->save();
        }

        return $id;
    }

    private function payloadCobranca(Proposta $p, Pagamento $pg, string $cliente, Carbon $vencimento): array
    {
        $s = (array) $p->snapshot;
        $dados = [
            'customer' => $cliente,
            'billingType' => Pagamento::BILLING[$pg->forma],
            'dueDate' => $vencimento->toDateString(),
            'description' => mb_substr(config('imersao_sejafornecedor.nome').' · '.($s['imersao']['evento']['datas_curtas'] ?? '')
                ." · Proposta {$p->numero} · {$p->participantes} participante(s)", 0, 500),
            'externalReference' => $pg->external_reference,
        ];
        if ($pg->forma === 'cartao' && $pg->parcelas > 1) {
            // Só totalValue (com installmentValue junto o Asaas recusa); a diferença do arredondamento vai na última parcela.
            $dados['installmentCount'] = $pg->parcelas;
            $dados['totalValue'] = PropostaPrecoService::reais($pg->valor_centavos);
        } else {
            $dados['value'] = PropostaPrecoService::reais($pg->valor_centavos);
        }

        return $dados;
    }

    // ================================================================ webhook

    /** O evento é de uma cobrança de proposta? (id conhecido, parcelamento conhecido ou externalReference PROP-FORN-). */
    public function ehDasPropostas(array $payload): bool
    {
        if (! Instalacao::pagamentos()) {
            return false;
        }
        $pay = (array) ($payload['payment'] ?? []);
        if (str_starts_with((string) ($pay['externalReference'] ?? ''), self::PREFIXO)) {
            return true;
        }
        $id = (string) ($pay['id'] ?? '');
        $inst = (string) ($pay['installment'] ?? '');

        return ($id !== '' && Pagamento::where('asaas_payment_id', $id)->exists())
            || ($inst !== '' && Pagamento::where('asaas_installment_id', $inst)->exists());
    }

    /**
     * Processa um evento do webhook. Nunca lança: o webhook responde 200 depois de gravar o evento
     * (falha aqui fica no evento e em forn_execucoes; o "Atualizar status" do painel recupera).
     *
     * @return array{situacao:string, resultado:string}
     */
    public function processarEvento(array $payload): array
    {
        $inicio = now();
        $tipo = mb_substr((string) ($payload['event'] ?? ''), 0, 60);
        $pay = (array) ($payload['payment'] ?? []);
        $eventId = mb_substr((string) ($payload['id'] ?? ''), 0, 60) ?: 'sem-id-'.sha1(json_encode($payload));

        try {
            $evento = AsaasEvento::create([
                'event_id' => $eventId, 'tipo' => $tipo ?: '?', 'payment_id' => isset($pay['id']) ? mb_substr((string) $pay['id'], 0, 40) : null,
                'payload' => self::semCartao($payload),
            ]);
        } catch (QueryException $e) {
            if (AsaasEvento::where('event_id', $eventId)->exists()) {
                return ['situacao' => 'repetido', 'resultado' => 'Evento repetido: ignorado.'];
            }
            report($e);

            return ['situacao' => 'erro', 'resultado' => 'Falha ao gravar o evento.'];
        }

        try {
            $pg = $this->acharPagamento($pay);
            if (! $pg) {
                $res = ['situacao' => 'desconhecido', 'resultado' => 'Cobrança não encontrada em forn_pagamentos.'];
                $evento->forceFill(['resultado' => $res['resultado'], 'processado_em' => now()])->save();
                $this->execucao('asaas:webhook', null, Execucao::ERRO, ['evento' => $tipo, 'event_id' => $eventId, 'payment_id' => $pay['id'] ?? null,
                    'external_reference' => $pay['externalReference'] ?? null], $res['resultado'], $inicio);

                return $res;
            }
            $evento->forceFill(['pagamento_id' => $pg->id])->save();
            $res = $this->aplicar($pg, $tipo, $pay);
            $evento->forceFill(['resultado' => mb_substr($res['resultado'], 0, 300), 'processado_em' => now()])->save();
            $this->execucao('asaas:webhook', $pg->proposta_id, Execucao::SUCESSO, ['evento' => $tipo, 'event_id' => $eventId,
                'pagamento_id' => $pg->id, 'situacao' => $res['situacao']], null, $inicio);

            return $res;
        } catch (Throwable $e) {
            report($e);
            $evento->forceFill(['resultado' => mb_substr('erro: '.$e->getMessage(), 0, 300)])->save();
            $this->execucao('asaas:webhook', null, Execucao::ERRO, ['evento' => $tipo, 'event_id' => $eventId, 'payment_id' => $pay['id'] ?? null], $e->getMessage(), $inicio);

            return ['situacao' => 'erro', 'resultado' => 'Falha ao processar: '.$e->getMessage()];
        }
    }

    private function acharPagamento(array $pay): ?Pagamento
    {
        $id = (string) ($pay['id'] ?? '');
        if ($id !== '' && ($pg = Pagamento::where('asaas_payment_id', $id)->first())) {
            return $pg;
        }
        $inst = (string) ($pay['installment'] ?? '');
        if ($inst !== '' && ($pg = Pagamento::where('asaas_installment_id', $inst)->first())) {
            return $pg;
        }
        // PROP-FORN-2026-0007-P12: o id local, conferido com o número da proposta
        if (preg_match('/^(PROP-FORN-\d{4}-\d{4,})-P(\d+)$/', (string) ($pay['externalReference'] ?? ''), $m)) {
            $pg = Pagamento::find((int) $m[2]);
            if ($pg && $pg->external_reference === $m[0]) {
                return $pg;
            }
        }

        return null;
    }

    /** Regra de cada evento. Chamado pelo webhook e pelo "Atualizar status". */
    private function aplicar(Pagamento $pg, string $tipo, array $pay): array
    {
        $statusAsaas = isset($pay['status']) ? mb_substr((string) $pay['status'], 0, 40) : null;

        if (in_array($tipo, self::EVENTOS_CONFIRMACAO, true)) {
            return $this->confirmar($pg, $pay, $statusAsaas);
        }

        $res = DB::transaction(function () use ($pg, $tipo, $statusAsaas) {
            $pg = Pagamento::whereKey($pg->id)->lockForUpdate()->first();
            $dados = $statusAsaas ? ['status_asaas' => $statusAsaas] : [];
            $p = Proposta::find($pg->proposta_id);

            if ($tipo === 'PAYMENT_OVERDUE') {
                if ($pg->status === 'pendente') {
                    $dados += ['status' => 'vencida'] + $this->alerta('vencida');
                    $pg->forceFill($dados)->save();
                    $this->atividade($p, null, "Cobrança vencida sem pagamento: {$pg->formaLabel()} · ".PropostaPrecoService::brl($pg->valor_centavos)." ({$pg->external_reference})");

                    return ['situacao' => 'vencida', 'resultado' => 'Cobrança vencida: alerta ao vendedor.'];
                }
                $pg->forceFill($dados)->save();

                return ['situacao' => 'registrado', 'resultado' => "Vencimento registrado (cobrança {$pg->status})."];
            }

            if (in_array($tipo, self::EVENTOS_ESTORNO, true) || in_array($tipo, self::EVENTOS_CHARGEBACK, true)) {
                $estorno = in_array($tipo, self::EVENTOS_ESTORNO, true);
                if ($tipo === 'PAYMENT_REFUNDED') {
                    $dados['status'] = 'estornada';
                } elseif (! $estorno) {
                    $dados['status'] = 'chargeback';
                }
                $pg->forceFill($dados + $this->alerta($estorno ? 'estorno' : 'chargeback'))->save();
                $this->atividade($p, null, ($estorno ? 'Estorno' : 'Chargeback')." no Asaas ({$tipo}): {$pg->formaLabel()} · ".PropostaPrecoService::brl($pg->valor_pago_centavos ?? $pg->valor_centavos)
                    .'. A venda NÃO foi desfeita: o administrador decide.');

                return ['situacao' => 'alerta', 'resultado' => ($estorno ? 'Estorno' : 'Chargeback').' registrado: alerta ao admin, venda mantida.'];
            }

            if ($tipo === 'PAYMENT_DELETED') {
                if ($pg->status === 'cancelada' && $pg->cancelado_em) {
                    $pg->forceFill($dados)->save();

                    return ['situacao' => 'esperado', 'resultado' => 'Remoção esperada (cancelada por nós).'];
                }
                if (in_array($pg->status, ['pendente', 'vencida'], true)) {
                    $dados += ['status' => 'cancelada', 'cancelado_em' => now(), 'motivo_cancelamento' => 'Removida no Asaas (fora do sistema)'];
                }
                $pg->forceFill($dados + $this->alerta('removida'))->save();

                return ['situacao' => 'alerta', 'resultado' => 'Cobrança removida no Asaas fora do sistema: alerta ao admin.'];
            }

            if ($tipo === 'PAYMENT_RESTORED' && $pg->status === 'cancelada') {
                $pg->forceFill($dados + ['status' => 'pendente', 'cancelado_em' => null, 'motivo_cancelamento' => null])->save();

                return ['situacao' => 'registrado', 'resultado' => 'Cobrança restaurada no Asaas: volta a pendente.'];
            }

            $pg->forceFill($dados)->save();

            return ['situacao' => 'registrado', 'resultado' => "Evento {$tipo} registrado."];
        }, 3);

        return $res;
    }

    /**
     * Pagamento confirmado. No cartão parcelado a 1ª confirmação marca a proposta como paga (valor = soma
     * das parcelas do parcelamento); as seguintes só atualizam a cobrança. Depois do commit, remove no Asaas
     * as cobranças irmãs ainda pendentes.
     */
    private function confirmar(Pagamento $pg, array $pay, ?string $statusAsaas): array
    {
        $valorPago = null;
        if ($pg->status !== 'paga') {
            $valorPago = $this->valorPago($pg, $pay);
        }

        $res = DB::transaction(function () use ($pg, $statusAsaas, $valorPago) {
            $p = Proposta::whereKey($pg->proposta_id)->lockForUpdate()->first();
            $pg = Pagamento::whereKey($pg->id)->lockForUpdate()->first();
            if ($pg->status === 'paga') {
                $pg->forceFill(array_filter(['status_asaas' => $statusAsaas]))->save();

                return ['situacao' => 'ja_paga', 'resultado' => 'Cobrança já estava paga: nada a fazer.'];
            }
            $pg->forceFill(array_filter(['status_asaas' => $statusAsaas]) + [
                'status' => 'paga', 'pago_em' => now(), 'valor_pago_centavos' => $valorPago,
                // pagamento confirmado depois de cancelado/vencido continua valendo
                'cancelado_em' => null, 'motivo_cancelamento' => null,
            ])->save();
            $rotulo = $pg->forma === 'cartao' ? "Cartão {$pg->parcelas}x" : Pagamento::FORMAS[$pg->forma];
            $this->atividade($p, null, "Pagamento confirmado: {$rotulo} ".PropostaPrecoService::brl($valorPago)." ({$pg->external_reference})");

            $this->propostas->atualizarExpiracao($p);
            if (in_array($p->status, self::STATUS_PAGAVEIS, true)) {
                $this->propostas->pagar($p, null, $pg->forma, PropostaPrecoService::reais($valorPago), 'via Asaas');

                return ['situacao' => 'paga', 'resultado' => "Proposta {$p->numero} paga: {$rotulo} ".PropostaPrecoService::brl($valorPago).'.', 'proposta' => $p->id];
            }
            // Já paga por outra cobrança (ou manualmente), cancelada, recusada…: dinheiro entrou, o admin decide.
            $alerta = $p->status === 'paga' ? 'duplicado' : 'inconsistente';
            $pg->forceFill($this->alerta($alerta))->save();
            $this->atividade($p, null, "Atenção: pagamento recebido com a proposta {$p->statusLabel()}. O administrador decide (estorno ou nova inscrição).");

            return ['situacao' => 'alerta', 'resultado' => "Pagamento recebido com a proposta {$p->status}: alerta ao admin.", 'proposta' => $p->id];
        }, 3);

        if (! empty($res['proposta'])) {
            $this->cancelarIrmas((int) $res['proposta'], $pg->id);
        }
        unset($res['proposta']);

        return $res;
    }

    /** Valor efetivamente pago (centavos). Parcelado: soma das parcelas do parcelamento; se a consulta falhar, o total cobrado. */
    private function valorPago(Pagamento $pg, array $pay): int
    {
        if ($pg->asaas_installment_id) {
            try {
                $soma = 0;
                foreach ($this->asaas->pagamentosDoParcelamento($pg->asaas_installment_id) as $parcela) {
                    $soma += PropostaPrecoService::centavos($parcela['value'] ?? 0);
                }
                if ($soma > 0) {
                    return $soma;
                }
            } catch (Throwable $e) {
                report($e);
            }

            return $pg->valor_centavos;
        }
        $v = PropostaPrecoService::centavos($pay['value'] ?? 0);

        return $v > 0 ? $v : $pg->valor_centavos;
    }

    /**
     * Remove no Asaas as outras cobranças pendentes/vencidas da proposta (parcelamento inteiro no cartão
     * parcelado) e marca como canceladas. O PAYMENT_DELETED que o Asaas manda depois é reconhecido como esperado.
     */
    public function cancelarIrmas(int $propostaId, int $exceto): void
    {
        $irmas = Pagamento::where('proposta_id', $propostaId)->where('id', '<>', $exceto)->whereIn('status', ['pendente', 'vencida'])->get();
        foreach ($irmas as $irma) {
            try {
                $this->removerNoAsaas($irma);
                $irma->forceFill(['status' => 'cancelada', 'cancelado_em' => now(), 'motivo_cancelamento' => 'Outra cobrança da proposta foi paga'])->save();
                $this->execucao('asaas:cancelar_irma', $propostaId, Execucao::SUCESSO, ['pagamento_id' => $irma->id, 'asaas_payment_id' => $irma->asaas_payment_id], null, now());
            } catch (Throwable $e) {
                report($e);
                $this->execucao('asaas:cancelar_irma', $propostaId, Execucao::ERRO, ['pagamento_id' => $irma->id, 'asaas_payment_id' => $irma->asaas_payment_id], $e->getMessage(), now());
            }
        }
    }

    private function removerNoAsaas(Pagamento $pg): void
    {
        if ($pg->asaas_installment_id) {
            $this->asaas->removerParcelamento($pg->asaas_installment_id);
        } elseif ($pg->asaas_payment_id) {
            $this->asaas->removerCobranca($pg->asaas_payment_id);
        }
    }

    // ================================================================ painel

    /** Vendedor: só nas propostas dele (mesma regra da proposta); gestor e admin: todas. */
    public function podeVer(Usuario $u, Pagamento $pg): bool
    {
        $p = Proposta::find($pg->proposta_id);

        return $p && $this->propostas->podeVer($u, $p);
    }

    /** "Atualizar status": consulta o Asaas e aplica a mesma regra do webhook. */
    public function atualizarStatus(Pagamento $pg, Usuario $u): string
    {
        if (! $pg->asaas_payment_id) {
            throw new InvalidArgumentException('Esta cobrança não chegou a ser criada no Asaas.');
        }
        try {
            $c = $this->asaas->cobranca($pg->asaas_payment_id);
            $status = (string) ($c['status'] ?? '');
            if ($pg->asaas_installment_id && ! in_array($status, self::STATUS_ASAAS_PAGOS, true)) {
                foreach ($this->asaas->pagamentosDoParcelamento($pg->asaas_installment_id) as $parcela) {
                    if (in_array($parcela['status'] ?? '', self::STATUS_ASAAS_PAGOS, true)) {
                        $c = $parcela;
                        $status = $parcela['status'];
                        break;
                    }
                }
            }
        } catch (RuntimeException $e) {
            throw new InvalidArgumentException('Não foi possível consultar o Asaas agora: '.$e->getMessage());
        }

        $tipo = match (true) {
            ! empty($c['deleted']) => 'PAYMENT_DELETED',
            in_array($status, self::STATUS_ASAAS_PAGOS, true) => 'PAYMENT_CONFIRMED',
            $status === 'OVERDUE' => 'PAYMENT_OVERDUE',
            $status === 'REFUNDED' => 'PAYMENT_REFUNDED',
            in_array($status, ['REFUND_REQUESTED', 'REFUND_IN_PROGRESS'], true) => 'PAYMENT_REFUND_IN_PROGRESS',
            in_array($status, ['CHARGEBACK_REQUESTED', 'CHARGEBACK_DISPUTE', 'AWAITING_CHARGEBACK_REVERSAL'], true) => 'PAYMENT_CHARGEBACK_REQUESTED',
            default => 'CONSULTA',
        };
        // Já refletido localmente: só atualiza o status lido (não gera alerta de novo).
        $jaRefletido = ($tipo === 'PAYMENT_CONFIRMED' && $pg->status === 'paga')
            || ($tipo === 'PAYMENT_OVERDUE' && $pg->status !== 'pendente')
            || ($tipo === 'PAYMENT_REFUNDED' && $pg->status === 'estornada')
            || ($tipo === 'PAYMENT_DELETED' && $pg->status === 'cancelada')
            || (str_contains($tipo, 'CHARGEBACK') && $pg->status === 'chargeback');
        if ($jaRefletido || $tipo === 'CONSULTA') {
            $pg->forceFill(['status_asaas' => mb_substr($status, 0, 40) ?: null])->save();
            $res = ['situacao' => 'registrado', 'resultado' => 'Status no Asaas: '.($status ?: '?').'.'];
        } else {
            $res = $this->aplicar($pg, $tipo, $c);
        }
        $this->execucao('asaas:atualizar_status', $pg->proposta_id, Execucao::SUCESSO, ['pagamento_id' => $pg->id, 'status_asaas' => $status, 'usuario_id' => $u->id], null, now());

        return $res['resultado'];
    }

    /** "Cancelar cobrança" (gestor e admin): remove no Asaas e marca cancelada. */
    public function cancelar(Pagamento $pg, Usuario $u, ?string $motivo = null): void
    {
        if (! $u->vePorTodos()) {
            throw new InvalidArgumentException('Só gestor ou administrador cancela cobranças.');
        }
        if (! in_array($pg->status, ['pendente', 'vencida'], true)) {
            throw new InvalidArgumentException('Só cobranças pendentes ou vencidas podem ser canceladas ('.mb_strtolower($pg->statusLabel()).').');
        }
        try {
            $this->removerNoAsaas($pg);
        } catch (RuntimeException $e) {
            $this->execucao('asaas:cancelar', $pg->proposta_id, Execucao::ERRO, ['pagamento_id' => $pg->id], $e->getMessage(), now());

            throw new InvalidArgumentException('O Asaas não removeu a cobrança: '.$e->getMessage());
        }
        $motivo = $motivo !== null ? mb_substr(trim($motivo), 0, 300) : null;
        $pg->forceFill(['status' => 'cancelada', 'cancelado_em' => now(), 'cancelado_por' => $u->id, 'motivo_cancelamento' => $motivo ?: 'Cancelada no painel'])->save();
        $this->atividade(Proposta::find($pg->proposta_id), $u, "Cobrança cancelada por {$u->nome}: {$pg->formaLabel()} · ".PropostaPrecoService::brl($pg->valor_centavos).($motivo ? " ({$motivo})" : ''));
        $this->execucao('asaas:cancelar', $pg->proposta_id, Execucao::SUCESSO, ['pagamento_id' => $pg->id, 'usuario_id' => $u->id], null, now());
    }

    /** Admin marca o alerta (estorno, chargeback…) como resolvido. Boleto vencido: o vendedor da proposta também resolve. */
    public function resolverAlerta(Pagamento $pg, Usuario $u): void
    {
        if (! $pg->alertaAberto()) {
            throw new InvalidArgumentException('Esta cobrança não tem alerta aberto.');
        }
        if (! $u->isAdmin() && ! ($pg->alerta === 'vencida' && $this->podeVer($u, $pg))) {
            throw new InvalidArgumentException('Só o administrador resolve este alerta.');
        }
        $pg->forceFill(['alerta_resolvido_em' => now(), 'alerta_resolvido_por' => $u->id])->save();
        $this->atividade(Proposta::find($pg->proposta_id), $u, "Alerta de pagamento resolvido por {$u->nome}: {$pg->alertaLabel()} ({$pg->external_reference})");
    }

    /** WhatsApp com o link de pagamento: mesma regra de liberação do WhatsApp da proposta; conta como contato. */
    public function whatsapp(Proposta $p, Usuario $autor, ?string $telefone = null): string
    {
        $this->propostas->atualizarExpiracao($p);
        if ($motivo = $this->bloqueio($p)) {
            throw new InvalidArgumentException($motivo);
        }
        $lead = $p->lead;
        // $telefone: número, ou "c:{id}" (contato, 010) / "e:{tel}" (empresa). Vazio: o contato do A/C, senão o principal.
        [$contato, $tel] = app(LeadContatoService::class)->resolver($lead, $telefone ?: ($p->contato_id ? 'c:'.$p->contato_id : null));
        if (! $tel && ! $telefone) {
            [$contato, $tel] = app(LeadContatoService::class)->resolver($lead, null); // A/C sem telefone: o principal
        }
        if (! $tel) {
            throw new InvalidArgumentException('O lead não tem telefone válido para WhatsApp.');
        }
        DB::transaction(function () use ($p, $autor, $lead, $tel, $contato) {
            $this->atividades->registrarWhatsapp($lead, $autor, $tel, $contato); // valida podeWhatsapp() e conta como contato
            if ($p->status === 'pronta') {
                $this->propostas->marcarEnviada($p, $autor, 'WhatsApp com link de pagamento');
            }
            $this->atividade($p, $autor, "Link de pagamento da proposta {$p->numero} enviado pelo WhatsApp");
        });

        return 'https://wa.me/55'.$tel.'?text='.rawurlencode($this->mensagemWhatsapp($p, $contato?->nome));
    }

    /** $para: nome de quem recebe (contato escolhido); sem ele, o A/C da proposta. */
    public function mensagemWhatsapp(Proposta $p, ?string $para = null): string
    {
        $s = (array) $p->snapshot;
        $contato = $para ?: ($p->contato_ac ?: ($s['lead']['contato'] ?? null));
        $primeiro = $contato ? (preg_split('/\s+/', trim($contato))[0] ?? '') : '';

        return 'Olá'.($primeiro ? ", {$primeiro}" : '').'! Segue o link para o pagamento da inscrição na '.config('imersao_sejafornecedor.nome')
            ." (proposta {$p->numero}). Você escolhe Pix, cartão em até {$this->opcoesSeguras($p)}x ou boleto: ".self::linkPagar($p);
    }

    private function opcoesSeguras(Proposta $p): int
    {
        try {
            return $this->opcoes($p)['parcelas_max'];
        } catch (Throwable) {
            return (int) config('fornecedores.pagamentos.parcelas_max', 10);
        }
    }

    public static function linkPagar(Proposta $p): ?string
    {
        return $p->token ? route('proposta.publica.pagar', $p->token) : null;
    }

    // ================================================================ alertas e métricas

    /**
     * Alertas abertos para o dashboard. Admin: estorno, chargeback, removida, duplicado, inconsistente,
     * eventos com erro. Todos: boletos vencidos das propostas que vê.
     */
    public function alertas(Usuario $u): array
    {
        if (! Instalacao::pagamentos()) {
            return ['admin' => collect(), 'vencidas' => collect(), 'eventos_erro' => 0];
        }
        $base = Pagamento::with(['proposta:id,numero,lead_id,consultor_id', 'lead.empresa'])->whereNotNull('alerta')->whereNull('alerta_resolvido_em');
        $vencidas = (clone $base)->where('alerta', 'vencida')
            ->whereIn('proposta_id', $this->propostas->escopo(Proposta::query(), $u)->select('forn_propostas.id'))
            ->orderByDesc('alerta_em')->limit(20)->get();

        return [
            'admin' => $u->isAdmin() ? (clone $base)->where('alerta', '<>', 'vencida')->orderByDesc('alerta_em')->limit(30)->get() : collect(),
            'vencidas' => $vencidas,
            'eventos_erro' => $u->isAdmin() ? AsaasEvento::whereNull('processado_em')->where('created_at', '>=', now()->subDays(30))->count() : 0,
        ];
    }

    /** Métricas de pagamento (só admin): recebido por forma, tempo médio envio → pagamento, pendentes e vencidas. */
    public function metricas(?int $vendedorId = null): array
    {
        $pg = Pagamento::query()->when($vendedorId, fn ($q) => $q->whereIn('proposta_id', Proposta::select('id')->where('consultor_id', $vendedorId)));
        $porForma = (clone $pg)->toBase()->where('status', 'paga')
            ->selectRaw('forma, COUNT(*) AS qtd, SUM(valor_pago_centavos) AS total')->groupBy('forma')->get()->keyBy('forma');
        $recebido = [];
        foreach (Pagamento::FORMAS as $f => $rot) {
            $recebido[$f] = ['rotulo' => $rot, 'qtd' => (int) ($porForma[$f]->qtd ?? 0), 'total' => (int) ($porForma[$f]->total ?? 0)];
        }
        $abertas = (clone $pg)->toBase()->whereIn('status', ['pendente', 'vencida'])
            ->selectRaw("SUM(CASE WHEN status = 'pendente' THEN 1 ELSE 0 END) AS pendentes,
                         SUM(CASE WHEN status = 'vencida' THEN 1 ELSE 0 END) AS vencidas,
                         SUM(CASE WHEN status = 'pendente' THEN valor_centavos ELSE 0 END) AS valor_pendente,
                         SUM(CASE WHEN status = 'vencida' THEN valor_centavos ELSE 0 END) AS valor_vencido")->first();

        // Tempo médio entre o envio da proposta e o pagamento (propostas pagas pelo Asaas). Calculado no PHP (portável).
        $pagas = Proposta::query()->whereIn('id', (clone $pg)->where('status', 'paga')->select('proposta_id'))
            ->whereNotNull('enviada_em')->whereNotNull('paga_em')->get(['enviada_em', 'paga_em']);
        $horas = $pagas->map(fn ($p) => max(0, $p->enviada_em->diffInMinutes($p->paga_em, false)) / 60);

        return [
            'recebido' => $recebido,
            'recebido_total' => array_sum(array_column($recebido, 'total')),
            'pendentes' => (int) ($abertas->pendentes ?? 0),
            'vencidas' => (int) ($abertas->vencidas ?? 0),
            'valor_pendente' => (int) ($abertas->valor_pendente ?? 0),
            'valor_vencido' => (int) ($abertas->valor_vencido ?? 0),
            'tempo_medio_horas' => $horas->isNotEmpty() ? round($horas->avg(), 1) : null,
            'pagas_asaas' => $horas->count(),
        ];
    }

    // ================================================================ utilitários

    private function alerta(string $tipo): array
    {
        return ['alerta' => $tipo, 'alerta_em' => now(), 'alerta_resolvido_em' => null, 'alerta_resolvido_por' => null];
    }

    /** Payload sem nada que lembre cartão (o Asaas não manda número nem CVV; isto é só uma garantia). */
    public static function semCartao(array $payload): array
    {
        array_walk_recursive($payload, function (&$v, $k) {
            if (is_string($k) && preg_match('/^(creditCard(Number|Token)?|number|ccv|cvv)$/i', $k)) {
                $v = '[removido]';
            }
        });
        if (isset($payload['payment']['creditCard']) && is_array($payload['payment']['creditCard'])) {
            $payload['payment']['creditCard'] = array_intersect_key($payload['payment']['creditCard'], ['creditCardBrand' => 1]);
        }

        return $payload;
    }

    private function atividade(?Proposta $p, ?Usuario $autor, string $texto): void
    {
        if (! $p) {
            return;
        }
        try {
            LeadAtividade::create(['lead_id' => $p->lead_id, 'usuario_id' => $autor?->id, 'tipo' => 'proposta', 'descricao' => mb_substr($texto, 0, 2000), 'concluido_em' => now()]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function execucao(string $workflow, ?int $propostaId, string $status, array $resumo, ?string $erro, $inicio): void
    {
        try {
            $ex = Execucao::create([
                'tipo' => 'pagamento', 'workflow' => $workflow, 'status' => Execucao::RODANDO, 'iniciada_em' => $inicio,
                'referencia_tipo' => $propostaId ? 'proposta' : null, 'referencia_id' => $propostaId,
                'resumo' => json_encode($resumo, JSON_UNESCAPED_UNICODE),
            ]);
            $ex->finalizar($status, $erro);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
