<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Busca;
use App\Models\Fornecedores\Contratacao;
use App\Models\Fornecedores\Empresa;
use App\Models\Fornecedores\Execucao;
use App\Models\Fornecedores\Participacao;
use App\Models\Fornecedores\Usuario;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/** KPIs do dashboard. Só lê o que já existe; tabelas ausentes viram zeros + aviso. */
class DashboardService
{
    public function montar(Usuario $usuario): array
    {
        $dados = [
            'fase1' => Instalacao::fase1(),
            'kpis' => [
                'buscas' => 0, 'buscas_abertas' => 0, 'buscas_travadas' => 0,
                'contratacoes' => 0, 'contratacoes_30d' => 0,
                'empresas' => 0, 'empresas_30d' => 0,
                'participacoes' => 0, 'vencedoras' => 0,
                'execucoes_erro_7d' => 0,
            ],
            'buscasRecentes' => collect(),
            'execucoesErro' => collect(),
            'grafico' => ['labels' => [], 'valores' => []],
            'metaLigacoes' => $usuario->meta_ligacoes_dia,
        ];

        if (! $dados['fase1']) {
            return $dados;
        }

        try {
            $limite30 = now()->subDays(30);
            $k = &$dados['kpis'];
            $k['buscas'] = Busca::count();
            $k['buscas_abertas'] = Busca::whereIn('status', [Busca::PENDENTE, Busca::EM_ANDAMENTO])->count();
            $k['buscas_travadas'] = Busca::travadas()->count();
            $k['contratacoes'] = Contratacao::count();
            $k['contratacoes_30d'] = Contratacao::where('created_at', '>=', $limite30)->count();
            $k['empresas'] = Empresa::count();
            $k['empresas_30d'] = Empresa::where('created_at', '>=', $limite30)->count();
            $k['participacoes'] = Participacao::count();
            $k['vencedoras'] = Participacao::where('situacao', 'vencedor')->distinct()->count('empresa_id');
            $k['execucoes_erro_7d'] = Execucao::where('status', Execucao::ERRO)->where('iniciada_em', '>=', now()->subDays(7))->count();
            unset($k);

            $dados['buscasRecentes'] = Busca::latest('id')->limit(5)->get();
            $dados['execucoesErro'] = Execucao::where('status', Execucao::ERRO)->latest('id')->limit(5)->get();
            $dados['grafico'] = $this->empresasNovasPorDia(30);
        } catch (Throwable $e) {
            Log::warning('[fornecedores] dashboard: '.$e->getMessage());
        }

        return $dados;
    }

    /** Empresas novas por dia (últimos N dias), para o gráfico. */
    private function empresasNovasPorDia(int $dias): array
    {
        $inicio = now()->subDays($dias - 1)->startOfDay();
        $porDia = Empresa::where('created_at', '>=', $inicio)
            ->selectRaw('DATE(created_at) as dia, COUNT(*) as total')
            ->groupBy('dia')
            ->pluck('total', 'dia');

        $labels = [];
        $valores = [];
        for ($i = 0; $i < $dias; $i++) {
            $d = Carbon::parse($inicio)->addDays($i);
            $labels[] = $d->format('d/m');
            $valores[] = (int) ($porDia[$d->toDateString()] ?? 0);
        }

        return ['labels' => $labels, 'valores' => $valores];
    }
}
