<?php

namespace App\Http\Controllers\Fornecedores;

use App\Http\Controllers\Controller;
use App\Models\Fornecedores\Lead;
use App\Models\Fornecedores\LeadAtividade;
use App\Models\Fornecedores\Rota;
use App\Models\Fornecedores\RotaItem;
use App\Models\Fornecedores\Usuario;
use App\Services\Fornecedores\Instalacao;
use App\Services\Fornecedores\RotaService;
use App\Services\Fornecedores\Tempo;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** Gestão das rotas do dia (admin/gestor): gerar, editar antes de liberar, acompanhar. */
class RotaController extends Controller
{
    public function __construct(private RotaService $rotas) {}

    public function index(Request $request)
    {
        if (! Instalacao::fase2()) {
            return view('fornecedores.rotas.index', ['instalado' => false]);
        }
        $data = $this->data($request);
        $vendedores = Usuario::where('papel', Usuario::PAPEL_VENDEDOR)->where('ativo', true)->orderBy('nome')->get();
        $rotas = Rota::whereDate('data', $data)->get()->keyBy('vendedor_id');

        $ligacoes = LeadAtividade::where('tipo', 'ligacao')
            ->where('created_at', '>=', Tempo::inicioDoDiaUtc($data))->where('created_at', '<', Tempo::fimDoDiaUtc($data))
            ->selectRaw('usuario_id, COUNT(*) as n, SUM(CASE WHEN resultado IN (\'atendeu\',\'retornar\',\'interessado\',\'sem_interesse\') THEN 1 ELSE 0 END) as atendidas')
            ->groupBy('usuario_id')->get()->keyBy('usuario_id');

        $linhas = $vendedores->map(fn (Usuario $v) => [
            'vendedor' => $v,
            'rota' => $rotas[$v->id] ?? null,
            'progresso' => isset($rotas[$v->id]) ? $this->rotas->progresso($rotas[$v->id]) : null,
            'ligacoes' => (int) ($ligacoes[$v->id]->n ?? 0),
            'atendidas' => (int) ($ligacoes[$v->id]->atendidas ?? 0),
            'carteira' => $this->rotas->elegiveis($v->id)->count(),
        ]);

        return view('fornecedores.rotas.index', ['instalado' => true, 'data' => $data, 'linhas' => $linhas, 'ehHoje' => $data === Tempo::hoje()]);
    }

    public function gerar(Request $request)
    {
        $data = $this->data($request);
        try {
            $r = $this->rotas->gerar(Usuario::atual(), $data, $request->filled('vendedor_id') ? [(int) $request->input('vendedor_id')] : null);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
        $resumo = collect($r)->map(fn ($x, $nome) => "{$nome}: {$x['itens']} ({$x['status']})")->implode(' · ');

        return redirect()->route('forn.rotas.index', ['data' => $data])->with('success', 'Rotas geradas — '.$resumo.'. Revise e libere.');
    }

    public function show(Rota $rota)
    {
        $rota->load(array_merge(['vendedor', 'itensEmOrdem.lead.empresa', 'itensEmOrdem.atividade'], Instalacao::lp() ? ['itensEmOrdem.lead.etiquetas'] : []));
        $naRota = $rota->itensEmOrdem->pluck('lead_id')->all();

        return view('fornecedores.rotas.show', [
            'rota' => $rota,
            'progresso' => $this->rotas->progresso($rota),
            'candidatos' => $rota->status === Rota::CONCLUIDA ? collect() : $this->rotas->elegiveis($rota->vendedor_id)
                ->whereNotIn('forn_leads.id', $naRota ?: [0])->with('empresa')->orderByDesc('forn_leads.score')->limit(200)->get(),
        ]);
    }

    public function adicionar(Request $request, Rota $rota)
    {
        $lead = Lead::findOrFail((int) $request->input('lead_id'));
        try {
            $this->rotas->adicionar($rota, $lead);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Lead adicionado à rota.');
    }

    public function remover(Rota $rota, RotaItem $item)
    {
        abort_unless($item->rota_id === $rota->id, 404);
        try {
            $this->rotas->remover($item);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Item removido da rota.');
    }

    public function ordem(Request $request, Rota $rota)
    {
        $dados = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']]);
        try {
            $this->rotas->reordenar($rota, $dados['ids']);
        } catch (InvalidArgumentException $e) {
            return response()->json(['ok' => false, 'erro' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true]);
    }

    public function liberar(Rota $rota)
    {
        $this->rotas->liberar($rota);

        return back()->with('success', 'Rota de '.$rota->vendedor->nome.' liberada.');
    }

    public function liberarTodas(Request $request)
    {
        $data = $this->data($request);
        $n = 0;
        foreach (Rota::whereDate('data', $data)->where('status', Rota::RASCUNHO)->get() as $rota) {
            $this->rotas->liberar($rota);
            $n++;
        }

        return back()->with('success', "{$n} rota(s) liberada(s).");
    }

    private function data(Request $request): string
    {
        $d = (string) $request->input('data', '');

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : Tempo::hoje();
    }
}
