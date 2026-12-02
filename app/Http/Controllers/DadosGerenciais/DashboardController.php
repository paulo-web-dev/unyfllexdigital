<?php

namespace App\Http\Controllers\DadosGerenciais;

use App\Http\Controllers\Controller;
use App\Services\DadosGerenciais\DashboardService;
use App\Services\DadosGerenciais\Instalacao;
use App\Services\DadosGerenciais\Tempo;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request, DashboardService $service)
    {
        if (! Instalacao::fase0()) {
            return view('dados.dashboard', ['instalado' => false]);
        }

        $ano = $this->ano($request);
        $escopo = $request->query('escopo') === 'todos' ? 'todos' : 'carteira';

        return view('dados.dashboard', ['instalado' => true] + $service->dados($ano, $escopo));
    }

    private function ano(Request $request): int
    {
        $ano = (int) $request->query('ano', Tempo::anoAtual());

        return max((int) config('dados_gerenciais.ano_minimo'), min($ano, Tempo::anoAtual()));
    }
}
