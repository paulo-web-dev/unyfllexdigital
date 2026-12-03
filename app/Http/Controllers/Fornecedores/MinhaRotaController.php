<?php

namespace App\Http\Controllers\Fornecedores;

use App\Http\Controllers\Controller;
use App\Models\Fornecedores\LeadAtividade;
use App\Models\Fornecedores\Rota;
use App\Models\Fornecedores\RotaItem;
use App\Models\Fornecedores\Usuario;
use App\Services\Fornecedores\Instalacao;
use App\Services\Fornecedores\RotaService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/** "Minha rota de hoje": um lead por vez, registro com um clique. Funciona no celular. */
class MinhaRotaController extends Controller
{
    public function __construct(private RotaService $rotas) {}

    public function index()
    {
        if (! Instalacao::fase2()) {
            return view('fornecedores.minha-rota', ['instalado' => false]);
        }
        $usuario = Usuario::atual();
        $rota = $this->rotas->deHoje($usuario);
        $liberada = $rota && $rota->status !== Rota::RASCUNHO;
        $item = $liberada ? $this->rotas->itemAtual($rota) : null;

        return view('fornecedores.minha-rota', [
            'instalado' => true,
            'usuario' => $usuario,
            'rota' => $rota,
            'liberada' => $liberada,
            'item' => $item,
            'progresso' => $rota ? $this->rotas->progresso($rota) : null,
            'ultimo' => $item ? LeadAtividade::where('lead_id', $item->lead_id)->where('tipo', 'ligacao')->latest('id')->first() : null,
            'participacoes' => $item ? $this->resumoParticipacoes($item) : null,
            'proximos' => $liberada ? $rota->itensEmOrdem()->where('status', 'pendente')->with('lead.empresa')->skip(1)->take(5)->get() : collect(),
        ]);
    }

    public function resultado(Request $request, RotaItem $item)
    {
        $usuario = $this->meu($item);
        $dados = $request->validate([
            'resultado' => ['required', Rule::in(array_keys(LeadAtividade::RESULTADOS))],
            'observacao' => ['nullable', 'string', 'max:5000'],
            'retorno' => ['nullable', 'date'],
            'telefone' => ['nullable', 'string', 'max:30'], // número, ou "c:{id}" (contato) / "e:{tel}" (empresa)
        ], ['resultado.required' => 'Escolha o resultado da ligação.']);

        try {
            $at = $this->rotas->registrar($item, $usuario, $dados);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('forn.rotas.minha')->with('success', $item->lead->nome_exibido.': '.$at->resultadoLabel().'. Próximo!');
    }

    public function pular(RotaItem $item)
    {
        $this->meu($item);
        try {
            $this->rotas->pular($item);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('forn.rotas.minha');
    }

    public function retomarPulados()
    {
        $rota = $this->rotas->deHoje(Usuario::atual());
        $n = $rota ? $this->rotas->retomarPulados($rota) : 0;

        return redirect()->route('forn.rotas.minha')->with('success', "{$n} pulado(s) de volta ao fim da fila.");
    }

    /** Item precisa ser da rota do próprio usuário (inclusive gestor/admin). */
    private function meu(RotaItem $item): Usuario
    {
        $usuario = Usuario::atual();
        abort_unless((int) $item->rota->vendedor_id === (int) $usuario->id, 404);

        return $usuario;
    }

    private function resumoParticipacoes(RotaItem $item): array
    {
        $empresa = $item->lead->empresa; // lead da LP pode não ter empresa
        if (! $empresa) {
            return ['total' => 0, 'venceu' => 0, 'perdeu' => 0];
        }
        $p = $empresa->participacoes()->selectRaw('situacao, COUNT(*) as n')->groupBy('situacao')->pluck('n', 'situacao');

        return ['total' => (int) $p->sum(), 'venceu' => (int) ($p['vencedor'] ?? 0), 'perdeu' => (int) (($p['classificado'] ?? 0) + ($p['inabilitado'] ?? 0) + ($p['desclassificado'] ?? 0))];
    }
}
