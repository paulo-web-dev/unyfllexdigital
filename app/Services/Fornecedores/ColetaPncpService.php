<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Busca;
use App\Models\Fornecedores\Contratacao;
use App\Models\Fornecedores\ContratacaoItem;
use App\Models\Fornecedores\Empresa;
use App\Models\Fornecedores\Execucao;
use App\Models\Fornecedores\Participacao;
use App\Rules\CnpjValido;
use App\Services\Fornecedores\Provedores\Normalizador;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Recebe os callbacks do workflow busca-pncp e grava tudo de forma IDEMPOTENTE:
 *   contratação  → upsert por numero_controle_pncp
 *   item         → upsert por (contratacao_id, numero_item)
 *   empresa      → upsert por CNPJ (14 dígitos, DV validado). PF/estrangeiro: descartado e contado.
 *   participação → upsert por (empresa_id, contratacao_id, numero_item)
 * Reenviar o mesmo lote não duplica registros nem soma totais em dobro.
 *
 * Os nomes de campo seguem a API do PNCP (camelCase), repassados pelo n8n sem tradução.
 */
class ColetaPncpService
{
    /** Campos da contratação guardados em `payload` (o resto é descartado para não inchar a tabela). */
    private const CAMPOS_PAYLOAD = [
        'numeroControlePNCP', 'numeroCompra', 'processo', 'anoCompra', 'sequencialCompra',
        'modalidadeId', 'modalidadeNome', 'modoDisputaId', 'modoDisputaNome', 'srp',
        'situacaoCompraId', 'situacaoCompraNome', 'informacaoComplementar', 'amparoLegal',
        'dataAberturaProposta', 'dataEncerramentoProposta', 'dataAtualizacaoGlobal',
        'linkSistemaOrigem', 'linkProcessoEletronico', 'usuarioNome', 'tipoInstrumentoConvocatorioNome',
        'orgaoEntidade', 'unidadeOrgao',
    ];

    public function __construct(private LeadService $leads) {}

    public function processarLote(Busca $busca, ?Execucao $execucao, array $lote): array
    {
        $modalidade = (int) $lote['modalidade'];
        $pagina = (int) $lote['pagina'];
        $totalPaginas = (int) $lote['total_paginas'];

        $cont = [
            'contratacoes' => 0, 'itens' => 0, 'participacoes' => 0, 'empresas_novas' => 0,
            'descartados_pf' => 0, 'cnpj_invalidos' => 0, 'contratacoes_invalidas' => 0,
        ];

        DB::transaction(function () use ($busca, $execucao, $lote, $modalidade, $pagina, $totalPaginas, &$cont) {
            // Trava a busca para serializar lotes concorrentes.
            $busca = Busca::whereKey($busca->id)->lockForUpdate()->first();

            foreach ((array) ($lote['contratacoes'] ?? []) as $c) {
                $this->gravarContratacao($busca, (array) $c, $cont);
            }

            // Progresso por modalidade (nunca retrocede).
            $progresso = $busca->progresso ?? [];
            $anterior = $progresso[(string) $modalidade] ?? ['pagina' => 0, 'total' => 0, 'ok' => false];
            $pag = max((int) $anterior['pagina'], $pagina);
            $tot = max($totalPaginas, 0);
            $progresso[(string) $modalidade] = ['pagina' => $pag, 'total' => $tot, 'ok' => $pag >= $tot];

            $busca->forceFill([
                'progresso' => $progresso,
                'ultima_pagina_processada' => array_sum(array_map(fn ($p) => (int) $p['pagina'], $progresso)),
                'total_paginas' => array_sum(array_map(fn ($p) => (int) $p['total'], $progresso)),
                'total_contratacoes' => $this->totalContratacoes($busca),
                'total_empresas_novas' => (int) $busca->total_empresas_novas + $cont['empresas_novas'],
                'status' => $busca->status === Busca::PENDENTE ? Busca::EM_ANDAMENTO : $busca->status,
                'iniciada_em' => $busca->iniciada_em ?? now(),
                'ultimo_lote_em' => now(),
            ])->save();

            if ($execucao) {
                $this->acumularResumo($execucao, "{$modalidade}:{$pagina}", $cont);
            }
        });

        return $cont + ['modalidade' => $modalidade, 'pagina' => $pagina, 'total_paginas' => $totalPaginas];
    }

    public function concluir(Busca $busca, ?Execucao $execucao, array $dados): void
    {
        DB::transaction(function () use ($busca, $execucao, $dados) {
            $busca = Busca::whereKey($busca->id)->lockForUpdate()->first();

            $pendentes = [];
            foreach ($busca->listaModalidades() as $m) {
                if (empty(($busca->progresso ?? [])[(string) $m]['ok'])) {
                    $pendentes[] = $m;
                }
            }

            $busca->forceFill([
                'status' => Busca::CONCLUIDA,
                'erro_mensagem' => $pendentes ? 'Concluída pelo n8n com modalidades sem confirmação de todas as páginas: '.implode(', ', $pendentes) : null,
                'total_contratacoes' => $this->totalContratacoes($busca),
                'concluida_em' => now(),
                'iniciada_em' => $busca->iniciada_em ?? now(),
            ])->save();

            if ($execucao) {
                $resumo = $execucao->resumoArray();
                $resumo['conclusao'] = array_filter([
                    'mensagem' => Arr::get($dados, 'mensagem'),
                    'total_registros_pncp' => Arr::get($dados, 'total_registros'),
                    'modalidades_pendentes' => $pendentes ?: null,
                ], fn ($v) => $v !== null);
                $execucao->resumo = json_encode($resumo, JSON_UNESCAPED_UNICODE);
                $execucao->finalizar(Execucao::SUCESSO);
            }
        });
    }

    public function registrarErro(Busca $busca, ?Execucao $execucao, array $dados): void
    {
        $mensagem = trim((string) ($dados['mensagem'] ?? 'Erro não informado pelo n8n.'));
        $onde = array_filter([
            isset($dados['modalidade']) ? 'modalidade '.$dados['modalidade'] : null,
            isset($dados['pagina']) ? 'página '.$dados['pagina'] : null,
            isset($dados['etapa']) ? 'etapa '.$dados['etapa'] : null,
        ]);
        $completa = $mensagem.($onde ? ' ('.implode(', ', $onde).')' : '');

        DB::transaction(function () use ($busca, $execucao, $dados, $completa) {
            $busca->forceFill(['status' => Busca::ERRO, 'erro_mensagem' => mb_substr($completa, 0, 1000)])->save();

            if ($execucao) {
                $detalhes = $dados['detalhes'] ?? null;
                $texto = $completa.($detalhes ? "\n\n".(is_string($detalhes) ? $detalhes : json_encode($detalhes, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) : '');
                $execucao->finalizar(Execucao::ERRO, $texto);
            }
        });
    }

    // ------------------------------------------------------------------------

    private function gravarContratacao(Busca $busca, array $c, array &$cont): void
    {
        $numero = trim((string) ($c['numeroControlePNCP'] ?? ''));
        if ($numero === '') {
            $cont['contratacoes_invalidas']++;

            return;
        }

        $orgaoCnpj = CnpjValido::normalizar(Arr::get($c, 'orgaoEntidade.cnpj'));

        // busca_id = PRIMEIRA busca que encontrou (gravado só na criação). O vínculo com todas
        // as buscas fica em forn_busca_contratacoes, que é a base dos totais de cada busca.
        $contratacao = Contratacao::firstOrNew(['numero_controle_pncp' => mb_substr($numero, 0, 60)]);
        if (! $contratacao->exists) {
            $contratacao->busca_id = $busca->id;
        }
        $contratacao->fill([
            'orgao_cnpj' => $orgaoCnpj,
            'orgao_nome' => $this->texto(Arr::get($c, 'orgaoEntidade.razaoSocial'), 255),
            'ano_compra' => $this->inteiro($c['anoCompra'] ?? null),
            'sequencial_compra' => $this->inteiro($c['sequencialCompra'] ?? null),
            'uf' => $this->texto(Arr::get($c, 'unidadeOrgao.ufSigla'), 2),
            'municipio' => $this->texto(Arr::get($c, 'unidadeOrgao.municipioNome'), 120),
            'codigo_ibge' => $this->texto(Arr::get($c, 'unidadeOrgao.codigoIbge'), 7),
            'modalidade' => $this->inteiro($c['modalidadeId'] ?? null),
            'modalidade_nome' => $this->texto($c['modalidadeNome'] ?? null, 80),
            'objeto' => $this->texto($c['objetoCompra'] ?? null, 16000),
            'valor_estimado' => $this->decimal($c['valorTotalEstimado'] ?? null),
            'valor_homologado' => $this->decimal($c['valorTotalHomologado'] ?? null),
            'data_publicacao' => $this->dataHora($c['dataPublicacaoPncp'] ?? null),
            'situacao' => $this->texto($c['situacaoCompraNome'] ?? null, 60),
            'payload' => Arr::only($c, self::CAMPOS_PAYLOAD),
        ])->save();

        DB::table('forn_busca_contratacoes')->insertOrIgnore([
            'busca_id' => $busca->id,
            'contratacao_id' => $contratacao->id,
            'created_at' => now(),
        ]);
        $cont['contratacoes']++;

        foreach ((array) ($c['itens'] ?? []) as $item) {
            $this->gravarItem($contratacao, (array) $item, $cont);
        }
    }

    private function gravarItem(Contratacao $contratacao, array $item, array &$cont): void
    {
        $numeroItem = $this->inteiro($item['numeroItem'] ?? null);
        if (! $numeroItem) {
            return;
        }

        ContratacaoItem::updateOrCreate(
            ['contratacao_id' => $contratacao->id, 'numero_item' => $numeroItem],
            [
                'descricao' => $this->texto($item['descricao'] ?? null, 16000),
                'quantidade' => $this->decimal($item['quantidade'] ?? null),
                'unidade_medida' => $this->texto($item['unidadeMedida'] ?? null, 40),
                'valor_unitario_estimado' => $this->decimal($item['valorUnitarioEstimado'] ?? null),
                'valor_total' => $this->decimal($item['valorTotal'] ?? null),
                'situacao' => $this->texto($item['situacaoCompraItemNome'] ?? null, 60),
                'tem_resultado' => (bool) ($item['temResultado'] ?? ! empty($item['resultados'])),
            ]
        );
        $cont['itens']++;

        $quantidadeItem = $this->decimal($item['quantidade'] ?? null);
        foreach ((array) ($item['resultados'] ?? []) as $r) {
            $this->gravarResultado($contratacao, $numeroItem, (array) $r, $cont, $quantidadeItem);
        }
    }

    /**
     * Valor total homologado do resultado (RecuperarCompraItemResultadoDTO do PNCP).
     * Ordem: valorTotalHomologado (valor oficial, já considera descontos) → unitário ×
     * quantidadeHomologada → unitário × quantidade do item → null. O cálculo é feito AQUI
     * (o n8n repassa os campos crus).
     */
    private function valorHomologado(array $r, ?float $quantidadeItem): ?float
    {
        $total = $this->decimal($r['valorTotalHomologado'] ?? null);
        if ($total !== null) {
            return round($total, 2);
        }

        $unitario = $this->decimal($r['valorUnitarioHomologado'] ?? null);
        $quantidade = $this->decimal($r['quantidadeHomologada'] ?? null) ?? $quantidadeItem;

        return ($unitario !== null && $quantidade !== null) ? round($unitario * $quantidade, 2) : null;
    }

    private function gravarResultado(Contratacao $contratacao, int $numeroItem, array $r, array &$cont, ?float $quantidadeItem = null): void
    {
        // Só pessoa jurídica. PF (CPF) e estrangeiro não são gravados (LGPD) — só contados.
        $tipoPessoa = strtoupper(trim((string) ($r['tipoPessoa'] ?? '')));
        $documento = preg_replace('/\D/', '', (string) ($r['niFornecedor'] ?? ''));
        if (($tipoPessoa !== '' && $tipoPessoa !== 'PJ') || ($tipoPessoa === '' && strlen($documento) !== 14)) {
            $cont['descartados_pf']++;

            return;
        }

        $cnpj = CnpjValido::normalizar($documento);
        if (! $cnpj || ! CnpjValido::valido($cnpj)) {
            $cont['cnpj_invalidos']++;

            return;
        }

        // Porte do PNCP tem códigos próprios (1 ME, 2 EPP, 3 Demais): padroniza pelo NOME.
        $porte = Normalizador::porte(null, $r['porteFornecedorNome'] ?? null);
        // localidadeFornecedor {uf, codigoIbgeMunicipio, nomeMunicipio}: reserva para a proximidade
        // da sede enquanto a empresa não for enriquecida (o enriquecimento sobrescreve).
        $local = is_array($r['localidadeFornecedor'] ?? null) ? $r['localidadeFornecedor'] : [];
        $localidade = array_filter([
            'uf' => Normalizador::texto(mb_strtoupper((string) ($local['uf'] ?? '')), 2),
            'municipio' => Normalizador::texto($local['nomeMunicipio'] ?? null, 120),
            'codigo_ibge' => Instalacao::fase2() ? Normalizador::ibge($local['codigoIbgeMunicipio'] ?? null) : null,
        ]);

        $empresa = Empresa::firstOrCreate(
            ['cnpj' => $cnpj],
            [
                'razao_social' => $this->texto($r['nomeRazaoSocialFornecedor'] ?? null, 255),
                'porte' => $porte,
                'is_mei' => false,
            ] + $localidade
        );
        if ($empresa->wasRecentlyCreated) {
            $cont['empresas_novas']++;
            $this->leads->automaticoParaNovaEmpresa($empresa);
        } else {
            // Razão social provisória (digitada na LP) dá lugar ao nome oficial do PNCP.
            $provisoria = (bool) ($empresa->razao_social_provisoria ?? false);
            $completar = array_filter([
                'razao_social' => $empresa->razao_social && ! $provisoria ? null : $this->texto($r['nomeRazaoSocialFornecedor'] ?? null, 255),
                'porte' => $empresa->porte ? null : $porte,
            ]);
            if (! $empresa->enriquecida_em) {
                foreach ($localidade as $campo => $valor) {
                    if (! $empresa->{$campo}) {
                        $completar[$campo] = $valor;
                    }
                }
            }
            if ($provisoria && isset($completar['razao_social'])) {
                $completar['razao_social_provisoria'] = false;
            }
            if ($completar) {
                $empresa->fill($completar)->save();
            }
        }

        // Situação a partir do que a API informa: resultado cancelado → participante;
        // SRP com ordem > 1 → classificado; demais → vencedor.
        $situacaoResultado = mb_strtolower((string) ($r['situacaoCompraItemResultadoNome'] ?? ''));
        $cancelado = (int) ($r['situacaoCompraItemResultadoId'] ?? 0) === 2 || str_contains($situacaoResultado, 'cancel');
        $ordem = $this->inteiro($r['ordemClassificacaoSrp'] ?? null);
        $situacao = $cancelado ? 'participante' : (($ordem && $ordem > 1) ? 'classificado' : 'vencedor');

        $valorHomologado = $this->valorHomologado($r, $quantidadeItem);

        $chave = ['empresa_id' => $empresa->id, 'contratacao_id' => $contratacao->id, 'numero_item' => $numeroItem];
        $existente = Participacao::where($chave)->first();

        // Linha vinda de ata (Fase 3) ou revisada por humano tem precedência sobre a API.
        if ($existente && ($existente->origem !== Participacao::ORIGEM_API || $existente->revisado_por)) {
            return;
        }

        Participacao::updateOrCreate($chave, [
            'situacao' => $situacao,
            'motivo' => $cancelado ? 'Resultado cancelado no PNCP' : null,
            'ordem_classificacao' => $ordem,
            'valor_homologado' => $valorHomologado,
            'origem' => Participacao::ORIGEM_API,
        ]);
        $cont['participacoes']++;
    }

    /** resumo.paginas["modalidade:pagina"] = contadores (reenvio sobrescreve com o maior valor). */
    private function acumularResumo(Execucao $execucao, string $chave, array $cont): void
    {
        $resumo = $execucao->resumoArray();
        $paginas = (array) ($resumo['paginas'] ?? []);
        $anterior = (array) ($paginas[$chave] ?? []);
        foreach ($cont as $k => $v) {
            $paginas[$chave][$k] = max((int) ($anterior[$k] ?? 0), (int) $v);
        }
        $paginas[$chave]['recebido_em'] = now()->toIso8601String();

        $totais = [];
        foreach ($paginas as $p) {
            foreach ($p as $k => $v) {
                if (is_int($v)) {
                    $totais[$k] = ($totais[$k] ?? 0) + $v;
                }
            }
        }

        $resumo['paginas'] = $paginas;
        $resumo['totais'] = $totais + ['lotes' => count($paginas)];
        $execucao->forceFill(['resumo' => json_encode($resumo, JSON_UNESCAPED_UNICODE)])->save();
    }

    /** Contratações vinculadas à busca (inclui as que outra busca já tinha encontrado antes). */
    private function totalContratacoes(Busca $busca): int
    {
        return DB::table('forn_busca_contratacoes')->where('busca_id', $busca->id)->count();
    }

    private function texto($v, int $max): ?string
    {
        if ($v === null || is_array($v)) {
            return null;
        }
        $s = trim((string) $v);

        return $s === '' ? null : mb_substr($s, 0, $max);
    }

    private function inteiro($v): ?int
    {
        return is_numeric($v) ? (int) $v : null;
    }

    private function decimal($v): ?float
    {
        return is_numeric($v) ? round((float) $v, 4) : null;
    }

    private function dataHora($v): ?Carbon
    {
        if (! $v) {
            return null;
        }
        try {
            return Carbon::parse($v);
        } catch (Throwable) {
            return null;
        }
    }
}
