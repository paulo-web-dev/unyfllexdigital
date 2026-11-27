<?php

namespace App\Http\Controllers\Fornecedores;

use App\Http\Controllers\Controller;
use App\Models\Fornecedores\Empresa;
use App\Models\Fornecedores\Usuario;
use App\Services\Fornecedores\ConsultaService;
use App\Services\Fornecedores\EnriquecimentoService;
use App\Services\Fornecedores\Instalacao;
use App\Services\Fornecedores\LeadService;
use Illuminate\Http\Request;

/** Base de empresas — leitura para todos; enriquecer e gerar leads só admin/gestor (rotas). */
class EmpresaController extends Controller
{
    public function __construct(private ConsultaService $consulta) {}

    public function index(Request $request, EnriquecimentoService $enriquecimento)
    {
        if (! Instalacao::fase1()) {
            return view('fornecedores.empresas.index', ['instalado' => false, 'fase2' => false, 'empresas' => null, 'portes' => []]);
        }

        return view('fornecedores.empresas.index', [
            'instalado' => true,
            'fase2' => Instalacao::fase2(),
            'empresas' => $this->consulta->empresas($request),
            'portes' => $this->consulta->portes(),
            'pendentesEnriquecimento' => $enriquecimento->contarPendentes(),
            'usuario' => Usuario::atual(),
        ]);
    }

    public function show(Empresa $empresa)
    {
        $resumo = $empresa->participacoes()
            ->selectRaw('situacao, COUNT(*) as total, SUM(valor_homologado) as valor')
            ->groupBy('situacao')->get()->keyBy('situacao');

        return view('fornecedores.empresas.show', [
            'empresa' => $empresa,
            'fase2' => Instalacao::fase2(),
            'lead' => Instalacao::fase2() ? $empresa->lead()->with('responsavel:id,nome')->first() : null,
            'historico' => $this->consulta->historicoEmpresa($empresa),
            'resumo' => $resumo,
            'totalParticipacoes' => (int) $resumo->sum('total'),
            'orgaosDistintos' => $empresa->participacoes()->join('forn_contratacoes as c', 'c.id', '=', 'forn_participacoes.contratacao_id')->distinct()->count('c.orgao_cnpj'),
            'usuario' => Usuario::atual(),
        ]);
    }

    /** POST /empresas/{empresa}/enriquecer (admin, gestor) */
    public function enriquecer(Empresa $empresa, EnriquecimentoService $service)
    {
        abort_unless(Instalacao::fase2(), 503, 'Rode database/fornecedores/004_fase2.sql.');
        [, $disparou, $msg] = $service->solicitar([$empresa->id]);

        return back()->with($disparou ? 'success' : 'warning', $msg);
    }

    /** POST /empresas/enriquecer — ids[] selecionados (admin, gestor) */
    public function enriquecerSelecionadas(Request $request, EnriquecimentoService $service)
    {
        abort_unless(Instalacao::fase2(), 503, 'Rode database/fornecedores/004_fase2.sql.');
        $dados = $request->validate(['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['integer']], ['ids.required' => 'Selecione ao menos uma empresa.']);
        [$n, $disparou, $msg] = $service->solicitar($dados['ids']);

        return back()->with($disparou ? 'success' : 'warning', "{$n} empresa(s) marcada(s) para enriquecimento. {$msg}");
    }

    /** POST /empresas/gerar-leads — usa os mesmos filtros da lista (admin, gestor). */
    public function gerarLeads(Request $request, LeadService $leads)
    {
        abort_unless(Instalacao::fase2(), 503, 'Rode database/fornecedores/004_fase2.sql.');
        $query = $request->filled('ids')
            ? Empresa::whereIn('id', array_map('intval', (array) $request->input('ids')))
            : $this->consulta->filtroEmpresas($request);

        $r = $leads->gerar($query, Usuario::atual(), $request->filled('ids') ? 'selecionadas: '.count((array) $request->input('ids')) : $this->consulta->descreverFiltros($request));

        $msg = "{$r['criados']} lead(s) criado(s)";
        $msg .= $r['ja_existiam'] ? ", {$r['ja_existiam']} já existiam" : '';
        $msg .= $r['mei_ignorados'] ? ", {$r['mei_ignorados']} MEI ignorado(s) (Configurações)" : '';

        return back()->with('success', $msg.'.');
    }
}
