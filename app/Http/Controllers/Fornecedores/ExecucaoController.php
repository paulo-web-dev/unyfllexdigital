<?php

namespace App\Http\Controllers\Fornecedores;

use App\Http\Controllers\Controller;
use App\Models\Fornecedores\Busca;
use App\Models\Fornecedores\Execucao;
use App\Services\Fornecedores\ConsultaService;
use App\Services\Fornecedores\Instalacao;
use Illuminate\Http\Request;

class ExecucaoController extends Controller
{
    public function index(Request $request, ConsultaService $consulta)
    {
        if (! Instalacao::fase1()) {
            return view('fornecedores.execucoes.index', ['instalado' => false, 'execucoes' => null]);
        }

        return view('fornecedores.execucoes.index', [
            'instalado' => true,
            'execucoes' => $consulta->execucoes($request),
        ]);
    }

    public function show(Execucao $execucao)
    {
        $busca = $execucao->referencia_tipo === 'busca' ? Busca::find($execucao->referencia_id) : null;

        return view('fornecedores.execucoes.show', [
            'ex' => $execucao,
            'resumo' => $execucao->resumoArray(),
            'busca' => $busca,
        ]);
    }
}
