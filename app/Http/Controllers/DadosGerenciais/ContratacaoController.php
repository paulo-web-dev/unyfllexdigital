<?php

namespace App\Http\Controllers\DadosGerenciais;

use App\Http\Controllers\Controller;
use App\Models\DadosGerenciais\Contratacao;
use App\Models\DadosGerenciais\Contrato;
use App\Models\DadosGerenciais\Municipio;
use App\Models\DadosGerenciais\Usuario;
use App\Services\DadosGerenciais\ClassificacaoService;
use App\Services\DadosGerenciais\ConsultaService;
use App\Services\DadosGerenciais\Instalacao;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/** Busca global de contratações, detalhe, contrato, reclassificação e campos internos. */
class ContratacaoController extends Controller
{
    public function __construct(private ConsultaService $consulta) {}

    public function index(Request $request)
    {
        if (! Instalacao::fase1()) {
            return view('dados.contratacoes.index', ['instalado' => false]);
        }
        $f = $request->only(['uf', 'municipio', 'ano', 'modalidade', 'categoria', 'fornecedor', 'unyflex', 'sem_fornecedor', 'busca']);

        return view('dados.contratacoes.index', [
            'instalado' => true,
            'f' => $f,
            'contratacoes' => $this->consulta->buscaContratacoes($f),
            'anos' => $this->consulta->anosDisponiveis(),
            'municipio' => ! empty($f['municipio']) ? Municipio::where('codigo_ibge', $f['municipio'])->first() : null,
        ]);
    }

    public function show(Contratacao $contratacao)
    {
        $contratacao->load([
            'municipio', 'orgao', 'revisor:id,nome',
            'itensEmOrdem.resultados.fornecedor:id,razao_social,cnpj',
            'contratos.fornecedor:id,razao_social,cnpj',
            'valores.fornecedor:id,razao_social,cnpj,marcado_concorrente',
        ]);

        return view('dados.contratacoes.show', ['c' => $contratacao]);
    }

    public function contrato(Contrato $contrato)
    {
        $contrato->load(['municipio', 'orgao', 'fornecedor', 'contratacao', 'revisor:id,nome']);

        return view('dados.contratacoes.contrato', [
            'k' => $contrato,
            'valor' => \App\Models\DadosGerenciais\Valor::where('origem_tipo', 'contrato')->where('origem_id', $contrato->id)->first(),
        ]);
    }

    public function reclassificar(Request $request, Contratacao $contratacao, ClassificacaoService $classificacao)
    {
        $categoria = $this->categoria($request);
        try {
            $classificacao->reclassificarContratacao($contratacao, $categoria, Usuario::atual());
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $categoria === 'automatica'
            ? 'Contratação devolvida para a classificação automática; totais recalculados.'
            : 'Contratação reclassificada como '.config('dados_gerenciais.categorias.'.$categoria).'; totais de '.$contratacao->ano.' recalculados.');
    }

    public function reclassificarContrato(Request $request, Contrato $contrato, ClassificacaoService $classificacao)
    {
        $categoria = $this->categoria($request);
        try {
            $classificacao->reclassificarContrato($contrato, $categoria, Usuario::atual());
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Contrato reclassificado; totais de '.$contrato->ano.' recalculados.');
    }

    /** PUT /contratacoes/{id}/interno — vínculo e observação internos (separação das vendas Unyflex). */
    public function interno(Request $request, Contratacao $contratacao)
    {
        $dados = $request->validate([
            'vinculo_interno' => ['nullable', 'string', 'max:190'],
            'observacao_interna' => ['nullable', 'string', 'max:5000'],
        ]);
        $contratacao->forceFill([
            'vinculo_interno' => trim((string) ($dados['vinculo_interno'] ?? '')) ?: null,
            'observacao_interna' => trim((string) ($dados['observacao_interna'] ?? '')) ?: null,
        ])->save();

        return back()->with('success', 'Campos internos salvos.');
    }

    private function categoria(Request $request): string
    {
        return $request->validate([
            'categoria' => ['required', Rule::in(array_merge(array_keys(config('dados_gerenciais.categorias')), ['automatica']))],
        ], ['categoria.required' => 'Escolha a categoria.'])['categoria'];
    }
}
