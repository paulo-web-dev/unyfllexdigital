<?php

namespace App\Services\DadosGerenciais;

use App\Models\DadosGerenciais\ResumoMunicipioAno;
use Illuminate\Support\Facades\DB;

/** Recalcula dg_resumos_municipio_ano a partir de dg_valores (valores "estimado" ficam fora dos totais). */
class ResumoService
{
    public function existe(string $ibge, int $ano): bool
    {
        return ResumoMunicipioAno::where('codigo_ibge', $ibge)->where('ano', $ano)->exists();
    }

    public function recalcular(string $ibge, int $ano): ResumoMunicipioAno
    {
        $v = DB::table('dg_valores')->where('codigo_ibge', $ibge)->where('ano', $ano)->selectRaw("
            COALESCE(SUM(CASE WHEN fonte_valor <> 'estimado' THEN valor ELSE 0 END), 0) AS total_contratado,
            COALESCE(SUM(CASE WHEN fonte_valor <> 'estimado' AND categoria = 'capacitacao' THEN valor ELSE 0 END), 0) AS total_capacitacao,
            COALESCE(SUM(CASE WHEN fonte_valor <> 'estimado' AND is_unyflex = 1 THEN valor ELSE 0 END), 0) AS total_unyflex,
            COALESCE(SUM(CASE WHEN fonte_valor <> 'estimado' AND is_unyflex = 1 AND categoria = 'capacitacao' THEN valor ELSE 0 END), 0) AS total_unyflex_capacitacao,
            COUNT(DISTINCT CASE WHEN fonte_valor = 'homologado' THEN CONCAT(origem_tipo, ':', origem_id) END) AS qtd_sem_fornecedor,
            COUNT(DISTINCT CASE WHEN fonte_valor = 'estimado' THEN CONCAT(origem_tipo, ':', origem_id) END) AS qtd_so_estimado
        ")->first();

        $contratacoes = DB::table('dg_contratacoes')->where('codigo_ibge', $ibge)->where('ano', $ano);
        $avulsos = DB::table('dg_contratos')->where('codigo_ibge', $ibge)->where('ano', $ano)->whereNull('contratacao_id');

        $orgaos = (clone $contratacoes)->whereNotNull('orgao_id')->select('orgao_id')
            ->union((clone $avulsos)->whereNotNull('orgao_id')->select('orgao_id'))
            ->get()->pluck('orgao_id')->unique()->count();

        return ResumoMunicipioAno::updateOrCreate(
            ['codigo_ibge' => $ibge, 'ano' => $ano],
            [
                'total_contratado' => $v->total_contratado,
                'total_capacitacao' => $v->total_capacitacao,
                'total_unyflex' => $v->total_unyflex,
                'total_unyflex_capacitacao' => $v->total_unyflex_capacitacao,
                'qtd_contratacoes' => (clone $contratacoes)->count(),
                'qtd_capacitacao' => (clone $contratacoes)->where('categoria', 'capacitacao')->count()
                    + (clone $avulsos)->where('categoria', 'capacitacao')->count(),
                'qtd_contratos_avulsos' => (clone $avulsos)->count(),
                'qtd_sem_fornecedor' => (int) $v->qtd_sem_fornecedor,
                'qtd_so_estimado' => (int) $v->qtd_so_estimado,
                'qtd_orgaos' => $orgaos,
                'recalculado_em' => now(),
            ]
        );
    }
}
