<?php

namespace App\Http\Controllers\DadosGerenciais;

use App\Http\Controllers\Controller;
use App\Models\DadosGerenciais\Execucao;
use App\Services\DadosGerenciais\Instalacao;
use Illuminate\Http\Request;

/** Log de execuções (n8n, IA, importação, classificação): status, duração, tokens, custo e erro. */
class ExecucaoController extends Controller
{
    public function index(Request $request)
    {
        if (! Instalacao::fase0()) {
            return view('dados.execucoes.index', ['instalado' => false]);
        }
        $tipo = $request->query('tipo');
        $status = $request->query('status');

        $execucoes = Execucao::query()
            ->when(in_array($tipo, Execucao::TIPOS, true), fn ($q) => $q->where('tipo', $tipo))
            ->when(in_array($status, [Execucao::RODANDO, Execucao::SUCESSO, Execucao::ERRO], true), fn ($q) => $q->where('status', $status))
            ->when($request->filled('workflow'), fn ($q) => $q->where('workflow', $request->query('workflow')))
            ->latest('id')->paginate(40)->withQueryString();

        return view('dados.execucoes.index', [
            'instalado' => true,
            'execucoes' => $execucoes,
            'tipo' => $tipo,
            'status' => $status,
            'workflows' => Execucao::query()->whereNotNull('workflow')->distinct()->orderBy('workflow')->pluck('workflow'),
        ]);
    }

    public function show(Execucao $execucao)
    {
        return view('dados.execucoes.show', ['e' => $execucao]);
    }
}
