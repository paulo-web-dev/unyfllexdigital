<?php

namespace App\Services\DadosGerenciais;

use App\Models\DadosGerenciais\Coleta;
use App\Models\DadosGerenciais\Execucao;
use App\Models\DadosGerenciais\Municipio;
use App\Models\DadosGerenciais\Orgao;
use App\Models\DadosGerenciais\Usuario;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Ciclo de vida das coletas (CONTEXTO §6 e §13):
 *   criar → disparo no n8n → lotes → órgãos → concluída (classificação + valores + resumo) ou erro.
 *   Mercado (Fase 1.1): uma UF + um mês → lotes de contratações → recálculo por município → concluída.
 * Coletas de lote (Fase 1.1) seguem pela FilaService (concorrência global, reenvio, 429).
 * Coletas antigas do "todos os clientes" (grupo, sem lote) seguem a fila sequencial por grupo.
 * Sem filas/jobs: a fila anda pelos callbacks do n8n e pelo dados:fila (agendador, a cada minuto).
 */
class ColetaService
{
    public const WORKFLOW = 'coleta-municipio';

    public const WORKFLOW_UF = 'coleta-uf';

    public function __construct(private N8nService $n8n, private ClassificacaoService $classificacao, private ResumoService $resumos) {}

    // ── Criação ─────────────────────────────────────────────────────────────

    public function criar(Municipio $municipio, int $ano, string $modo, Usuario $usuario): Coleta
    {
        $this->validarAno($ano);
        $modo = $this->modo($modo);

        if ($this->ativaDoMunicipio($municipio->codigo_ibge, $ano)) {
            throw new InvalidArgumentException("Já existe uma coleta ativa de {$municipio->nome_uf} em {$ano}.");
        }

        $coleta = Coleta::create([
            'usuario_id' => $usuario->id, 'codigo_ibge' => $municipio->codigo_ibge, 'ano' => $ano, 'modo' => $modo,
            'status' => Coleta::PENDENTE, 'etapa' => 'contratacoes',
        ]);

        $this->iniciar($coleta, false);

        return $coleta;
    }

    /**
     * "Coletar todos os clientes do ano": uma coleta por município cliente, na fila do mesmo grupo,
     * processadas uma de cada vez. Pula quem já tem coleta ativa no ano.
     *
     * @return array{criadas:int, puladas:int, grupo:?string}
     */
    public function criarClientes(int $ano, string $modo, Usuario $usuario): array
    {
        $this->validarAno($ano);
        $modo = $this->modo($modo);

        $municipios = Municipio::where('cliente', true)->orderBy('uf')->orderBy('nome')->get();
        if ($municipios->isEmpty()) {
            throw new InvalidArgumentException('Nenhum município está marcado como cliente.');
        }

        $grupo = (string) Str::uuid();
        $posicao = 0;
        $puladas = 0;
        foreach ($municipios as $m) {
            if ($this->ativaDoMunicipio($m->codigo_ibge, $ano)) {
                $puladas++;

                continue;
            }
            Coleta::create([
                'usuario_id' => $usuario->id, 'codigo_ibge' => $m->codigo_ibge, 'ano' => $ano, 'modo' => $modo,
                'status' => Coleta::NA_FILA, 'etapa' => 'contratacoes', 'grupo' => $grupo, 'posicao_fila' => ++$posicao,
            ]);
        }

        if ($posicao > 0) {
            $this->avancarFila($grupo);
        }

        return ['criadas' => $posicao, 'puladas' => $puladas, 'grupo' => $posicao ? $grupo : null];
    }

    /** Retoma do cursor (coleta travada ou com erro). */
    public function retomar(Coleta $coleta): void
    {
        if (! $coleta->podeRetomar()) {
            throw new InvalidArgumentException('Só dá para retomar uma coleta com erro ou travada (sem sinal há mais de '.config('dados_gerenciais.coleta_travada_minutos').' min).');
        }
        $this->iniciar($coleta, true);
    }

    /** Recomeça do zero. Não apaga nada: classificações manuais e campos internos ficam. */
    public function reprocessar(Coleta $coleta): void
    {
        if ($coleta->ativa() && ! $coleta->travada()) {
            throw new InvalidArgumentException('A coleta ainda está rodando. Espere terminar ou, se travar, use "retomar".');
        }
        $coleta->forceFill(['cursor' => null, 'etapa' => 'contratacoes', 'total_lotes' => 0, 'total_contratacoes' => 0, 'total_contratos' => 0, 'contadores' => null])->save();
        $this->iniciar($coleta, false);
    }

    /** Cancela: lotes seguintes do n8n passam a receber 409 e o workflow para. */
    public function cancelar(Coleta $coleta, Usuario $usuario, bool $seguirFila = true): void
    {
        if (! $coleta->ativa() && ! ($coleta->status === Coleta::ERRO && $coleta->lote_id)) {
            throw new InvalidArgumentException('Esta coleta não está ativa.');
        }
        $mensagem = 'Cancelada por '.$usuario->nome.'.';
        if (Instalacao::fase11()) {
            $coleta->forceFill(['status' => Coleta::CANCELADA, 'erro_mensagem' => $mensagem, 'proxima_tentativa_em' => null])->save();
            $execucao = $coleta->execucao_id ? Execucao::find($coleta->execucao_id) : null;
            if ($execucao && $execucao->status === Execucao::RODANDO) {
                $execucao->finalizar(Execucao::ERRO, $mensagem);
            }
        } else {
            $this->marcarErro($coleta, $mensagem);
        }
        if ($seguirFila) {
            $this->seguirFila($coleta);
        }
    }

    // ── Disparo ─────────────────────────────────────────────────────────────

    /**
     * Cria a execução e dispara o n8n. Em falha de disparo, a coleta vai para erro (e a exceção sobe).
     */
    public function iniciar(Coleta $coleta, bool $doCursor): void
    {
        $anterior = $coleta->execucao_id ? Execucao::find($coleta->execucao_id) : null;
        if ($anterior && $anterior->status === Execucao::RODANDO) {
            $anterior->finalizar(Execucao::ERRO, 'Substituída por '.($doCursor ? 'retomada' : 'reprocessamento').' da coleta.');
        }

        $execucao = Execucao::create([
            'tipo' => 'n8n', 'referencia_tipo' => 'coleta', 'referencia_id' => $coleta->id, 'workflow' => self::WORKFLOW,
            'status' => Execucao::RODANDO, 'iniciada_em' => now(),
        ]);

        $coleta->forceFill([
            'execucao_id' => $execucao->id, 'status' => Coleta::PENDENTE, 'erro_mensagem' => null,
            'iniciada_em' => $doCursor && $coleta->iniciada_em ? $coleta->iniciada_em : now(),
            'concluida_em' => null, 'lote_recebido_em' => null,
        ] + (Instalacao::fase11() ? ['proxima_tentativa_em' => null] : []))->save();

        if ($coleta->mercado()) {
            $execucao->forceFill(['workflow' => self::WORKFLOW_UF])->save();
        }

        try {
            $coleta->mercado()
                ? $this->n8n->disparar($this->n8n->webhookColetaUf(), $this->payloadMercado($coleta, $doCursor))
                : $this->n8n->disparar($this->n8n->webhookColeta(), $this->payload($coleta, $doCursor));
            $execucao->gravarResumo(['disparo' => now()->toIso8601String(), 'retomada' => $doCursor, 'cursor' => $doCursor ? $coleta->cursor : null]);
        } catch (Throwable $e) {
            $this->marcarErro($coleta, $e->getMessage());

            throw new RuntimeException($e->getMessage(), 0, $e);
        }
    }

    public function payload(Coleta $coleta, bool $doCursor): array
    {
        return [
            'coleta_id' => $coleta->id,
            'execucao_id' => $coleta->execucao_id,
            'codigo_ibge' => $coleta->codigo_ibge,
            'ano' => $coleta->ano,
            'modo' => $coleta->modo,
            'cursor' => $doCursor ? $coleta->cursor : null,
            'meses' => $this->mesesContratacoes($coleta->ano),
            'modalidades' => array_keys((array) config('dados_gerenciais.pncp.modalidades')),
            'tamanho_pagina_contratacoes' => (int) config('dados_gerenciais.pncp.tamanho_pagina_contratacoes', 20),
            'tamanho_pagina_contratos' => (int) config('dados_gerenciais.pncp.tamanho_pagina_contratos', 100),
            'pausa_ms' => (int) config('dados_gerenciais.pncp.pausa_ms', 250),
            'pncp' => ['consulta' => config('dados_gerenciais.pncp.url_consulta'), 'pncp' => config('dados_gerenciais.pncp.url_pncp')],
            'callback_url' => $this->n8n->callbackBase().'/api/n8n/dados',
            'callbacks' => [
                'lote' => $this->n8n->callbackUrl('lote'),
                'orgaos' => $this->n8n->callbackUrl('coletas/'.$coleta->id.'/orgaos'),
                'concluida' => $this->n8n->callbackUrl('concluida'),
                'erro' => $this->n8n->callbackUrl('erro'),
            ],
        ];
    }

    /** Payload do workflow coleta-uf: uma UF, um mês, modalidades 8 e 9, sem contratos. */
    public function payloadMercado(Coleta $coleta, bool $doCursor): array
    {
        $mes = Carbon::create($coleta->ano, (int) $coleta->mes, 1);
        $janela = $this->janelas($mes->copy(), $mes->copy()->endOfMonth());

        return [
            'coleta_id' => $coleta->id,
            'execucao_id' => $coleta->execucao_id,
            'uf' => $coleta->uf,
            'ano' => $coleta->ano,
            'mes' => (int) $coleta->mes,
            'cursor' => $doCursor ? $coleta->cursor : null,
            'meses' => $janela,
            'modalidades' => array_values(array_map('intval', (array) config('dados_gerenciais.mercado.modalidades', [8, 9]))),
            'esferas' => array_values((array) config('dados_gerenciais.pncp.esferas', ['M'])),
            'tamanho_pagina_contratacoes' => (int) config('dados_gerenciais.mercado.tamanho_pagina', 50),
            'pausa_ms' => (int) config('dados_gerenciais.pncp.pausa_ms', 250),
            'pncp' => ['consulta' => config('dados_gerenciais.pncp.url_consulta'), 'pncp' => config('dados_gerenciais.pncp.url_pncp')],
            'callback_url' => $this->n8n->callbackBase().'/api/n8n/dados',
            'callbacks' => [
                'lote' => $this->n8n->callbackUrl('lote'),
                'recalcular' => $this->n8n->callbackUrl('coletas/'.$coleta->id.'/recalcular'),
                'concluida' => $this->n8n->callbackUrl('concluida'),
                'erro' => $this->n8n->callbackUrl('erro'),
            ],
        ];
    }

    // ── Callbacks ───────────────────────────────────────────────────────────

    /**
     * GET órgãos: fim da etapa de contratações. Classifica o que chegou (o modo rápido precisa
     * saber quais órgãos têm capacitação) e devolve os órgãos + as janelas mensais dos contratos.
     */
    public function orgaosParaContratos(Coleta $coleta): array
    {
        $this->classificacao->classificarMunicipioAno($coleta->codigo_ibge, $coleta->ano);

        $query = Orgao::query()->where('codigo_ibge', $coleta->codigo_ibge);
        if ($coleta->modo === 'rapida') {
            $query->whereIn('id', DB::table('dg_contratacoes')->where('codigo_ibge', $coleta->codigo_ibge)
                ->where('ano', $coleta->ano)->where('categoria', 'capacitacao')->whereNotNull('orgao_id')->select('orgao_id'));
        }
        $orgaos = $query->orderBy('cnpj')->get(['cnpj', 'razao_social']);
        $meses = $this->mesesContratos($coleta->ano);

        $cursor = $coleta->cursor ?? [];
        $coleta->forceFill([
            'etapa' => 'contratos',
            'status' => Coleta::EM_ANDAMENTO,
            'total_orgaos' => $orgaos->count(),
            'lote_recebido_em' => now(),
            'cursor' => ($cursor['etapa'] ?? null) === 'contratos'
                ? array_merge($cursor, ['total_orgaos' => $orgaos->count(), 'total_meses' => count($meses)])
                : ['etapa' => 'contratos', 'total_orgaos' => $orgaos->count(), 'total_meses' => count($meses)],
        ])->save();

        return [
            'coleta_id' => $coleta->id,
            'modo' => $coleta->modo,
            'orgaos' => $orgaos->map(fn ($o) => ['cnpj' => $o->cnpj, 'razao_social' => $o->razao_social])->values()->all(),
            'meses' => $meses,
        ];
    }

    /**
     * Callback "concluída": classificação + valores + resumo do ano da coleta e dos outros anos
     * tocados por contratos (só se aquele município/ano já tiver resumo — decisão 12.1).
     */
    public function concluir(Coleta $coleta, array $resumoN8n = []): void
    {
        if ($coleta->status === Coleta::CONCLUIDA) {
            return;
        }
        if ($coleta->mercado()) {
            $this->concluirMercado($coleta, $resumoN8n);

            return;
        }

        try {
            $coleta->forceFill(['etapa' => 'classificacao', 'status' => Coleta::EM_ANDAMENTO, 'lote_recebido_em' => now()])->save();
            @set_time_limit(300);

            $ibge = $coleta->codigo_ibge;
            $principal = $this->classificacao->processarMunicipioAno($ibge, $coleta->ano);

            $outros = collect((array) ($coleta->contadores['anos_afetados'] ?? []))
                ->merge(DB::table('dg_contratos')->where('coleta_id', $coleta->id)->where('codigo_ibge', $ibge)->distinct()->pluck('ano'))
                ->map(fn ($a) => (int) $a)->unique()->reject(fn ($a) => $a === (int) $coleta->ano)->values();
            $recalculados = [];
            foreach ($outros as $ano) {
                if ($this->resumos->existe($ibge, $ano)) {
                    $this->classificacao->processarMunicipioAno($ibge, $ano);
                    $recalculados[] = $ano;
                }
            }

            $contratacoes = DB::table('dg_contratacoes')->where('coleta_id', $coleta->id);
            $contratos = DB::table('dg_contratos')->where('coleta_id', $coleta->id);
            $coleta->forceFill([
                'status' => Coleta::CONCLUIDA, 'concluida_em' => now(), 'erro_mensagem' => null,
                'total_contratacoes' => (clone $contratacoes)->count(),
                'total_contratos' => (clone $contratos)->count(),
                'total_orgaos' => (clone $contratacoes)->whereNotNull('orgao_id')->distinct()->count('orgao_id'),
            ])->save();

            Municipio::where('codigo_ibge', $ibge)->update(['ultima_coleta_em' => now()]);
            $this->resumos->atualizarCobertura($ibge, (int) $coleta->ano);
            foreach ($recalculados as $ano) {
                $this->resumos->atualizarCobertura($ibge, (int) $ano);
            }

            if ($execucao = $coleta->execucao) {
                $execucao->gravarResumo(array_merge($execucao->resumoArray(), [
                    'lotes' => $coleta->total_lotes,
                    'contratacoes' => $coleta->total_contratacoes,
                    'contratos' => $coleta->total_contratos,
                    'orgaos' => $coleta->total_orgaos,
                    'reclassificadas' => $principal['contratacoes'] ?? 0,
                    'linhas_valor' => $principal['valores'] ?? 0,
                    'outros_anos_recalculados' => $recalculados,
                    'descartes' => array_diff_key((array) $coleta->contadores, ['anos_afetados' => 1]),
                    'n8n' => $resumoN8n ?: null,
                ]));
                $execucao->finalizar(Execucao::SUCESSO);
            }
        } catch (Throwable $e) {
            Log::error('[dados] falha ao concluir coleta '.$coleta->id.': '.$e->getMessage());
            $this->marcarErro($coleta, 'Falha ao classificar/calcular: '.$e->getMessage());
            $this->seguirFila($coleta);

            throw $e;
        }

        $this->seguirFila($coleta);
    }

    /** Callback "erro" do n8n. */
    public function falhar(Coleta $coleta, string $mensagem, ?array $cursor = null): void
    {
        if ($cursor && is_array($cursor)) {
            $coleta->forceFill(['cursor' => array_merge($coleta->cursor ?? [], ['erro_em' => $cursor])])->save();
        }
        $this->marcarErro($coleta, $mensagem);
        $this->seguirFila($coleta);
    }

    // ── Mercado: recálculo por município e conclusão ────────────────────────

    /**
     * Recalcula (classificação + valores + resumo) os municípios tocados pela coleta de mercado,
     * dentro de um orçamento de tempo. O n8n chama de novo enquanto "restantes" > 0.
     *
     * @return array{total:int, processados:int, restantes:int}
     */
    public function recalcularMercado(Coleta $coleta, ?float $orcamentoSegundos = null): array
    {
        if (! $coleta->mercado()) {
            throw new InvalidArgumentException('Só a coleta de mercado tem a etapa de recálculo.');
        }
        $orcamento = $orcamentoSegundos ?? (float) config('dados_gerenciais.mercado.recalculo_segundos_por_chamada', 25);
        $cursor = $coleta->cursor ?? [];
        if (($cursor['etapa'] ?? null) !== 'recalculo' || ! isset($cursor['municipios'])) {
            $municipios = DB::table('dg_contratacoes')->where('coleta_id', $coleta->id)->whereNotNull('codigo_ibge')
                ->distinct()->orderBy('codigo_ibge')->pluck('codigo_ibge')->map(fn ($i) => (string) $i)->values()->all();
            $cursor = ['etapa' => 'recalculo', 'municipios' => $municipios, 'feitos' => 0];
        }

        @set_time_limit(max(60, (int) ceil($orcamento) + 60));
        $inicio = microtime(true);
        $feitos = (int) $cursor['feitos'];
        $total = count($cursor['municipios']);
        $processados = 0;
        while ($feitos < $total) {
            $this->classificacao->processarMunicipioAno($cursor['municipios'][$feitos], (int) $coleta->ano);
            $feitos++;
            $processados++;
            if (microtime(true) - $inicio >= $orcamento) {
                break;
            }
        }
        $cursor['feitos'] = $feitos;
        $coleta->forceFill([
            'etapa' => 'recalculo', 'status' => Coleta::EM_ANDAMENTO, 'cursor' => $cursor, 'lote_recebido_em' => now(),
        ])->save();

        return ['total' => $total, 'processados' => $processados, 'restantes' => $total - $feitos];
    }

    private function concluirMercado(Coleta $coleta, array $resumoN8n): void
    {
        try {
            // Normalmente o n8n já zerou o recálculo; se faltou algo, termina aqui.
            do {
                $r = $this->recalcularMercado($coleta, 240);
            } while ($r['restantes'] > 0);

            $coleta->forceFill([
                'status' => Coleta::CONCLUIDA, 'concluida_em' => now(), 'erro_mensagem' => null,
                'total_contratacoes' => DB::table('dg_contratacoes')->where('coleta_id', $coleta->id)->count(),
                'total_orgaos' => DB::table('dg_contratacoes')->where('coleta_id', $coleta->id)->whereNotNull('orgao_id')->distinct()->count('orgao_id'),
            ])->save();

            if ($execucao = $coleta->execucao) {
                $execucao->gravarResumo(array_merge($execucao->resumoArray(), [
                    'lotes' => $coleta->total_lotes,
                    'contratacoes' => $coleta->total_contratacoes,
                    'orgaos' => $coleta->total_orgaos,
                    'municipios_recalculados' => $r['total'],
                    'descartes' => array_diff_key((array) $coleta->contadores, ['anos_afetados' => 1]),
                    'n8n' => $resumoN8n ?: null,
                ]));
                $execucao->finalizar(Execucao::SUCESSO);
            }
        } catch (Throwable $e) {
            Log::error('[dados] falha ao concluir a coleta de mercado '.$coleta->id.': '.$e->getMessage());
            $this->marcarErro($coleta, 'Falha ao recalcular os municípios: '.$e->getMessage());
            $this->seguirFila($coleta);

            throw $e;
        }

        $this->seguirFila($coleta);
    }

    // ── Fila ────────────────────────────────────────────────────────────────

    /** Depois de concluída/erro/cancelada: lote (FilaService) ou a fila antiga por grupo. */
    public function seguirFila(Coleta $coleta): void
    {
        if ($coleta->lote_id && Instalacao::fase11()) {
            app(FilaService::class)->aoTerminar($coleta->fresh() ?? $coleta);

            return;
        }
        if ($coleta->grupo) {
            $this->avancarFila($coleta->grupo);
        }
    }

    /** Inicia a próxima coleta "na_fila" do grupo, se nenhuma do grupo estiver rodando. */
    public function avancarFila(string $grupo): void
    {
        for ($i = 0; $i < 500; $i++) {
            $proxima = DB::transaction(function () use ($grupo) {
                $rodando = Coleta::where('grupo', $grupo)->whereIn('status', [Coleta::PENDENTE, Coleta::EM_ANDAMENTO])->lockForUpdate()->exists();
                if ($rodando) {
                    return null;
                }
                $c = Coleta::where('grupo', $grupo)->where('status', Coleta::NA_FILA)->orderBy('posicao_fila')->lockForUpdate()->first();
                $c?->forceFill(['status' => Coleta::PENDENTE])->save();

                return $c;
            });
            if (! $proxima) {
                return;
            }
            try {
                $this->iniciar($proxima, false);

                return;
            } catch (Throwable $e) {
                Log::warning('[dados] fila '.$grupo.': falha ao iniciar coleta '.$proxima->id.': '.$e->getMessage());
                // segue para a próxima: esta ficou em erro
            }
        }
    }

    // ── Estimativas e janelas ───────────────────────────────────────────────

    /** Janelas mensais da etapa de contratações: o ano (até hoje, se for o ano corrente). */
    public function mesesContratacoes(int $ano): array
    {
        return $this->janelas(Carbon::create($ano, 1, 1), Carbon::create($ano, 12, 31));
    }

    /** Janelas mensais da etapa de contratos: o ano + N meses do seguinte (decisão 12.1), até hoje. */
    public function mesesContratos(int $ano): array
    {
        $extra = max(0, (int) config('dados_gerenciais.pncp.contratos_meses_extra', 3));
        $fim = $extra > 0 ? Carbon::create($ano + 1, $extra, 1)->endOfMonth() : Carbon::create($ano, 12, 31);

        return $this->janelas(Carbon::create($ano, 1, 1), $fim);
    }

    /** Número de meses da etapa de contratos por ano (para a estimativa na tela). */
    public function mesesContratosPorAno(): array
    {
        $r = [];
        for ($a = Tempo::anoAtual(); $a >= (int) config('dados_gerenciais.ano_minimo'); $a--) {
            $r[$a] = count($this->mesesContratos($a));
        }

        return $r;
    }

    /** Dados do município para a estimativa: órgãos conhecidos e órgãos com capacitação por ano. */
    public function dadosEstimativa(string $ibge): array
    {
        return [
            'orgaos' => Orgao::where('codigo_ibge', $ibge)->count(),
            'orgaos_capacitacao' => DB::table('dg_contratacoes')->where('codigo_ibge', $ibge)->where('categoria', 'capacitacao')
                ->whereNotNull('orgao_id')->groupBy('ano')->selectRaw('ano, COUNT(DISTINCT orgao_id) as n')->pluck('n', 'ano')
                ->map(fn ($n) => (int) $n)->all(),
        ];
    }

    /** Segundos estimados da etapa de contratos (nº de órgãos × meses × ~35 s). */
    public function estimativaSegundos(int $orgaos, int $ano): int
    {
        return $orgaos * count($this->mesesContratos($ano)) * (int) config('dados_gerenciais.pncp.segundos_por_mes_orgao', 35);
    }

    // ── Apoio ───────────────────────────────────────────────────────────────

    public function ativaDoMunicipio(string $ibge, int $ano): ?Coleta
    {
        return Coleta::where('codigo_ibge', $ibge)->where('ano', $ano)->whereIn('status', Coleta::ATIVOS)->latest('id')->first();
    }

    /** Coleta de mercado ativa da mesma UF/ano/mês. */
    public function ativaDoMercado(string $uf, int $ano, int $mes): ?Coleta
    {
        return Coleta::where('modo', 'mercado')->where('uf', $uf)->where('ano', $ano)->where('mes', $mes)
            ->whereIn('status', Coleta::ATIVOS)->latest('id')->first();
    }

    public function marcarErro(Coleta $coleta, string $mensagem): void
    {
        $coleta->forceFill(['status' => Coleta::ERRO, 'erro_mensagem' => mb_substr($mensagem, 0, 1000)])->save();
        $execucao = $coleta->execucao_id ? Execucao::find($coleta->execucao_id) : null;
        if ($execucao && $execucao->status === Execucao::RODANDO) {
            $execucao->finalizar(Execucao::ERRO, $mensagem);
        }
    }

    public function janelas(Carbon $inicio, Carbon $fim): array
    {
        $hoje = Tempo::agora()->startOfDay();
        if ($fim->gt($hoje)) {
            $fim = $hoje->copy();
        }
        $r = [];
        for ($m = $inicio->copy()->startOfMonth(); $m->lte($fim); $m->addMonth()) {
            $ultimo = $m->copy()->endOfMonth();
            $r[] = ['inicio' => $m->format('Ymd'), 'fim' => ($ultimo->gt($fim) ? $fim : $ultimo)->format('Ymd')];
        }

        return $r;
    }

    public function validarAno(int $ano): void
    {
        if ($ano < (int) config('dados_gerenciais.ano_minimo') || $ano > Tempo::anoAtual()) {
            throw new InvalidArgumentException('Ano fora do intervalo do PNCP ('.config('dados_gerenciais.ano_minimo').' a '.Tempo::anoAtual().').');
        }
    }

    private function modo(string $modo): string
    {
        return array_key_exists($modo, Coleta::MODOS) ? $modo : 'completa';
    }
}
