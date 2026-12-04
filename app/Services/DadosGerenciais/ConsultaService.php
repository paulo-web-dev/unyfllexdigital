<?php

namespace App\Services\DadosGerenciais;

use App\Models\DadosGerenciais\Coleta;
use App\Models\DadosGerenciais\Contratacao;
use App\Models\DadosGerenciais\Contrato;
use App\Models\DadosGerenciais\Municipio;
use App\Models\DadosGerenciais\Orgao;
use App\Models\DadosGerenciais\ResumoMunicipioAno;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Consultas de leitura das telas (ficha do município, listas e rankings). Sem escrita. */
class ConsultaService
{
    public const ABAS = [
        'resumo' => ['Resumo', 'layout-grid'],
        'capacitacao' => ['Capacitação', 'graduation-cap'],
        'unyflex' => ['Unyflex', 'badge-check'],
        'concorrentes' => ['Concorrentes', 'swords'],
        'todas' => ['Todas as contratações', 'list'],
        'orgaos' => ['Órgãos', 'landmark'],
        'coletas' => ['Coletas', 'radar'],
    ];

    // ── Municípios ──────────────────────────────────────────────────────────

    public function listaMunicipios(array $f, int $ano)
    {
        $q = $this->queryMunicipios($f, $ano)
            ->select('m.*', 'r.total_contratado', 'r.total_capacitacao', 'r.total_unyflex', 'r.total_unyflex_capacitacao', 'r.qtd_capacitacao', 'r.id as resumo_id');
        if (Instalacao::coluna('dg_resumos_municipio_ano', 'cobertura')) {
            $q->addSelect('r.cobertura');
        }

        $ordem = $f['ordem'] ?? 'nome';
        match ($ordem) {
            'capacitacao' => $q->orderByRaw('r.total_capacitacao IS NULL')->orderByDesc('r.total_capacitacao'),
            'unyflex' => $q->orderByRaw('r.total_unyflex_capacitacao IS NULL')->orderByDesc('r.total_unyflex_capacitacao'),
            'coleta' => $q->orderByRaw('m.ultima_coleta_em IS NULL')->orderByDesc('m.ultima_coleta_em'),
            default => $q->orderBy('m.uf')->orderBy('m.nome'),
        };

        return $q->paginate(50)->withQueryString();
    }

    public function totaisMunicipios(array $f, int $ano): object
    {
        return $this->queryMunicipios($f, $ano)->selectRaw('
            COUNT(*) as municipios, COUNT(r.id) as coletados,
            COALESCE(SUM(r.total_capacitacao), 0) as total_capacitacao,
            COALESCE(SUM(r.total_unyflex_capacitacao), 0) as total_unyflex_capacitacao,
            COALESCE(SUM(r.total_contratado), 0) as total_contratado
        '.(Instalacao::coluna('dg_resumos_municipio_ano', 'cobertura') ? ", COALESCE(SUM(CASE WHEN r.cobertura = 'mercado' THEN 1 ELSE 0 END), 0) as parciais" : ''))->first();
    }

    private function queryMunicipios(array $f, int $ano)
    {
        $q = DB::table('dg_municipios as m')
            ->leftJoin('dg_resumos_municipio_ano as r', fn ($j) => $j->on('r.codigo_ibge', '=', 'm.codigo_ibge')->where('r.ano', '=', $ano));

        if (! empty($f['uf'])) {
            $q->where('m.uf', $f['uf']);
        }
        if (($f['cliente'] ?? '') !== '') {
            $q->where('m.cliente', (bool) $f['cliente']);
        }
        if (($f['coletado'] ?? '') === '1') {
            $q->whereNotNull('r.id');
        } elseif (($f['coletado'] ?? '') === '0') {
            $q->whereNull('r.id');
        }
        if (! empty($f['busca'])) {
            $b = trim($f['busca']);
            $q->where(fn ($w) => $w->where('m.nome', 'like', '%'.$b.'%')->orWhere('m.codigo_ibge', $b));
        }

        return $q;
    }

    // ── Ficha do município ──────────────────────────────────────────────────

    public function anosComDados(string $ibge): Collection
    {
        return ResumoMunicipioAno::where('codigo_ibge', $ibge)->orderBy('ano')->get();
    }

    public function contagensAbas(string $ibge, int $ano): array
    {
        $contr = DB::table('dg_contratacoes')->where('codigo_ibge', $ibge)->where('ano', $ano);
        $avulsos = DB::table('dg_contratos')->where('codigo_ibge', $ibge)->where('ano', $ano)->whereNull('contratacao_id');

        return [
            'capacitacao' => (clone $contr)->where('categoria', 'capacitacao')->count() + (clone $avulsos)->where('categoria', 'capacitacao')->count(),
            'unyflex' => DB::table('dg_valores')->where('codigo_ibge', $ibge)->where('ano', $ano)->where('is_unyflex', true)
                ->distinct()->count(DB::raw("CONCAT(origem_tipo, ':', origem_id)")),
            'concorrentes' => DB::table('dg_valores')->where('codigo_ibge', $ibge)->where('ano', $ano)->where('categoria', 'capacitacao')
                ->where('is_unyflex', false)->whereNotNull('fornecedor_id')->distinct()->count('fornecedor_id'),
            'todas' => (clone $contr)->count() + (clone $avulsos)->count(),
            'orgaos' => Orgao::where('codigo_ibge', $ibge)->count(),
            'coletas' => Coleta::where('codigo_ibge', $ibge)->count(),
        ];
    }

    /** Indicadores de cobertura (§1): o que não tem fornecedor ou valor identificado. */
    public function cobertura(string $ibge, int $ano, ?ResumoMunicipioAno $resumo): array
    {
        $semValor = DB::table('dg_contratacoes as c')->where('c.codigo_ibge', $ibge)->where('c.ano', $ano)
            ->whereNotExists(fn ($q) => $q->from('dg_valores as v')->whereColumn('v.origem_id', 'c.id')->where('v.origem_tipo', 'contratacao'))
            ->count();
        $pf = DB::table('dg_valores')->where('codigo_ibge', $ibge)->where('ano', $ano)->where('tipo_pessoa', 'PF')->where('fonte_valor', '<>', 'estimado');

        return [
            'sem_fornecedor' => (int) ($resumo->qtd_sem_fornecedor ?? 0),
            'so_estimado' => (int) ($resumo->qtd_so_estimado ?? 0),
            'sem_valor' => $semValor,
            'pf_qtd' => (clone $pf)->distinct()->count(DB::raw("CONCAT(origem_tipo, ':', origem_id)")),
            'pf_valor' => (float) (clone $pf)->sum('valor'),
        ];
    }

    /** Capacitação por fornecedor (gráfico): top N + PF + não identificado + demais. */
    public function capacitacaoPorFornecedor(string $ibge, int $ano, int $top = 8): array
    {
        $linhas = DB::table('dg_valores as v')->leftJoin('dg_fornecedores as f', 'f.id', '=', 'v.fornecedor_id')
            ->where('v.codigo_ibge', $ibge)->where('v.ano', $ano)->where('v.categoria', 'capacitacao')->where('v.fonte_valor', '<>', 'estimado')
            ->groupBy('v.fornecedor_id', 'v.tipo_pessoa', 'f.razao_social', 'v.is_unyflex')
            ->selectRaw('v.fornecedor_id, v.tipo_pessoa, f.razao_social, v.is_unyflex, SUM(v.valor) as total')
            ->orderByDesc('total')->get();

        $itens = [];
        $demais = 0.0;
        foreach ($linhas as $l) {
            $nome = $l->fornecedor_id ? ($l->razao_social ?: 'CNPJ sem nome') : ($l->tipo_pessoa === 'PF' ? 'Pessoa física (não identificada)' : 'Fornecedor não identificado');
            if ($l->fornecedor_id && ! $l->is_unyflex && count(array_filter($itens, fn ($i) => $i['tipo'] === 'pj')) >= $top) {
                $demais += (float) $l->total;

                continue;
            }
            $itens[] = ['nome' => $nome, 'valor' => round((float) $l->total, 2), 'tipo' => $l->is_unyflex ? 'unyflex' : ($l->fornecedor_id ? 'pj' : 'outro')];
        }
        if ($demais > 0) {
            $itens[] = ['nome' => 'Demais fornecedores', 'valor' => round($demais, 2), 'tipo' => 'outro'];
        }
        usort($itens, fn ($a, $b) => $b['valor'] <=> $a['valor']);

        return $itens;
    }

    /** Contratações (com valores e fornecedores) de um município/ano, filtradas. */
    public function contratacoes(string $ibge, int $ano, array $f, string $pagina = 'pagina', int $porPagina = 30)
    {
        $q = Contratacao::query()->where('codigo_ibge', $ibge)->where('ano', $ano)
            ->with(['orgao:id,razao_social,tipo', 'valores.fornecedor:id,razao_social,cnpj,marcado_concorrente']);

        if (! empty($f['categoria'])) {
            $q->where('categoria', $f['categoria']);
        }
        if (! empty($f['modalidade'])) {
            $q->where('modalidade_id', (int) $f['modalidade']);
        }
        if (! empty($f['unyflex'])) {
            $q->whereHas('valores', fn ($v) => $v->where('is_unyflex', true));
        }

        return $q->orderByDesc('data_publicacao')->orderByDesc('id')->paginate($porPagina, ['*'], $pagina)->withQueryString();
    }

    /** Contratos sem contratação ligada de um município/ano. */
    public function contratosAvulsos(string $ibge, int $ano, array $f, string $pagina = 'pagina_contratos', int $porPagina = 30)
    {
        $q = Contrato::query()->where('codigo_ibge', $ibge)->where('ano', $ano)->whereNull('contratacao_id')
            ->with(['orgao:id,razao_social', 'fornecedor:id,razao_social,cnpj']);
        if (! empty($f['categoria'])) {
            $q->where('categoria', $f['categoria']);
        }
        if (! empty($f['unyflex'])) {
            $q->whereIn('id', DB::table('dg_valores')->where('origem_tipo', 'contrato')->where('is_unyflex', true)->select('origem_id'));
        }

        return $q->orderByDesc('data_assinatura')->orderByDesc('id')->paginate($porPagina, ['*'], $pagina)->withQueryString();
    }

    /** Valores considerados dos contratos avulsos (origem contrato), indexados por contrato. */
    public function valoresDeContratos(Collection $ids): Collection
    {
        return $ids->isEmpty() ? collect() : DB::table('dg_valores')->where('origem_tipo', 'contrato')->whereIn('origem_id', $ids)
            ->get()->keyBy('origem_id');
    }

    public function concorrentes(string $ibge, int $ano): Collection
    {
        return DB::table('dg_valores as v')->join('dg_fornecedores as f', 'f.id', '=', 'v.fornecedor_id')
            ->where('v.codigo_ibge', $ibge)->where('v.ano', $ano)->where('v.categoria', 'capacitacao')
            ->where('v.fonte_valor', '<>', 'estimado')->where('v.is_unyflex', false)
            ->groupBy('f.id', 'f.razao_social', 'f.cnpj', 'f.marcado_concorrente', 'f.porte')
            ->selectRaw("f.id, f.razao_social, f.cnpj, f.marcado_concorrente, f.porte, SUM(v.valor) as total, COUNT(DISTINCT CONCAT(v.origem_tipo, ':', v.origem_id)) as qtd")
            ->orderByDesc('total')->get();
    }

    public function orgaos(string $ibge, int $ano): Collection
    {
        $totais = DB::table('dg_valores')->where('codigo_ibge', $ibge)->where('ano', $ano)->where('fonte_valor', '<>', 'estimado')
            ->groupBy('orgao_id')
            ->selectRaw("orgao_id, SUM(valor) as total, SUM(CASE WHEN categoria = 'capacitacao' THEN valor ELSE 0 END) as capacitacao,
                SUM(CASE WHEN is_unyflex = 1 THEN valor ELSE 0 END) as unyflex, COUNT(DISTINCT CONCAT(origem_tipo, ':', origem_id)) as qtd")
            ->get()->keyBy('orgao_id');

        return Orgao::where('codigo_ibge', $ibge)->orderBy('razao_social')->get()
            ->map(function (Orgao $o) use ($totais) {
                $t = $totais->get($o->id);
                $o->setAttribute('total_ano', (float) ($t->total ?? 0));
                $o->setAttribute('capacitacao_ano', (float) ($t->capacitacao ?? 0));
                $o->setAttribute('unyflex_ano', (float) ($t->unyflex ?? 0));
                $o->setAttribute('qtd_ano', (int) ($t->qtd ?? 0));

                return $o;
            })->sortByDesc('total_ano')->values();
    }

    // ── Busca global de contratações ────────────────────────────────────────

    public function buscaContratacoes(array $f)
    {
        $q = Contratacao::query()->from('dg_contratacoes as c')->select('c.*')
            ->join('dg_municipios as m', 'm.codigo_ibge', '=', 'c.codigo_ibge')
            ->addSelect('m.nome as municipio_nome', 'm.uf as municipio_uf')
            ->with(['orgao:id,razao_social', 'valores.fornecedor:id,razao_social,cnpj']);

        if (! empty($f['uf'])) {
            $q->where('m.uf', $f['uf']);
        }
        if (! empty($f['municipio'])) {
            $q->where('c.codigo_ibge', $f['municipio']);
        }
        if (! empty($f['ano'])) {
            $q->where('c.ano', (int) $f['ano']);
        }
        if (! empty($f['modalidade'])) {
            $q->where('c.modalidade_id', (int) $f['modalidade']);
        }
        if (! empty($f['categoria'])) {
            $q->where('c.categoria', $f['categoria']);
        }
        if (! empty($f['busca'])) {
            $b = '%'.trim($f['busca']).'%';
            $q->where(fn ($w) => $w->where('c.objeto', 'like', $b)->orWhere('c.numero_controle_pncp', 'like', $b));
        }
        if (! empty($f['fornecedor'])) {
            $termo = trim($f['fornecedor']);
            $digitos = preg_replace('/\D/', '', $termo);
            $ids = DB::table('dg_fornecedores')
                ->where(fn ($w) => $w->where('razao_social', 'like', '%'.$termo.'%')->when(strlen($digitos) >= 8, fn ($x) => $x->orWhere('cnpj', 'like', $digitos.'%')))
                ->limit(500)->pluck('id');
            $q->whereIn('c.id', DB::table('dg_valores')->where('origem_tipo', 'contratacao')->whereIn('fornecedor_id', $ids)->select('origem_id'));
        }
        if (! empty($f['unyflex'])) {
            $q->whereIn('c.id', DB::table('dg_valores')->where('origem_tipo', 'contratacao')->where('is_unyflex', true)->select('origem_id'));
        }
        if (! empty($f['sem_fornecedor'])) {
            $q->whereNotIn('c.id', DB::table('dg_valores')->where('origem_tipo', 'contratacao')
                ->where(fn ($w) => $w->whereNotNull('fornecedor_id')->orWhereNotNull('tipo_pessoa'))->select('origem_id'));
        }

        return $q->orderByDesc('c.data_publicacao')->orderByDesc('c.id')->paginate(50)->withQueryString();
    }

    // ── Fornecedores ────────────────────────────────────────────────────────

    public function rankingFornecedores(array $f)
    {
        $q = $this->queryValoresFornecedor($f)
            ->join('dg_fornecedores as f', 'f.id', '=', 'v.fornecedor_id')
            ->groupBy('f.id', 'f.razao_social', 'f.cnpj', 'f.marcado_concorrente', 'f.porte')
            ->selectRaw("f.id, f.razao_social, f.cnpj, f.marcado_concorrente, f.porte, MAX(v.is_unyflex) as is_unyflex, SUM(v.valor) as total,
                COUNT(DISTINCT v.codigo_ibge) as municipios, COUNT(DISTINCT CONCAT(v.origem_tipo, ':', v.origem_id)) as qtd");

        if (! empty($f['busca'])) {
            $b = trim($f['busca']);
            $d = preg_replace('/\D/', '', $b);
            $q->where(fn ($w) => $w->where('f.razao_social', 'like', '%'.$b.'%')->when(strlen($d) >= 8, fn ($x) => $x->orWhere('f.cnpj', 'like', $d.'%')));
        }
        if (! empty($f['concorrentes'])) {
            $q->where('f.marcado_concorrente', true);
        }

        return $q->orderByDesc('total')->paginate(50)->withQueryString();
    }

    /** Total de pessoa física / não identificado no mesmo recorte (para a nota do ranking). */
    public function semIdentificacao(array $f): object
    {
        return $this->queryValoresFornecedor($f)->whereNull('v.fornecedor_id')
            ->selectRaw("COALESCE(SUM(CASE WHEN v.tipo_pessoa = 'PF' THEN v.valor ELSE 0 END), 0) as pf,
                COALESCE(SUM(CASE WHEN v.tipo_pessoa IS NULL OR v.tipo_pessoa <> 'PF' THEN v.valor ELSE 0 END), 0) as nao_identificado")
            ->first();
    }

    private function queryValoresFornecedor(array $f)
    {
        $q = DB::table('dg_valores as v')->join('dg_municipios as m', 'm.codigo_ibge', '=', 'v.codigo_ibge')
            ->where('v.fonte_valor', '<>', 'estimado');
        if (! empty($f['ano'])) {
            $q->where('v.ano', (int) $f['ano']);
        }
        if (! empty($f['uf'])) {
            $q->where('m.uf', $f['uf']);
        }
        if (($f['categoria'] ?? 'capacitacao') !== 'todas') {
            $q->where('v.categoria', $f['categoria'] ?? 'capacitacao');
        }
        if (! empty($f['clientes'])) {
            $q->where('m.cliente', true);
        }

        return $q;
    }

    public function municipiosDoFornecedor(int $fornecedorId, ?int $ano): Collection
    {
        return DB::table('dg_valores as v')->join('dg_municipios as m', 'm.codigo_ibge', '=', 'v.codigo_ibge')
            ->where('v.fornecedor_id', $fornecedorId)->where('v.fonte_valor', '<>', 'estimado')
            ->when($ano, fn ($q) => $q->where('v.ano', $ano))
            ->groupBy('m.codigo_ibge', 'm.nome', 'm.uf', 'm.cliente', 'v.ano')
            ->selectRaw("m.codigo_ibge, m.nome, m.uf, m.cliente, v.ano, SUM(v.valor) as total,
                SUM(CASE WHEN v.categoria = 'capacitacao' THEN v.valor ELSE 0 END) as capacitacao,
                COUNT(DISTINCT CONCAT(v.origem_tipo, ':', v.origem_id)) as qtd")
            ->orderByDesc('v.ano')->orderByDesc('total')->get();
    }

    public function registrosDoFornecedor(int $fornecedorId, ?int $ano)
    {
        return DB::table('dg_valores as v')->join('dg_municipios as m', 'm.codigo_ibge', '=', 'v.codigo_ibge')
            ->leftJoin('dg_contratacoes as c', fn ($j) => $j->on('c.id', '=', 'v.origem_id')->where('v.origem_tipo', '=', 'contratacao'))
            ->leftJoin('dg_contratos as k', fn ($j) => $j->on('k.id', '=', 'v.origem_id')->where('v.origem_tipo', '=', 'contrato'))
            ->where('v.fornecedor_id', $fornecedorId)
            ->when($ano, fn ($q) => $q->where('v.ano', $ano))
            ->selectRaw('v.*, m.nome as municipio_nome, m.uf as municipio_uf, COALESCE(c.objeto, k.objeto) as objeto,
                COALESCE(c.data_publicacao, k.data_assinatura) as data_ref, c.modalidade_id')
            ->orderByDesc('v.ano')->orderByDesc('v.valor')->paginate(30)->withQueryString();
    }

    public function anosDisponiveis(): array
    {
        return DB::table('dg_resumos_municipio_ano')->distinct()->orderByDesc('ano')->pluck('ano')->map(fn ($a) => (int) $a)->all();
    }

    public function ultimaColeta(string $ibge, int $ano): ?Coleta
    {
        return Coleta::where('codigo_ibge', $ibge)->where('ano', $ano)->latest('id')->first();
    }

    public function anoPadrao(Municipio $m): int
    {
        return (int) (ResumoMunicipioAno::where('codigo_ibge', $m->codigo_ibge)->max('ano') ?: Tempo::anoAtual());
    }
}
