<?php

namespace App\Http\Controllers\Fornecedores;

use App\Http\Controllers\Controller;
use App\Models\Fornecedores\Lead;
use App\Models\Fornecedores\Usuario;
use App\Services\Fornecedores\ConfigService;
use App\Services\Fornecedores\ConsultaService;
use App\Services\Fornecedores\Instalacao;
use Illuminate\Http\Request;

/** Kanban do funil. Até 50 cards por coluna (maior score primeiro); o resto fica na lista. */
class KanbanController extends Controller
{
    public const POR_COLUNA = 50;

    public function index(Request $request, ConsultaService $consulta, ConfigService $config)
    {
        if (! Instalacao::fase2()) {
            return view('fornecedores.leads.kanban', ['instalado' => false]);
        }
        $usuario = Usuario::atual();
        $colunas = [];
        $totais = [];
        foreach (array_keys(Lead::ETAPAS) as $etapa) {
            $q = $consulta->filtroLeads($request->merge(['etapa' => $etapa]), $usuario);
            $totais[$etapa] = $q->clone()->count();
            $colunas[$etapa] = $q->with(array_merge(['empresa', 'responsavel:id,nome'], Instalacao::lp() ? ['etiquetas'] : [], Instalacao::contatos() ? ['contatosOrdenados'] : []))
                ->orderByDesc('forn_leads.score')->orderByDesc('forn_leads.id')->limit(self::POR_COLUNA)->get();
        }
        $request->offsetUnset('etapa');

        return view('fornecedores.leads.kanban', [
            'instalado' => true,
            'usuario' => $usuario,
            'colunas' => $colunas,
            'totais' => $totais,
            'motivos' => (array) $config->get('motivos_perda'),
            'vendedores' => $usuario->vePorTodos() ? Usuario::where('ativo', true)->orderBy('nome')->get(['id', 'nome']) : collect(),
            'etiquetas' => LeadController::etiquetasEmUso(),
        ]);
    }
}
