<?php

namespace App\Http\Controllers\Fornecedores;

use App\Http\Controllers\Controller;
use App\Models\Fornecedores\Empresa;
use App\Services\Fornecedores\ConsultaService;
use App\Services\Fornecedores\Instalacao;
use Illuminate\Http\Request;

/** Base de empresas — leitura para todos os papéis (vendedor inclusive). */
class EmpresaController extends Controller
{
    public function __construct(private ConsultaService $consulta) {}

    public function index(Request $request)
    {
        if (! Instalacao::fase1()) {
            return view('fornecedores.empresas.index', ['instalado' => false, 'empresas' => null, 'portes' => []]);
        }

        return view('fornecedores.empresas.index', [
            'instalado' => true,
            'empresas' => $this->consulta->empresas($request),
            'portes' => $this->consulta->portes(),
        ]);
    }

    public function show(Empresa $empresa)
    {
        $resumo = $empresa->participacoes()
            ->selectRaw('situacao, COUNT(*) as total, SUM(valor_homologado) as valor')
            ->groupBy('situacao')->get()->keyBy('situacao');

        return view('fornecedores.empresas.show', [
            'empresa' => $empresa,
            'historico' => $this->consulta->historicoEmpresa($empresa),
            'resumo' => $resumo,
            'totalParticipacoes' => (int) $resumo->sum('total'),
            'orgaosDistintos' => $empresa->participacoes()->join('forn_contratacoes as c', 'c.id', '=', 'forn_participacoes.contratacao_id')->distinct()->count('c.orgao_cnpj'),
        ]);
    }
}
