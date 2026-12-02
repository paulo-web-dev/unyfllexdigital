<?php

namespace App\Http\Controllers\DadosGerenciais;

use App\Http\Controllers\Controller;
use App\Models\DadosGerenciais\Coleta;
use App\Models\DadosGerenciais\Municipio;
use App\Models\DadosGerenciais\Orgao;
use App\Models\DadosGerenciais\ResumoMunicipioAno;
use App\Models\DadosGerenciais\Usuario;
use App\Services\DadosGerenciais\ColetaService;
use App\Services\DadosGerenciais\ConsultaService;
use App\Services\DadosGerenciais\Instalacao;
use App\Services\DadosGerenciais\Tempo;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Lista de municípios, ficha com 7 abas (§4.1), autocomplete e edição dos campos do painel. */
class MunicipioController extends Controller
{
    public function __construct(private ConsultaService $consulta) {}

    public function index(Request $request)
    {
        if (! Instalacao::fase1()) {
            return view('dados.municipios.index', ['instalado' => false]);
        }

        $ano = $this->ano($request->query('ano'));
        $f = $request->only(['uf', 'cliente', 'coletado', 'busca', 'ordem']);

        return view('dados.municipios.index', [
            'instalado' => true,
            'ano' => $ano,
            'f' => $f,
            'municipios' => $this->consulta->listaMunicipios($f, $ano),
            'totais' => $this->consulta->totaisMunicipios($f, $ano),
            'anos' => $this->consulta->anosDisponiveis(),
        ]);
    }

    /** GET /municipios/buscar?q= (autocomplete da coleta). */
    public function buscar(Request $request, ColetaService $coletas)
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2 || ! Instalacao::fase0()) {
            return response()->json([]);
        }

        $lista = Municipio::query()
            ->where(fn ($w) => $w->where('nome', 'like', $q.'%')->orWhere('nome', 'like', '% '.$q.'%')->orWhere('codigo_ibge', $q))
            ->orderByDesc('cliente')->orderBy('nome')->limit(15)->get(['codigo_ibge', 'nome', 'uf', 'cliente']);

        $fase1 = Instalacao::fase1();

        return response()->json($lista->map(fn (Municipio $m) => [
            'codigo_ibge' => $m->codigo_ibge, 'nome' => $m->nome, 'uf' => $m->uf, 'cliente' => (bool) $m->cliente,
        ] + ($fase1 ? $coletas->dadosEstimativa($m->codigo_ibge) : ['orgaos' => 0, 'orgaos_capacitacao' => []]))->values());
    }

    public function show(Request $request, Municipio $municipio)
    {
        if (! Instalacao::fase1()) {
            return view('dados.municipios.show', ['instalado' => false, 'municipio' => $municipio]);
        }

        $ano = $request->filled('ano') ? $this->ano($request->query('ano')) : $this->consulta->anoPadrao($municipio);
        $aba = array_key_exists((string) $request->query('aba'), ConsultaService::ABAS) ? $request->query('aba') : 'resumo';
        $ibge = $municipio->codigo_ibge;
        $resumo = ResumoMunicipioAno::where('codigo_ibge', $ibge)->where('ano', $ano)->first();
        $f = $request->only(['categoria', 'modalidade']);

        $dados = [
            'instalado' => true,
            'municipio' => $municipio,
            'ano' => $ano,
            'aba' => $aba,
            'f' => $f,
            'resumo' => $resumo,
            'historico' => $this->consulta->anosComDados($ibge),
            'contagens' => $this->consulta->contagensAbas($ibge, $ano),
            'cobertura' => $this->consulta->cobertura($ibge, $ano, $resumo),
            'ultimaColeta' => $this->consulta->ultimaColeta($ibge, $ano),
            'coletaAtiva' => Coleta::where('codigo_ibge', $ibge)->where('ano', $ano)->whereIn('status', Coleta::ATIVOS)->latest('id')->first(),
        ];

        $dados += match ($aba) {
            'resumo' => ['porFornecedor' => $this->consulta->capacitacaoPorFornecedor($ibge, $ano)],
            'capacitacao' => $this->listas($ibge, $ano, ['categoria' => 'capacitacao']),
            'unyflex' => $this->listas($ibge, $ano, ['unyflex' => 1]),
            'concorrentes' => ['concorrentes' => $this->consulta->concorrentes($ibge, $ano)],
            'todas' => $this->listas($ibge, $ano, $f, 50),
            'orgaos' => ['orgaos' => $this->consulta->orgaos($ibge, $ano)],
            'coletas' => ['coletas' => Coleta::where('codigo_ibge', $ibge)->with('usuario:id,nome')->orderByDesc('id')->paginate(30)->withQueryString()],
        };

        return view('dados.municipios.show', $dados);
    }

    /** PUT /municipios/{municipio} — cliente, cliente desde, observações (admin/gestor). */
    public function update(Request $request, Municipio $municipio)
    {
        $dados = $request->validate([
            'cliente' => ['nullable', 'boolean'],
            'cliente_desde' => ['nullable', 'date_format:d/m/Y'],
            'observacoes' => ['nullable', 'string', 'max:5000'],
        ], ['cliente_desde.date_format' => 'Use a data no formato dd/mm/aaaa.']);

        $municipio->forceFill([
            'cliente' => (bool) ($dados['cliente'] ?? false),
            'cliente_desde' => ! empty($dados['cliente_desde']) ? \Carbon\Carbon::createFromFormat('d/m/Y', $dados['cliente_desde'])->startOfDay() : null,
            'observacoes' => $dados['observacoes'] ?? null,
        ])->save();

        return back()->with('success', $municipio->nome_uf.' atualizado.');
    }

    /** PUT /orgaos/{orgao} — corrige o tipo do órgão (fica travado contra a inferência automática). */
    public function updateOrgao(Request $request, Orgao $orgao)
    {
        $dados = $request->validate(['tipo' => ['required', Rule::in(array_keys(Orgao::TIPOS))]]);
        $orgao->forceFill(['tipo' => $dados['tipo'], 'tipo_manual' => true])->save();

        return back()->with('success', 'Tipo do órgão atualizado.');
    }

    private function listas(string $ibge, int $ano, array $f, int $porPagina = 30): array
    {
        $avulsos = $this->consulta->contratosAvulsos($ibge, $ano, $f);

        return [
            'contratacoes' => $this->consulta->contratacoes($ibge, $ano, $f, 'pagina', $porPagina),
            'avulsos' => $avulsos,
            'valoresAvulsos' => $this->consulta->valoresDeContratos($avulsos->getCollection()->pluck('id')),
        ];
    }

    private function ano($valor): int
    {
        $ano = (int) ($valor ?: Tempo::anoAtual());

        return max((int) config('dados_gerenciais.ano_minimo'), min($ano, Tempo::anoAtual()));
    }
}
