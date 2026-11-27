<?php

namespace App\Http\Controllers\Fornecedores;

use App\Http\Controllers\Controller;
use App\Models\Fornecedores\LeadAtividade;
use App\Models\Fornecedores\Usuario;
use App\Services\Fornecedores\Instalacao;
use App\Services\Fornecedores\Tempo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Agenda: retornos e tarefas (atividades com agendado_para, não concluídas).
 * Atrasados (antes de agora) · Hoje (até o fim do dia em Brasília) · Próximos 7 dias.
 * Vendedor vê só a própria agenda; gestor/admin filtram por vendedor.
 */
class AgendaController extends Controller
{
    public function index(Request $request)
    {
        if (! Instalacao::fase2()) {
            return view('fornecedores.agenda', ['instalado' => false]);
        }
        $usuario = Usuario::atual();
        $base = fn (): Builder => LeadAtividade::query()
            ->whereNotNull('agendado_para')->whereNull('concluido_em')
            ->whereHas('lead', fn ($l) => $l->where('etapa', '<>', 'opt_out'))
            ->when(! $usuario->vePorTodos(), fn ($q) => $q->where('usuario_id', $usuario->id))
            ->when($usuario->vePorTodos() && $request->filled('vendedor'), fn ($q) => $q->where('usuario_id', (int) $request->input('vendedor')))
            ->with(['lead.empresa', 'usuario:id,nome'])
            ->orderBy('agendado_para');

        $agora = now();
        $fimHoje = Tempo::fimDoDiaUtc();

        return view('fornecedores.agenda', [
            'instalado' => true,
            'usuario' => $usuario,
            'atrasados' => $base()->where('agendado_para', '<', $agora)->limit(200)->get(),
            'hoje' => $base()->where('agendado_para', '>=', $agora)->where('agendado_para', '<', $fimHoje)->get(),
            'proximos' => $base()->where('agendado_para', '>=', $fimHoje)->where('agendado_para', '<', $fimHoje->copy()->addDays(7))->get(),
            'vendedores' => $usuario->vePorTodos() ? Usuario::where('ativo', true)->orderBy('nome')->get(['id', 'nome']) : collect(),
        ]);
    }
}
