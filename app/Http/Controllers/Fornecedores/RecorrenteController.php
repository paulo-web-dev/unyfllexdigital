<?php

namespace App\Http\Controllers\Fornecedores;

use App\Http\Controllers\Controller;
use App\Models\Fornecedores\Alvo;
use App\Services\Fornecedores\ConsultaService;
use App\Services\Fornecedores\Instalacao;
use App\Services\Fornecedores\RecorrenteService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Buscas recorrentes (Fase 3B) — alvos e volume de cada rodada diária. Admin e gestor. */
class RecorrenteController extends Controller
{
    public function __construct(private RecorrenteService $service) {}

    public function index()
    {
        if (! Instalacao::fase3b()) {
            return view('fornecedores.buscas.recorrentes', ['instalado' => false]);
        }

        return view('fornecedores.buscas.recorrentes', [
            'instalado' => true,
            'alvos' => Alvo::orderBy('id')->get(),
            'rodadas' => $this->service->rodadas(40),
            'periodos' => Alvo::all()->mapWithKeys(fn ($a) => [$a->id => $this->service->periodo($a)]),
            'n8nConfigurado' => config('fornecedores.n8n.webhook_busca_pncp') && config('fornecedores.n8n.secret'),
        ]);
    }

    public function create()
    {
        abort_unless(Instalacao::fase3b(), 404);

        return view('fornecedores.buscas.alvo-form', ['alvo' => new Alvo(['modalidades' => [6, 4], 'dias' => 2, 'ativo' => false])]);
    }

    public function store(Request $request)
    {
        abort_unless(Instalacao::fase3b(), 503, 'Rode database/fornecedores/006_fase3b.sql.');
        Alvo::create($this->validar($request));

        return redirect()->route('forn.recorrentes.index')->with('success', 'Alvo criado. Ele entra nas rodadas diárias quando estiver ativo.');
    }

    public function edit(Alvo $alvo)
    {
        abort_unless(Instalacao::fase3b(), 404);

        return view('fornecedores.buscas.alvo-form', ['alvo' => $alvo]);
    }

    public function update(Request $request, Alvo $alvo)
    {
        abort_unless(Instalacao::fase3b(), 503, 'Rode database/fornecedores/006_fase3b.sql.');
        $alvo->update($this->validar($request, $alvo));

        return redirect()->route('forn.recorrentes.index')->with('success', 'Alvo atualizado.');
    }

    /** POST /buscas/recorrentes/{alvo}/ativo — liga/desliga. */
    public function alternar(Alvo $alvo)
    {
        abort_unless(Instalacao::fase3b(), 503, 'Rode database/fornecedores/006_fase3b.sql.');
        $alvo->forceFill(['ativo' => ! $alvo->ativo])->save();

        return back()->with('success', $alvo->ativo ? "\"{$alvo->nome}\" ativado: entra na próxima rodada diária." : "\"{$alvo->nome}\" desativado.");
    }

    /** POST /buscas/recorrentes/rodar — roda agora (mesma regra do n8n: não duplica o período). */
    public function rodar()
    {
        abort_unless(Instalacao::fase3b(), 503, 'Rode database/fornecedores/006_fase3b.sql.');
        $r = $this->service->rodar();
        $msg = count($r['criadas']).' busca(s) criada(s)'.($r['existentes'] ? ", {$r['existentes']} já existia(m) para o período" : '').'.';
        if (! $r['alvos']) {
            return back()->with('warning', 'Nenhum alvo ativo.');
        }

        return back()->with($r['erros'] ? 'warning' : 'success', $msg.($r['erros'] ? ' Erros: '.implode('; ', $r['erros']) : ''));
    }

    private function validar(Request $request, ?Alvo $alvo = null): array
    {
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:120', Rule::unique('forn_alvos', 'nome')->ignore($alvo?->id)],
            'uf' => ['required', Rule::in(array_keys(ConsultaService::UFS))],
            'codigo_ibge' => ['nullable', 'digits:7'],
            'municipio_nome' => ['nullable', 'required_with:codigo_ibge', 'string', 'max:120'],
            'modalidades' => ['required', 'array', 'min:1'],
            'modalidades.*' => ['integer', Rule::in(array_keys((array) config('fornecedores.pncp.modalidades')))],
            'dias' => ['required', 'integer', 'min:1', 'max:7'],
        ], [
            'modalidades.required' => 'Escolha ao menos uma modalidade.',
            'codigo_ibge.digits' => 'O código IBGE tem 7 dígitos (ou deixe vazio para a UF inteira).',
            'municipio_nome.required_with' => 'Informe o nome do município do código IBGE.',
        ]);
        if (! empty($dados['codigo_ibge']) && substr($dados['codigo_ibge'], 0, 2) !== ConsultaService::UFS[$dados['uf']]) {
            throw \Illuminate\Validation\ValidationException::withMessages(['codigo_ibge' => 'O código IBGE não pertence à UF escolhida.']);
        }

        return [
            'nome' => $dados['nome'], 'uf' => $dados['uf'],
            'codigo_ibge' => $dados['codigo_ibge'] ?: null, 'municipio_nome' => ! empty($dados['codigo_ibge']) ? $dados['municipio_nome'] : null,
            'modalidades' => array_values(array_unique(array_map('intval', $dados['modalidades']))),
            'dias' => (int) $dados['dias'],
            'ativo' => $request->boolean('ativo'),
        ];
    }
}
