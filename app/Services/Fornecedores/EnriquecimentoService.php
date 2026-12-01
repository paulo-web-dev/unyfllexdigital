<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Empresa;
use App\Models\Fornecedores\Execucao;
use App\Rules\CnpjValido;
use App\Services\Fornecedores\Provedores\Normalizador;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Enriquecimento de CNPJ (Fase 2). O n8n consulta o provedor; aqui só se reserva a fila,
 * normaliza e grava. Fila: pendente, ou erro com menos de N tentativas; reservas "processando"
 * esquecidas há mais de 30 min voltam. Prioridade: pedidos manuais → empresas com lead → demais.
 * Filtro opcional por UF (Configurações › "UFs para enriquecer"; vazio = todas).
 */
class EnriquecimentoService
{
    public const WORKFLOW = 'enriquecimento-cnpj';

    public function __construct(
        private ConfigService $config,
        private N8nService $n8n,
        private LeadService $leads,
    ) {}

    public function provedor(): string
    {
        $p = (string) config('fornecedores.cnpj.provedor', 'brasilapi');

        return array_key_exists($p, (array) config('fornecedores.cnpj.urls')) ? $p : 'brasilapi';
    }

    /** Intervalo efetivo entre consultas: nunca abaixo do piso do provedor (CNPJá: 12 s). */
    public function intervaloMs(): int
    {
        $provedor = $this->provedor();

        return max((int) config('fornecedores.cnpj.intervalo_ms', 1500), (int) (config('fornecedores.cnpj.intervalo_minimo_ms.'.$provedor) ?? 0));
    }

    /** Fila elegível (sem reservar). */
    public function fila(): Builder
    {
        $max = (int) config('fornecedores.cnpj.max_tentativas', 3);
        $q = Empresa::query()->where(fn ($w) => $w
            ->where('enriquecimento_status', Empresa::ENRIQ_PENDENTE)
            ->orWhere(fn ($e) => $e->where('enriquecimento_status', Empresa::ENRIQ_ERRO)->where('enriquecimento_tentativas', '<', $max)));

        $ufs = array_values(array_filter(array_map(fn ($u) => mb_strtoupper(trim((string) $u)), (array) $this->config->get('enriquecer_ufs'))));
        if ($ufs) {
            // UF da empresa (enriquecimento/PNCP); sem UF, vale a UF das contratações em que participou.
            $q->where(fn ($w) => $w->whereIn('uf', $ufs)->orWhere(fn ($s) => $s->whereNull('uf')->whereExists(fn ($x) => $x
                ->from('forn_participacoes as p')->join('forn_contratacoes as c', 'c.id', '=', 'p.contratacao_id')
                ->whereColumn('p.empresa_id', 'forn_empresas.id')->whereIn('c.uf', $ufs))));
        }

        return $q;
    }

    public function contarPendentes(): int
    {
        try {
            return Instalacao::fase2() ? $this->fila()->count() : 0;
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * Reserva até $limite CNPJs e abre uma execução. Sem pendentes: não cria execução
     * (o Schedule do n8n roda a cada 15 min e não deve encher o log).
     */
    public function reservar(int $limite): array
    {
        $limite = max(1, min($limite, 500));
        $provedor = $this->provedor();

        return DB::transaction(function () use ($limite, $provedor) {
            // Reservas esquecidas voltam para a fila.
            Empresa::where('enriquecimento_status', Empresa::ENRIQ_PROCESSANDO)
                ->where('enriquecimento_reservado_em', '<', now()->subMinutes((int) config('fornecedores.cnpj.reserva_minutos', 30)))
                ->update(['enriquecimento_status' => Empresa::ENRIQ_PENDENTE, 'enriquecimento_reservado_em' => null]);

            $empresas = $this->fila()
                ->orderByRaw('CASE WHEN enriquecimento_solicitado_em IS NULL THEN 1 ELSE 0 END')
                ->orderBy('enriquecimento_solicitado_em')
                ->orderByRaw('CASE WHEN EXISTS (SELECT 1 FROM forn_leads l WHERE l.empresa_id = forn_empresas.id) THEN 0 ELSE 1 END')
                ->orderBy('id')
                ->limit($limite)
                ->lockForUpdate()
                ->get(['id', 'cnpj']);

            if ($empresas->isEmpty()) {
                return ['execucao_id' => null, 'cnpjs' => []];
            }

            Empresa::whereIn('id', $empresas->pluck('id'))->update([
                'enriquecimento_status' => Empresa::ENRIQ_PROCESSANDO,
                'enriquecimento_reservado_em' => now(),
            ]);

            $execucao = Execucao::create([
                'tipo' => 'enriquecimento',
                'workflow' => self::WORKFLOW,
                'status' => Execucao::RODANDO,
                'iniciada_em' => now(),
                'resumo' => json_encode(['provedor' => $provedor, 'reservados' => $empresas->count(), 'totais' => (object) []], JSON_UNESCAPED_UNICODE),
            ]);

            return ['execucao_id' => $execucao->id, 'cnpjs' => $empresas->pluck('cnpj')->all()];
        });
    }

    /**
     * Grava um lote de resultados: [{cnpj, ok, status_http, dados, erro}].
     * final=true fecha a execução. Retorna contadores do lote.
     */
    public function registrar(?Execucao $execucao, string $provedor, array $itens, bool $final, ?string $erroRodada = null): array
    {
        $cont = ['enriquecidas' => 0, 'nao_encontrado' => 0, 'erro' => 0, 'ignorados' => 0, 'inativas' => 0];
        $normalizador = Normalizador::para($provedor);
        $max = (int) config('fornecedores.cnpj.max_tentativas', 3);

        foreach ($itens as $item) {
            $item = (array) $item;
            $cnpj = CnpjValido::normalizar((string) ($item['cnpj'] ?? ''));
            $empresa = $cnpj ? Empresa::where('cnpj', $cnpj)->first() : null;
            if (! $empresa) {
                $cont['ignorados']++;

                continue;
            }

            try {
                DB::transaction(function () use ($empresa, $item, $normalizador, $provedor, $max, &$cont) {
                    $status = (int) ($item['status_http'] ?? 0);
                    $dados = is_array($item['dados'] ?? null) ? Normalizador::semDadosPessoais($item['dados']) : null;

                    if (! empty($item['ok']) && $dados) {
                        $this->aplicar($empresa, $normalizador->normalizar($dados), $provedor);
                        $cont['enriquecidas']++;
                        if ($empresa->estaAtiva() === false) {
                            $cont['inativas']++;
                        }
                        $this->leads->aposEnriquecimento($empresa);

                        return;
                    }

                    if (in_array($status, [400, 404], true)) {
                        $empresa->forceFill([
                            'enriquecimento_status' => Empresa::ENRIQ_NAO_ENCONTRADO,
                            'enriquecimento_erro' => mb_substr('CNPJ não encontrado no provedor (HTTP '.$status.')', 0, 500),
                            'enriquecimento_reservado_em' => null,
                            'fonte_enriquecimento' => $provedor,
                        ])->save();
                        $cont['nao_encontrado']++;

                        return;
                    }

                    $tent = (int) $empresa->enriquecimento_tentativas + 1;
                    $empresa->forceFill([
                        'enriquecimento_status' => Empresa::ENRIQ_ERRO,
                        'enriquecimento_tentativas' => $tent,
                        'enriquecimento_erro' => mb_substr(trim((string) ($item['erro'] ?? 'Falha na consulta')).($status ? " (HTTP {$status})" : '').($tent >= $max ? ' — limite de tentativas atingido' : ''), 0, 500),
                        'enriquecimento_reservado_em' => null,
                    ])->save();
                    $cont['erro']++;
                });
            } catch (Throwable $e) {
                Log::warning("[fornecedores] enriquecimento {$cnpj}: ".$e->getMessage());
                $cont['erro']++;
            }
        }

        if ($execucao) {
            $this->acumular($execucao, $cont, $final, $erroRodada);
        }

        return $cont;
    }

    /**
     * Marca empresas como pendentes (prioridade manual) e chama o webhook do n8n.
     * Retorna [quantidade marcada, disparou?, mensagem].
     */
    public function solicitar(array $empresaIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $empresaIds)));
        $n = $ids ? Empresa::whereIn('id', $ids)->where('enriquecimento_status', '<>', Empresa::ENRIQ_PROCESSANDO)->update([
            'enriquecimento_status' => Empresa::ENRIQ_PENDENTE,
            'enriquecimento_tentativas' => 0,
            'enriquecimento_erro' => null,
            'enriquecimento_solicitado_em' => now(),
        ]) : 0;

        $webhook = (string) config('fornecedores.cnpj.webhook', '');
        if ($webhook === '') {
            return [$n, false, 'Webhook de enriquecimento não configurado: as empresas entram na próxima rodada agendada do n8n.'];
        }

        try {
            $this->n8n->disparar($webhook, ['origem' => 'manual', 'limite' => max($n, 1)]);

            return [$n, true, 'Enriquecimento disparado no n8n.'];
        } catch (RuntimeException $e) {
            return [$n, false, 'Marcadas na fila, mas o disparo falhou ('.$e->getMessage().'). Entram na próxima rodada agendada.'];
        }
    }

    // ------------------------------------------------------------------------

    private function aplicar(Empresa $empresa, array $colunas, string $provedor): void
    {
        // Telefone mudou → a marca de "inválido" daquele telefone deixa de valer.
        foreach (['telefone' => 'telefone_invalido', 'telefone2' => 'telefone2_invalido'] as $campo => $flag) {
            if (array_key_exists($campo, $colunas) && $colunas[$campo] !== $empresa->{$campo}) {
                $colunas[$flag] = false;
            }
        }

        // Razão social provisória (digitada na LP): o dado oficial sempre a substitui.
        if (! empty($colunas['razao_social']) && Instalacao::lp()) {
            $colunas['razao_social_provisoria'] = false;
        }

        $empresa->forceFill($colunas + [
            'enriquecida_em' => now(),
            'enriquecimento_status' => Empresa::ENRIQ_OK,
            'enriquecimento_erro' => null,
            'enriquecimento_reservado_em' => null,
            'enriquecimento_solicitado_em' => null,
            'fonte_enriquecimento' => $provedor,
        ])->save();
    }

    private function acumular(Execucao $execucao, array $cont, bool $final, ?string $erroRodada = null): void
    {
        $resumo = $execucao->resumoArray();
        $totais = (array) ($resumo['totais'] ?? []);
        foreach ($cont as $k => $v) {
            $totais[$k] = (int) ($totais[$k] ?? 0) + $v;
        }
        $totais['lotes'] = (int) ($totais['lotes'] ?? 0) + 1;
        $resumo['totais'] = $totais;
        $execucao->resumo = json_encode($resumo, JSON_UNESCAPED_UNICODE);

        if ($erroRodada) {
            $execucao->finalizar(Execucao::ERRO, $erroRodada);
        } elseif ($final) {
            $processados = ($totais['enriquecidas'] ?? 0) + ($totais['nao_encontrado'] ?? 0) + ($totais['erro'] ?? 0);
            $tudoErro = $processados > 0 && ($totais['erro'] ?? 0) === $processados;
            $execucao->finalizar($tudoErro ? Execucao::ERRO : Execucao::SUCESSO, $tudoErro ? 'Todas as consultas falharam na rodada.' : null);
        } else {
            $execucao->save();
        }
    }
}
