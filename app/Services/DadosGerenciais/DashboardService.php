<?php

namespace App\Services\DadosGerenciais;

use App\Models\DadosGerenciais\CnpjProprio;
use App\Models\DadosGerenciais\Execucao;
use App\Models\DadosGerenciais\Municipio;
use App\Models\DadosGerenciais\RegraClassificacao;
use Illuminate\Support\Facades\DB;

/**
 * KPIs do dashboard (CONTEXTO §4). Escopo:
 *   carteira = só municípios marcados como cliente;  todos = todos os municípios coletados no ano.
 * Tudo o que depende das tabelas da Fase 1 só é calculado se elas existirem.
 */
class DashboardService
{
    public function dados(int $ano, string $escopo): array
    {
        $base = [
            'ano' => $ano,
            'escopo' => $escopo,
            'fase1' => Instalacao::fase1(),
            'municipios' => Municipio::count(),
            'clientes' => Municipio::where('cliente', true)->count(),
            'cnpjs' => CnpjProprio::where('ativo', true)->count(),
            'regras' => RegraClassificacao::where('ativo', true)->count(),
            'anos' => [],
            'kpis' => null,
            'concorrentes' => collect(),
            'coletas' => collect(),
            'erros' => collect(),
            'erros_7d' => 0,
        ];

        if (! $base['fase1']) {
            return $base;
        }

        $resumos = DB::table('dg_resumos_municipio_ano as r')
            ->join('dg_municipios as m', 'm.codigo_ibge', '=', 'r.codigo_ibge')
            ->where('r.ano', $ano)
            ->when($escopo === 'carteira', fn ($q) => $q->where('m.cliente', true));

        $k = (clone $resumos)->selectRaw('
            COUNT(*) as municipios_coletados,
            COALESCE(SUM(r.total_contratado), 0) as total_contratado,
            COALESCE(SUM(r.total_capacitacao), 0) as total_capacitacao,
            COALESCE(SUM(r.total_unyflex), 0) as total_unyflex,
            COALESCE(SUM(r.total_unyflex_capacitacao), 0) as total_unyflex_capacitacao,
            COALESCE(SUM(r.qtd_capacitacao), 0) as qtd_capacitacao,
            COALESCE(SUM(CASE WHEN r.total_unyflex_capacitacao > 0 THEN 1 ELSE 0 END), 0) as municipios_com_unyflex
        '.(Instalacao::coluna('dg_resumos_municipio_ano', 'cobertura') ? ", COALESCE(SUM(CASE WHEN r.cobertura = 'mercado' THEN 1 ELSE 0 END), 0) as municipios_parciais" : ''))->first();

        $base['kpis'] = (array) $k;
        $base['anos'] = DB::table('dg_resumos_municipio_ano')->distinct()->orderByDesc('ano')->pluck('ano')->map(fn ($a) => (int) $a)->all();

        // Top concorrentes em capacitação (fornecedor identificado, não Unyflex).
        $base['concorrentes'] = DB::table('dg_valores as v')
            ->join('dg_fornecedores as f', 'f.id', '=', 'v.fornecedor_id')
            ->join('dg_municipios as m', 'm.codigo_ibge', '=', 'v.codigo_ibge')
            ->where('v.ano', $ano)->where('v.categoria', 'capacitacao')->where('v.is_unyflex', false)
            ->where('v.fonte_valor', '<>', 'estimado')
            ->when($escopo === 'carteira', fn ($q) => $q->where('m.cliente', true))
            ->groupBy('f.id', 'f.razao_social', 'f.cnpj', 'f.marcado_concorrente')
            ->selectRaw('f.id, f.razao_social, f.cnpj, f.marcado_concorrente, SUM(v.valor) as total, COUNT(DISTINCT v.codigo_ibge) as municipios')
            ->orderByDesc('total')->limit(6)->get();

        $base['coletas'] = DB::table('dg_coletas as c')
            ->leftJoin('dg_municipios as m', 'm.codigo_ibge', '=', 'c.codigo_ibge')
            ->select('c.*', 'm.nome as municipio_nome', 'm.uf as municipio_uf')
            ->orderByDesc('c.id')->limit(8)->get();

        $base['erros_7d'] = Execucao::where('status', Execucao::ERRO)->where('created_at', '>=', now()->subDays(7))->count();
        $base['erros'] = Execucao::where('status', Execucao::ERRO)->latest('id')->limit(5)->get();

        return $base;
    }
}
