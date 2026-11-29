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
            'fase3' => Instalacao::fase3(),
            'contratacoes' => $consulta->contratacoes($request),
        ]);
    }

    public function show(Contratacao $contratacao)
    {
        $contratacao->load(['itensEmOrdem', 'busca', 'buscas', 'participacoes.empresa']);
        $fase3 = Instalacao::fase3();

        return view('fornecedores.contratacoes.show', [
            'c' => $contratacao,
            'fase3' => $fase3,
            'documentos' => $fase3 ? $contratacao->documentos()->orderByDesc('id')->get() : collect(),
            'participacoesPorItem' => $contratacao->participacoes->groupBy('numero_item'),
        ]);
    }
}
