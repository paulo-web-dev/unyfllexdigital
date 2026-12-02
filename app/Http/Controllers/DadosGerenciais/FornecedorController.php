<?php

namespace App\Http\Controllers\DadosGerenciais;

use App\Http\Controllers\Controller;
use App\Models\DadosGerenciais\CnpjProprio;
use App\Models\DadosGerenciais\Fornecedor;
use App\Services\DadosGerenciais\ConsultaService;
use App\Services\DadosGerenciais\Instalacao;
use Illuminate\Http\Request;

/** Ranking de fornecedores (capacitação por padrão), ficha do fornecedor e marcação de concorrente. */
class FornecedorController extends Controller
{
    public function __construct(private ConsultaService $consulta) {}

    public function index(Request $request)
    {
        if (! Instalacao::fase1()) {
            return view('dados.fornecedores.index', ['instalado' => false]);
        }
        $anos = $this->consulta->anosDisponiveis();
        $f = $request->only(['ano', 'uf', 'categoria', 'busca', 'concorrentes', 'clientes']);
        $f['categoria'] = in_array($f['categoria'] ?? null, ['capacitacao', 'consultoria', 'outros', 'todas'], true) ? $f['categoria'] : 'capacitacao';
        if (! array_key_exists('ano', $f)) {
            $f['ano'] = $anos[0] ?? null;
        }

        return view('dados.fornecedores.index', [
            'instalado' => true,
            'f' => $f,
            'anos' => $anos,
            'ranking' => $this->consulta->rankingFornecedores($f),
            'semId' => $this->consulta->semIdentificacao($f),
        ]);
    }

    public function show(Request $request, Fornecedor $fornecedor)
    {
        $ano = $request->filled('ano') ? (int) $request->query('ano') : null;

        return view('dados.fornecedores.show', [
            'fornecedor' => $fornecedor,
            'ano' => $ano,
            'anos' => $this->consulta->anosDisponiveis(),
            'unyflex' => in_array($fornecedor->cnpj, CnpjProprio::ativos(), true),
            'municipios' => $this->consulta->municipiosDoFornecedor($fornecedor->id, $ano),
            'registros' => $this->consulta->registrosDoFornecedor($fornecedor->id, $ano),
        ]);
    }

    public function concorrente(Fornecedor $fornecedor)
    {
        $fornecedor->forceFill(['marcado_concorrente' => ! $fornecedor->marcado_concorrente])->save();

        return back()->with('success', $fornecedor->marcado_concorrente
            ? ($fornecedor->razao_social ?: $fornecedor->cnpj).' marcado como concorrente.'
            : 'Marcação de concorrente removida.');
    }
}
