<?php

namespace App\Http\Controllers\DadosGerenciais;

use App\Http\Controllers\Controller;
use App\Models\DadosGerenciais\Coleta;
use App\Models\DadosGerenciais\Municipio;
use App\Models\DadosGerenciais\Usuario;
use App\Services\DadosGerenciais\ColetaService;
use App\Services\DadosGerenciais\Instalacao;
use App\Services\DadosGerenciais\Tempo;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use RuntimeException;

/** Coletas (admin/gestor): criar, todos os clientes, lista, detalhe, retomar, reprocessar, cancelar. */
class ColetaController extends Controller
{
    public function __construct(private ColetaService $service) {}

    public function index(Request $request)
    {
        if (! Instalacao::fase1()) {
            return view('dados.coletas.index', ['instalado' => false]);
        }

        $status = $request->query('status');
        $coletas = Coleta::query()
            ->with(['municipio:codigo_ibge,nome,uf', 'usuario:id,nome'])
            ->when(array_key_exists((string) $status, Coleta::STATUS), fn ($q) => $q->where('status', $status))
            ->when($request->filled('ano'), fn ($q) => $q->where('ano', (int) $request->query('ano')))
            ->when($request->filled('grupo'), fn ($q) => $q->where('grupo', $request->query('grupo')))
            ->orderByRaw("FIELD(status, 'em_andamento', 'pendente', 'na_fila') DESC")
            ->orderByDesc('id')
            ->paginate(30)->withQueryString();

        $municipioInicial = null;
        if ($request->filled('municipio')) {
            $m = Municipio::where('codigo_ibge', $request->query('municipio'))->first();
            if ($m) {
                $municipioInicial = ['codigo_ibge' => $m->codigo_ibge, 'nome' => $m->nome, 'uf' => $m->uf, 'cliente' => (bool) $m->cliente]
                    + $this->service->dadosEstimativa($m->codigo_ibge);
            }
        }

        return view('dados.coletas.index', [
            'instalado' => true,
            'coletas' => $coletas,
            'status' => $status,
            'anoAtual' => Tempo::anoAtual(),
            'anoSelecionado' => (int) ($request->query('ano') ?: Tempo::anoAtual()),
            'mesesPorAno' => $this->service->mesesContratosPorAno(),
            'municipioInicial' => $municipioInicial,
            'clientes' => Municipio::where('cliente', true)->count(),
            'orgaosClientes' => \App\Models\DadosGerenciais\Orgao::whereIn('codigo_ibge', Municipio::where('cliente', true)->select('codigo_ibge'))->count(),
            'configurado' => config('dados_gerenciais.n8n.webhook_coleta') && config('dados_gerenciais.n8n.secret'),
        ]);
    }

    public function store(Request $request)
    {
        $dados = $request->validate([
            'codigo_ibge' => ['required', 'digits:7', Rule::exists('dg_municipios', 'codigo_ibge')],
            'ano' => ['required', 'integer', 'min:'.config('dados_gerenciais.ano_minimo'), 'max:'.Tempo::anoAtual()],
            'modo' => ['required', Rule::in(array_keys(Coleta::MODOS))],
        ], [
            'codigo_ibge.required' => 'Escolha o município na lista.',
            'codigo_ibge.digits' => 'Escolha o município na lista.',
            'codigo_ibge.exists' => 'Município não encontrado. Importe os municípios primeiro.',
        ]);

        $municipio = Municipio::where('codigo_ibge', $dados['codigo_ibge'])->firstOrFail();

        try {
            $coleta = $this->service->criar($municipio, (int) $dados['ano'], $dados['modo'], Usuario::atual());
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', 'Coleta criada, mas o disparo no n8n falhou: '.$e->getMessage().' Ela ficou com erro; corrija e use "retomar".');
        }

        return redirect()->route('dg.coletas.show', $coleta)->with('success', 'Coleta de '.$municipio->nome_uf.' '.$coleta->ano.' enviada ao n8n.');
    }

    /** POST /coletas/clientes — todos os municípios clientes do ano, em sequência. */
    public function clientes(Request $request)
    {
        $dados = $request->validate([
            'ano' => ['required', 'integer', 'min:'.config('dados_gerenciais.ano_minimo'), 'max:'.Tempo::anoAtual()],
            'modo' => ['required', Rule::in(array_keys(Coleta::MODOS))],
        ]);

        try {
            $r = $this->service->criarClientes((int) $dados['ano'], $dados['modo'], Usuario::atual());
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        if (! $r['criadas']) {
            return back()->with('warning', 'Nenhuma coleta criada: todos os clientes já têm coleta ativa em '.$dados['ano'].'.');
        }

        return redirect()->route('dg.coletas.index', ['grupo' => $r['grupo']])
            ->with('success', "{$r['criadas']} coleta(s) na fila de {$dados['ano']}, processadas uma de cada vez".($r['puladas'] ? " ({$r['puladas']} já tinham coleta ativa)." : '.'));
    }

    public function show(Coleta $coleta)
    {
        if (! Instalacao::fase1()) {
            return view('dados.coletas.index', ['instalado' => false]);
        }
        $coleta->load(['municipio', 'usuario:id,nome', 'execucao']);

        return view('dados.coletas.show', [
            'coleta' => $coleta,
            'execucoes' => \App\Models\DadosGerenciais\Execucao::where('referencia_tipo', 'coleta')->where('referencia_id', $coleta->id)->latest('id')->limit(10)->get(),
            'fila' => $coleta->grupo ? Coleta::where('grupo', $coleta->grupo)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status') : collect(),
            'estimativa' => $this->service->estimativaSegundos(max(1, $coleta->total_orgaos), $coleta->ano),
        ]);
    }

    public function retomar(Coleta $coleta)
    {
        return $this->acao(fn () => $this->service->retomar($coleta), 'Coleta retomada a partir de: '.$coleta->descricaoCursor().'.');
    }

    public function reprocessar(Coleta $coleta)
    {
        return $this->acao(fn () => $this->service->reprocessar($coleta), 'Coleta reiniciada do zero (classificações manuais e campos internos mantidos).');
    }

    public function cancelar(Coleta $coleta)
    {
        return $this->acao(fn () => $this->service->cancelar($coleta, Usuario::atual()), 'Coleta cancelada. O n8n para no próximo lote.');
    }

    private function acao(callable $fn, string $ok)
    {
        try {
            $fn();
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        } catch (RuntimeException $e) {
            return back()->with('error', 'Falha no disparo do n8n: '.$e->getMessage());
        }

        return back()->with('success', $ok);
    }
}
