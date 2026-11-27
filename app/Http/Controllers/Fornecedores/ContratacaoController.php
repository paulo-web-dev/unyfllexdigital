<?php

namespace App\Http\Controllers\Fornecedores;

use App\Http\Controllers\Controller;
use App\Models\Fornecedores\Contratacao;
use App\Services\Fornecedores\ConsultaService;
use App\Services\Fornecedores\Instalacao;
use Illuminate\Http\Request;

class ContratacaoController extends Controller
{
    public function index(Request $request, ConsultaService $consulta)
    {
        if (! Instalacao::fase1()) {
            return view('fornecedores.contratacoes.index', ['instalado' => false, 'contratacoes' => null]);
        }

        return view('fornecedores.contratacoes.index', [
            'instalado' => true,
            'contratacoes' => $consulta->contratacoes($request),
        ]);
    }

    public function show(Contratacao $contratacao)
    {
        $contratacao->load(['itensEmOrdem', 'busca', 'buscas', 'participacoes.empresa']);

        return view('fornecedores.contratacoes.show', [
            'c' => $contratacao,
            'participacoesPorItem' => $contratacao->participacoes->groupBy('numero_item'),
        ]);
    }
}
