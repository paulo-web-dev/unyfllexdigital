<?php

namespace App\Http\Controllers\Fornecedores;

use App\Http\Controllers\Controller;
use App\Models\Fornecedores\Usuario;
use App\Services\Fornecedores\DashboardService;
use App\Services\Fornecedores\Instalacao;
use App\Services\Fornecedores\PagamentoPropostaService;
use App\Services\Fornecedores\PropostaMetricasService;

class DashboardController extends Controller
{
    public function index(DashboardService $service, PropostaMetricasService $propostas)
    {
        $usuario = Usuario::atual();

        return view('fornecedores.dashboard', $service->montar($usuario) + [
            'usuario' => $usuario,
            // Propostas (008): mesmas métricas da tela Propostas, sem filtro; aprovações pendentes e comissão só para admin.
            'propostasMetricas' => Instalacao::propostas() ? $propostas->resumo($usuario) : null,
            // Pagamentos (009): estorno/chargeback/remoção para o admin; boletos vencidos para quem vê a proposta.
            'pagamentosAlertas' => Instalacao::pagamentos() ? app(PagamentoPropostaService::class)->alertas($usuario) : null,
        ]);
    }
}
