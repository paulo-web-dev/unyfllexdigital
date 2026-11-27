<?php

namespace App\Http\Controllers\Fornecedores;

use App\Http\Controllers\Controller;
use App\Models\Fornecedores\Busca;
use App\Models\Fornecedores\Contratacao;
use App\Models\Fornecedores\Usuario;
use App\Services\Fornecedores\BuscaService;
use App\Services\Fornecedores\ConsultaService;
use App\Services\Fornecedores\Instalacao;
use App\Services\Fornecedores\Tempo;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class BuscaController extends Controller
{
    public function __construct(private BuscaService $service, private ConsultaService $consulta) {}

    public function index(Request $request)
    {
        if (! Instalacao::fase1()) {
            return view('fornecedores.buscas.index', ['instalado' => false, 'buscas' => null]);
        }

        return view('fornecedores.buscas.index', [
            'instalado' => true,
            'buscas' => $this->consulta->buscas($request),
            'travadas' => Busca::travadas()->count(),
        ]);
    }

    public function create()
    {
        return view('fornecedores.buscas.create', [
            'instalado' => Instalacao::fase1(),
            'n8nConfigurado' => config('fornecedores.n8n.webhook_busca_pncp') && config('fornecedores.n8n.secret'),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless(Instalacao::fase1(), 503, 'Rode database/fornecedores/002_fase1.sql e 003_fase1_ajustes.sql.');

        $maxDias = (int) config('fornecedores.pncp.periodo_max_dias', 90);
        $dados = $request->validate([
            'uf' => ['required', Rule::in(array_keys(ConsultaService::UFS))],
            'municipio_nome' => ['required', 'string', 'max:120'],
            'codigo_ibge' => ['required', 'digits:7'],
            'data_inicial' => ['required', 'date'],
            'data_final' => ['required', 'date', 'after_or_equal:data_inicial', 'before_or_equal:'.Tempo::hoje()],
            'modalidade' => ['nullable', 'integer', Rule::in(array_keys(config('fornecedores.pncp.modalidades')))],
        ], [
            'uf.required' => 'Escolha a UF.',
            'uf.in' => 'UF inválida.',
            'municipio_nome.required' => 'Informe o município.',
            'codigo_ibge.required' => 'Informe o código IBGE do município.',
            'codigo_ibge.digits' => 'O código IBGE tem 7 dígitos (ex.: 4106902 para Curitiba).',
            'data_inicial.required' => 'Informe a data inicial.',
            'data_final.required' => 'Informe a data final.',
            'data_final.after_or_equal' => 'A data final precisa ser igual ou posterior à inicial.',
            'data_final.before_or_equal' => 'A data final não pode estar no futuro.',
            'modalidade.in' => 'Modalidade inválida.',
        ]);

        if (substr($dados['codigo_ibge'], 0, 2) !== ConsultaService::UFS[$dados['uf']]) {
            return back()->withInput()->withErrors(['codigo_ibge' => 'O código IBGE não pertence à UF escolhida.']);
        }
        $dias = Carbon::parse($dados['data_inicial'])->diffInDays(Carbon::parse($dados['data_final'])) + 1;
        if ($dias > $maxDias) {
            return back()->withInput()->withErrors(['data_final' => "O período máximo por busca é de {$maxDias} dias (informado: {$dias})."]);
        }

        $busca = $this->service->criar($dados, Usuario::atual());

        return $busca->status === Busca::ERRO
            ? redirect()->route('forn.buscas.show', $busca)->with('error', 'A busca foi criada, mas o disparo para o n8n falhou: '.$busca->erro_mensagem)
            : redirect()->route('forn.buscas.show', $busca)->with('success', 'Busca criada e enviada para o n8n. O progresso aparece aqui conforme as páginas chegam.');
    }

    public function show(Busca $busca)
    {
        $busca->load('usuario:id,nome');

        return view('fornecedores.buscas.show', [
            'busca' => $busca,
            'execucoes' => $busca->execucoes()->latest('id')->limit(10)->get(),
            'contratacoesRecentes' => Contratacao::daBusca($busca->id)->withCount('participacoes')->orderByDesc('data_publicacao')->limit(8)->get(),
            'n8nConfigurado' => config('fornecedores.n8n.webhook_busca_pncp') && config('fornecedores.n8n.secret'),
        ]);
    }

    public function retomar(Busca $busca)
    {
        return $this->acao(fn () => $this->service->retomar($busca), $busca, 'Busca retomada a partir da última página processada.');
    }

    public function reprocessar(Busca $busca)
    {
        return $this->acao(fn () => $this->service->reprocessar($busca), $busca, 'Busca reenviada para reprocessamento completo. Nada será duplicado.');
    }

    private function acao(callable $fn, Busca $busca, string $ok)
    {
        try {
            $busca = $fn();
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return $busca->status === Busca::ERRO
            ? back()->with('error', 'O disparo para o n8n falhou: '.$busca->erro_mensagem)
            : back()->with('success', $ok);
    }
}
