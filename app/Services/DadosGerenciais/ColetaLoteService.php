<?php

namespace App\Services\DadosGerenciais;

use App\Models\DadosGerenciais\Coleta;
use App\Models\DadosGerenciais\Contratacao;
use App\Models\DadosGerenciais\ContratacaoItem;
use App\Models\DadosGerenciais\Contrato;
use App\Models\DadosGerenciais\Fornecedor;
use App\Models\DadosGerenciais\Orgao;
use App\Models\DadosGerenciais\Resultado;
use App\Rules\CnpjValido;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Grava os lotes enviados pelo n8n (POST /api/n8n/dados/lote). Tudo idempotente:
 *   contratação e contrato por numero_controle_pncp; item por contratação + número;
 *   resultado por item + chave_fornecedor; órgão e fornecedor por CNPJ.
 * Reprocessar não mexe em categoria manual nem em vinculo_interno/observacao_interna.
 *
 * LGPD (§7.4): fornecedor pessoa física (ou sem CNPJ válido) não tem nome nem documento
 * gravados — nem nas colunas, nem no payload JSON.
 *
 * Mercado (Fase 1.1): a coleta é de uma UF; cada contratação vai para o município de
 * unidadeOrgao.codigoIbge (só municípios da UF cadastrados em dg_municipios), com o mesmo
 * filtro de esfera municipal.
 */
class ColetaLoteService
{
    private array $contadores = [];

    /** Cache por UF: codigo_ibge => true. */
    private array $municipiosDaUf = [];

    private array $anosAfetados = [];

    /** @return array{gravadas:int, descartadas:int} */
    public function contratacoes(Coleta $coleta, array $lista, ?array $cursor): array
    {
        $this->contadores = [];
        $this->anosAfetados = [];
        $gravadas = 0;

        DB::transaction(function () use ($coleta, $lista, &$gravadas) {
            foreach ($lista as $c) {
                if (is_array($c) && $this->gravarContratacao($coleta, $c)) {
                    $gravadas++;
                }
            }
        });

        $this->atualizarColeta($coleta, 'contratacoes', $cursor, $gravadas, 0);

        return ['gravadas' => $gravadas, 'descartadas' => array_sum($this->contadores)];
    }

    /** @return array{gravados:int, descartados:int} */
    public function contratos(Coleta $coleta, array $lista, ?array $cursor): array
    {
        $this->contadores = [];
        $this->anosAfetados = [];
        $gravados = 0;

        DB::transaction(function () use ($coleta, $lista, &$gravados) {
            foreach ($lista as $k) {
                if (is_array($k) && $this->gravarContrato($coleta, $k)) {
                    $gravados++;
                }
            }
        });

        $this->atualizarColeta($coleta, 'contratos', $cursor, 0, $gravados);

        return ['gravados' => $gravados, 'descartados' => array_sum($this->contadores)];
    }

    // ── Contratações ────────────────────────────────────────────────────────

    private function gravarContratacao(Coleta $coleta, array $c): bool
    {
        $numero = trim((string) ($c['numeroControlePNCP'] ?? ''));
        if ($numero === '') {
            return $this->descartar('sem_numero');
        }

        if (! $this->esferaAceita($c['orgaoEntidade'] ?? [])) {
            return $this->descartar('fora_da_esfera');
        }
        $ibgeUnidade = (string) ($c['unidadeOrgao']['codigoIbge'] ?? '');
        if ($coleta->modo === 'mercado') {
            $ufUnidade = strtoupper(trim((string) ($c['unidadeOrgao']['ufSigla'] ?? '')));
            if ($ufUnidade !== '' && $ufUnidade !== $coleta->uf) {
                return $this->descartar('outra_uf');
            }
            if (! $this->municipioDaUf($ibgeUnidade, (string) $coleta->uf)) {
                return $this->descartar('municipio_desconhecido');
            }
            $ibge = $ibgeUnidade;
        } else {
            if ($ibgeUnidade !== '' && $ibgeUnidade !== $coleta->codigo_ibge) {
                return $this->descartar('outro_municipio');
            }
            $ibge = (string) $coleta->codigo_ibge;
        }

        $orgao = $this->orgao($c['orgaoEntidade'] ?? [], $c['unidadeOrgao'] ?? [], $ibge);
        if ($orgao === false) {
            return $this->descartar('fora_da_esfera');
        }

        $publicacao = $this->dataHora($c['dataPublicacaoPncp'] ?? null);
        $amparo = $c['amparoLegal'] ?? [];

        $registro = Contratacao::firstOrNew(['numero_controle_pncp' => $numero]);
        $anoAntigo = $registro->exists ? (int) $registro->ano : null;
        $registro->fill([
            'coleta_id' => $coleta->id,
            'orgao_id' => $orgao?->id,
            'codigo_ibge' => $ibge,
            'ano' => $publicacao ? (int) $publicacao->year : $coleta->ano,
            'ano_compra' => $this->int($c['anoCompra'] ?? null),
            'sequencial_compra' => $this->int($c['sequencialCompra'] ?? null),
            'modalidade_id' => $this->int($c['modalidadeId'] ?? null),
            'objeto' => $this->texto($c['objetoCompra'] ?? null),
            'informacao_complementar' => $this->texto($c['informacaoComplementar'] ?? null),
            'amparo_legal_codigo' => $this->int($amparo['codigo'] ?? null),
            'amparo_legal_nome' => $this->texto($amparo['nome'] ?? null, 255),
            'valor_estimado' => $this->decimal($c['valorTotalEstimado'] ?? null),
            'valor_homologado' => $this->decimal($c['valorTotalHomologado'] ?? null),
            'data_publicacao' => $publicacao,
            'situacao' => $this->texto($c['situacaoCompraNome'] ?? null, 80),
            'payload' => $this->payloadContratacao($c),
        ]);
        $registro->save();
        if ($anoAntigo !== null && $anoAntigo !== (int) $registro->ano) {
            $this->anosAfetados[] = $anoAntigo;
        }

        if (array_key_exists('itens', $c) && is_array($c['itens'])) {
            foreach ($c['itens'] as $item) {
                if (is_array($item)) {
                    $this->gravarItem($registro, $item);
                }
            }
        }

        $this->ligarContratos($registro);

        return true;
    }

    private function gravarItem(Contratacao $contratacao, array $i): void
    {
        $numero = $this->int($i['numeroItem'] ?? null);
        if (! $numero) {
            return;
        }

        $item = ContratacaoItem::updateOrCreate(
            ['contratacao_id' => $contratacao->id, 'numero_item' => $numero],
            [
                'descricao' => $this->texto($i['descricao'] ?? null),
                'material_ou_servico' => $this->texto($i['materialOuServico'] ?? null, 1),
                'quantidade' => $this->decimal($i['quantidade'] ?? null, 4),
                'unidade_medida' => $this->texto($i['unidadeMedida'] ?? null, 40),
                'valor_unitario_estimado' => $this->decimal($i['valorUnitarioEstimado'] ?? null, 4),
                'valor_total' => $this->decimal($i['valorTotal'] ?? null),
                'tem_resultado' => (bool) ($i['temResultado'] ?? false),
                'situacao' => $this->texto($i['situacaoCompraItemNome'] ?? null, 80),
            ]
        );

        // Resultados só são substituídos quando o n8n mandou a lista (item com temResultado).
        if (! array_key_exists('resultados', $i) || ! is_array($i['resultados'])) {
            return;
        }

        $chaves = [];
        foreach ($i['resultados'] as $r) {
            if (! is_array($r)) {
                continue;
            }
            $chave = $this->gravarResultado($contratacao, $item, $r);
            if ($chave) {
                $chaves[] = $chave;
            }
        }
        Resultado::where('item_id', $item->id)->when($chaves, fn ($q) => $q->whereNotIn('chave_fornecedor', $chaves))->delete();
    }

    private function gravarResultado(Contratacao $contratacao, ContratacaoItem $item, array $r): ?string
    {
        $seq = $this->int($r['sequencialResultado'] ?? null) ?? 0;
        [$tipoPessoa, $fornecedor] = $this->fornecedor($r);
        $chave = $fornecedor ? 'PJ:'.$fornecedor->id : $tipoPessoa.':'.$seq;

        $qtd = $this->decimal($r['quantidadeHomologada'] ?? null, 4);
        $unit = $this->decimal($r['valorUnitarioHomologado'] ?? null, 4);
        $total = $this->decimal($r['valorTotalHomologado'] ?? null);
        if ($total === null && $qtd !== null && $unit !== null) {
            $total = round((float) $qtd * (float) $unit, 2);
        }
        $situacao = $this->texto($r['situacaoCompraItemResultadoNome'] ?? null, 80);

        Resultado::updateOrCreate(
            ['item_id' => $item->id, 'chave_fornecedor' => $chave],
            [
                'contratacao_id' => $contratacao->id,
                'fornecedor_id' => $fornecedor?->id,
                'tipo_pessoa' => $tipoPessoa,
                'quantidade_homologada' => $qtd,
                'valor_unitario_homologado' => $unit,
                'valor_total' => $total,
                'data_resultado' => $this->data($r['dataResultado'] ?? null),
                'situacao' => $situacao,
                'cancelado' => $situacao !== null && str_contains(Texto::normalizar($situacao), 'cancel'),
            ]
        );

        return $chave;
    }

    /** Contratos que já estavam na base esperando esta contratação passam a herdar o ano dela. */
    private function ligarContratos(Contratacao $contratacao): void
    {
        $contratos = Contrato::where('numero_controle_compra', $contratacao->numero_controle_pncp)
            ->where(fn ($q) => $q->whereNull('contratacao_id')->orWhere('contratacao_id', '<>', $contratacao->id)->orWhere('ano', '<>', $contratacao->ano))
            ->get();

        foreach ($contratos as $k) {
            if ((int) $k->ano !== (int) $contratacao->ano) {
                $this->anosAfetados[] = (int) $k->ano;
            }
            $k->forceFill([
                'contratacao_id' => $contratacao->id,
                'ano' => $contratacao->ano,
                'categoria' => $contratacao->categoria,
                'categoria_origem' => 'contratacao',
            ])->save();
        }
    }

    // ── Contratos / empenhos ────────────────────────────────────────────────

    private function gravarContrato(Coleta $coleta, array $k): bool
    {
        $numero = trim((string) ($k['numeroControlePNCP'] ?? ''));
        if ($numero === '') {
            return $this->descartar('sem_numero');
        }

        $orgao = $this->orgao($k['orgaoEntidade'] ?? [], $k['unidadeOrgao'] ?? [], $coleta->codigo_ibge);
        if ($orgao === false) {
            return $this->descartar('fora_da_esfera');
        }

        [$tipoPessoa, $fornecedor] = $this->fornecedor($k);
        $compra = trim((string) ($k['numeroControlePncpCompra'] ?? '')) ?: null;
        $contratacao = $compra ? Contratacao::where('numero_controle_pncp', $compra)->first() : null;
        $assinatura = $this->data($k['dataAssinatura'] ?? null);
        $tipo = is_array($k['tipoContrato'] ?? null) ? $k['tipoContrato'] : [];

        $ano = $contratacao
            ? (int) $contratacao->ano
            : ($assinatura ? (int) $assinatura->year : ($this->int($k['anoContrato'] ?? null) ?? $coleta->ano));

        $registro = Contrato::firstOrNew(['numero_controle_pncp' => $numero]);
        $anoAntigo = $registro->exists ? (int) $registro->ano : null;
        $registro->fill([
            'numero_controle_compra' => $compra,
            'contratacao_id' => $contratacao?->id,
            'coleta_id' => $coleta->id,
            'orgao_id' => $orgao?->id,
            'codigo_ibge' => (string) ($k['unidadeOrgao']['codigoIbge'] ?? '') ?: ($orgao?->codigo_ibge ?: $coleta->codigo_ibge),
            'ano' => $ano,
            'fornecedor_id' => $fornecedor?->id,
            'tipo_pessoa' => $tipoPessoa,
            'tipo_contrato_id' => $this->int($tipo['id'] ?? null),
            'tipo_contrato' => $this->texto($tipo['nome'] ?? null, 80),
            'numero_contrato' => $this->texto($k['numeroContratoEmpenho'] ?? null, 80),
            'ano_contrato' => $this->int($k['anoContrato'] ?? null),
            'sequencial_contrato' => $this->int($k['sequencialContrato'] ?? null),
            'objeto' => $this->texto($k['objetoContrato'] ?? null),
            'valor_inicial' => $this->decimal($k['valorInicial'] ?? null),
            'valor_global' => $this->decimal($k['valorGlobal'] ?? null),
            'data_assinatura' => $assinatura,
            'vigencia_inicio' => $this->data($k['dataVigenciaInicio'] ?? null),
            'vigencia_fim' => $this->data($k['dataVigenciaFim'] ?? null),
            'data_publicacao' => $this->dataHora($k['dataPublicacaoPncp'] ?? null),
            'payload' => $this->payloadContrato($k, $fornecedor !== null),
        ]);
        if ($contratacao) {
            $registro->fill(['categoria' => $contratacao->categoria, 'categoria_origem' => 'contratacao']);
        } elseif ($registro->categoria_origem === 'contratacao') {
            $registro->fill(['categoria' => 'outros', 'categoria_origem' => 'padrao']);
        }
        $registro->save();

        if ($anoAntigo !== null && $anoAntigo !== $ano) {
            $this->anosAfetados[] = $anoAntigo;
        }
        if ($ano !== (int) $coleta->ano) {
            $this->anosAfetados[] = $ano;
        }

        return true;
    }

    // ── Apoio ───────────────────────────────────────────────────────────────

    private function esferaAceita(array $entidade): bool
    {
        $esfera = isset($entidade['esferaId']) ? (string) $entidade['esferaId'] : null;
        $esferas = (array) config('dados_gerenciais.pncp.esferas', ['M']);

        return $esfera === null || $esfera === '' || ! $esferas || in_array($esfera, $esferas, true);
    }

    private function municipioDaUf(string $ibge, string $uf): bool
    {
        if (! preg_match('/^\d{7}$/', $ibge)) {
            return false;
        }
        if (! isset($this->municipiosDaUf[$uf])) {
            $this->municipiosDaUf[$uf] = DB::table('dg_municipios')->where('uf', $uf)->pluck('codigo_ibge')->flip()->map(fn () => true)->all();
        }

        return isset($this->municipiosDaUf[$uf][$ibge]);
    }

    /**
     * Upsert do órgão. false = esfera fora da configuração (descartar o registro).
     * null = órgão sem CNPJ utilizável (grava o registro sem órgão).
     */
    private function orgao(array $entidade, array $unidade, string $ibgeColeta): Orgao|false|null
    {
        $esfera = isset($entidade['esferaId']) ? (string) $entidade['esferaId'] : null;
        $esferas = (array) config('dados_gerenciais.pncp.esferas', ['M']);
        if ($esfera !== null && $esfera !== '' && $esferas && ! in_array($esfera, $esferas, true)) {
            return false;
        }

        $cnpj = preg_replace('/\D/', '', (string) ($entidade['cnpj'] ?? ''));
        if (strlen($cnpj) !== 14) {
            return null;
        }

        $orgao = Orgao::firstOrNew(['cnpj' => $cnpj]);
        $razao = $this->texto($entidade['razaoSocial'] ?? null, 255);
        $orgao->fill([
            'razao_social' => $razao ?: $orgao->razao_social,
            'esfera' => $esfera ?: $orgao->esfera,
            'poder' => isset($entidade['poderId']) ? (string) $entidade['poderId'] : $orgao->poder,
            'codigo_ibge' => $orgao->codigo_ibge ?: ((string) ($unidade['codigoIbge'] ?? '') ?: $ibgeColeta),
        ]);
        if (! $orgao->tipo_manual) {
            $orgao->tipo = Orgao::inferirTipo($orgao->razao_social);
        }
        $orgao->save();

        return $orgao;
    }

    /**
     * [tipo_pessoa, Fornecedor|null]. Só PJ com CNPJ válido vira fornecedor.
     * PF, PE e PJ com documento inválido: nada é gravado além do tipo (LGPD).
     */
    private function fornecedor(array $r): array
    {
        $tipo = strtoupper(trim((string) ($r['tipoPessoa'] ?? ''))) ?: 'PJ';
        if (! in_array($tipo, ['PJ', 'PF', 'PE'], true)) {
            $tipo = 'PJ';
        }
        if ($tipo !== 'PJ') {
            $this->contar($tipo === 'PF' ? 'pessoa_fisica' : 'estrangeiro');

            return [$tipo, null];
        }

        $cnpj = CnpjValido::normalizar((string) ($r['niFornecedor'] ?? ''));
        if (! $cnpj || ! CnpjValido::valido($cnpj)) {
            $this->contar('cnpj_invalido');

            return ['PJ', null];
        }

        $f = Fornecedor::firstOrNew(['cnpj' => $cnpj]);
        $razao = $this->texto($r['nomeRazaoSocialFornecedor'] ?? null, 255);
        $f->fill([
            'razao_social' => $razao ?: $f->razao_social,
            'porte' => $this->texto($r['porteFornecedorNome'] ?? null, 60) ?: $f->porte,
            'natureza_juridica' => $this->texto($r['naturezaJuridicaNome'] ?? null, 160) ?: $f->natureza_juridica,
        ]);
        if ($f->isDirty() || ! $f->exists) {
            $f->save();
        }

        return ['PJ', $f];
    }

    /** Payload resumido da contratação (sem itens; não tem dado de fornecedor). */
    private function payloadContratacao(array $c): array
    {
        unset($c['itens']);

        return $c;
    }

    /** Payload do contrato sem dados de pessoa física / fornecedor não identificado / subcontratado. */
    private function payloadContrato(array $k, bool $fornecedorIdentificado): array
    {
        foreach (array_keys($k) as $campo) {
            $baixo = strtolower($campo);
            $doFornecedor = str_contains($baixo, 'fornecedor') || str_contains($baixo, 'subcontrat');
            $doSub = str_contains($baixo, 'subcontrat');
            if ($doSub || ($doFornecedor && ! $fornecedorIdentificado)) {
                unset($k[$campo]);
            }
        }

        return $k;
    }

    private function atualizarColeta(Coleta $coleta, string $etapa, ?array $cursor, int $contratacoes, int $contratos): void
    {
        DB::transaction(function () use ($coleta, $etapa, $cursor, $contratacoes, $contratos) {
            $c = Coleta::lockForUpdate()->find($coleta->id);
            $contadores = $c->contadores ?? [];
            foreach ($this->contadores as $k => $v) {
                $contadores[$k] = (int) ($contadores[$k] ?? 0) + $v;
            }
            $anos = array_values(array_unique(array_merge((array) ($contadores['anos_afetados'] ?? []), $this->anosAfetados)));
            $contadores['anos_afetados'] = array_values(array_filter($anos, fn ($a) => (int) $a !== (int) $c->ano));

            $c->forceFill([
                'status' => Coleta::EM_ANDAMENTO,
                'etapa' => $etapa,
                'cursor' => $cursor ? array_merge($cursor, ['etapa' => $etapa]) : $c->cursor,
                'lote_recebido_em' => now(),
                'iniciada_em' => $c->iniciada_em ?? now(),
                'total_lotes' => $c->total_lotes + 1,
                'total_contratacoes' => $c->total_contratacoes + $contratacoes,
                'total_contratos' => $c->total_contratos + $contratos,
                'contadores' => $contadores,
            ])->save();
            $coleta->setRawAttributes($c->getAttributes(), true);
        });
    }

    private function descartar(string $motivo): bool
    {
        $this->contar($motivo);

        return false;
    }

    private function contar(string $chave): void
    {
        $this->contadores[$chave] = ($this->contadores[$chave] ?? 0) + 1;
    }

    private function texto($v, ?int $max = null): ?string
    {
        if ($v === null || is_array($v)) {
            return null;
        }
        $t = trim((string) $v);
        if ($t === '') {
            return null;
        }

        return $max ? mb_substr($t, 0, $max) : $t;
    }

    private function int($v): ?int
    {
        return is_numeric($v) ? (int) $v : null;
    }

    private function decimal($v, int $casas = 2): ?string
    {
        if (! is_numeric($v)) {
            return null;
        }

        return number_format((float) $v, $casas, '.', '');
    }

    private function data($v): ?Carbon
    {
        if (! is_string($v) || trim($v) === '') {
            return null;
        }
        try {
            return Carbon::parse(substr(trim($v), 0, 10))->startOfDay();
        } catch (Throwable) {
            return null;
        }
    }

    /** Datas/hora do PNCP vêm no horário de Brasília, sem fuso: gravadas como estão. */
    private function dataHora($v): ?Carbon
    {
        if (! is_string($v) || trim($v) === '') {
            return null;
        }
        try {
            return Carbon::parse(trim($v));
        } catch (Throwable) {
            return null;
        }
    }
}
