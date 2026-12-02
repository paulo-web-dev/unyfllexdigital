<?php

namespace App\Http\Controllers\DadosGerenciais;

use App\Http\Controllers\Controller;
use App\Models\DadosGerenciais\CnpjProprio;
use App\Models\DadosGerenciais\RegraClassificacao;
use App\Services\DadosGerenciais\ClassificacaoService;
use App\Services\DadosGerenciais\ConfiguracaoService;
use App\Services\DadosGerenciais\Instalacao;
use App\Services\DadosGerenciais\Tempo;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Throwable;

/** Configurações (só admin): CNPJs próprios, regras de classificação e reaplicação das regras. */
class ConfiguracaoController extends Controller
{
    public function __construct(private ConfiguracaoService $service) {}

    public function index(Request $request)
    {
        if (! Instalacao::fase0()) {
            return view('dados.configuracoes', ['instalado' => false]);
        }

        $tipo = $request->query('tipo');
        $regras = RegraClassificacao::query()
            ->when(array_key_exists((string) $tipo, RegraClassificacao::TIPOS), fn ($q) => $q->where('tipo', $tipo))
            ->orderByRaw("FIELD(tipo, 'amparo', 'inclui', 'exclui')")->orderBy('categoria')->orderByDesc('peso')->orderBy('termo')
            ->get();

        return view('dados.configuracoes', [
            'instalado' => true,
            'fase1' => Instalacao::fase1(),
            'cnpjs' => CnpjProprio::orderByDesc('ativo')->orderBy('nome')->get(),
            'regras' => $regras,
            'tipo' => $tipo,
            'editar' => $request->integer('editar') ? $regras->firstWhere('id', $request->integer('editar')) : null,
            'anoAtual' => Tempo::anoAtual(),
        ]);
    }

    public function storeCnpj(Request $request)
    {
        $d = $request->validate([
            'cnpj' => ['required', 'string', 'max:20'],
            'nome' => ['required', 'string', 'max:190'],
        ], ['cnpj.required' => 'Informe o CNPJ.', 'nome.required' => 'Informe o nome da empresa.']);

        try {
            $cnpj = $this->service->criarCnpj($d['cnpj'], $d['nome']);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', "CNPJ de {$cnpj->nome} cadastrado. Use \"Reaplicar regras\" para refletir nos totais já calculados.");
    }

    public function alternarCnpj(CnpjProprio $cnpj)
    {
        $this->service->alternarCnpj($cnpj);

        return back()->with('success', "CNPJ de {$cnpj->nome} ".($cnpj->ativo ? 'ativado' : 'desativado').'. Use "Reaplicar regras" para refletir nos totais.');
    }

    public function destroyCnpj(CnpjProprio $cnpj)
    {
        $nome = $cnpj->nome;
        $cnpj->delete();

        return back()->with('success', "CNPJ de {$nome} removido.");
    }

    public function storeRegra(Request $request)
    {
        try {
            $regra = $this->service->salvarRegra($this->validarRegra($request));
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('dg.configuracoes', ['tipo' => $regra->tipo])->with('success', "Regra \"{$regra->termo}\" criada.");
    }

    public function updateRegra(Request $request, RegraClassificacao $regra)
    {
        try {
            $this->service->salvarRegra($this->validarRegra($request), $regra);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('dg.configuracoes', ['tipo' => $regra->tipo])->with('success', "Regra \"{$regra->termo}\" atualizada.");
    }

    public function alternarRegra(RegraClassificacao $regra)
    {
        $this->service->alternarRegra($regra);

        return back()->with('success', "Regra \"{$regra->termo}\" ".($regra->ativo ? 'ativada' : 'desativada').'.');
    }

    public function destroyRegra(RegraClassificacao $regra)
    {
        $termo = $regra->termo;
        $regra->delete();

        return back()->with('success', "Regra \"{$termo}\" removida.");
    }

    /** Reaplica regras + CNPJs próprios em todas as contratações de um ano (nunca mexe nas manuais). */
    public function reaplicar(Request $request, ClassificacaoService $classificacao)
    {
        if (! Instalacao::fase1()) {
            return back()->with('error', 'Rode database/dados-gerenciais/002_fase1.sql antes de reaplicar as regras.');
        }

        $ano = (int) $request->validate([
            'ano' => ['required', 'integer', 'min:'.config('dados_gerenciais.ano_minimo'), 'max:'.(Tempo::anoAtual() + 1)],
        ], ['ano.required' => 'Informe o ano.'])['ano'];

        @set_time_limit(600);

        try {
            $r = $classificacao->reaplicarAno($ano);
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Falha ao reaplicar as regras: '.mb_substr($e->getMessage(), 0, 300));
        }

        return back()->with('success', "Regras reaplicadas em {$ano}: {$r['contratacoes']} contratações e {$r['contratos']} contratos avulsos reavaliados, {$r['municipios']} resumos recalculados (classificações manuais mantidas).");
    }

    private function validarRegra(Request $request): array
    {
        return $request->validate([
            'tipo' => ['required', Rule::in(array_keys(RegraClassificacao::TIPOS))],
            'termo' => ['required', 'string', 'max:190'],
            'campo' => ['required', Rule::in(array_keys(RegraClassificacao::CAMPOS))],
            'categoria' => ['required', Rule::in(array_keys(config('dados_gerenciais.categorias')))],
            'peso' => ['required', 'integer', 'min:1', 'max:100'],
            'observacao' => ['nullable', 'string', 'max:255'],
        ], [
            'tipo.required' => 'Escolha o tipo.',
            'termo.required' => 'Informe o termo.',
            'peso.required' => 'Informe o peso.',
            'peso.integer' => 'O peso deve ser um número inteiro.',
            'peso.min' => 'O peso mínimo é 1.',
            'peso.max' => 'O peso máximo é 100.',
        ]);
    }
}
