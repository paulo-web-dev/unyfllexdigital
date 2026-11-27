<?php

namespace App\Http\Controllers\Fornecedores;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/** Telas do menu ainda não implementadas (abrem dentro do layout, com a fase prevista). */
class EmConstrucaoController extends Controller
{
    private const MODULOS = [
        'leads' => [
            'titulo' => 'Leads (CRM)', 'icone' => 'kanban-square', 'fase' => 2,
            'descricao' => 'Empresas coletadas viram leads com score, responsável e etapa no funil.',
            'itens' => ['Lista e kanban por etapa (novo → em rota → contatado → interessado → proposta → matriculado)', 'Ficha do lead com timeline de atividades', 'Score inicial e motivo do score', 'Opt-out que bloqueia qualquer contato'],
        ],
        'rotas' => [
            'titulo' => 'Rotas de ligação', 'icone' => 'phone-call', 'fase' => 2,
            'descricao' => 'Fila diária de ligações por vendedor, com registro de resultado e próxima ação.',
            'itens' => ['Rota do dia gerada a partir dos leads do vendedor', 'Registrar resultado (atendeu, caixa postal, retornar…)', 'Meta de ligações por dia', 'Próxima ação agendada automaticamente'],
        ],
        'agenda' => [
            'titulo' => 'Agenda', 'icone' => 'calendar-clock', 'fase' => 2,
            'descricao' => 'Retornos e tarefas agendadas a partir das atividades dos leads.',
            'itens' => ['Retornos do dia e atrasados', 'Tarefas por vendedor', 'Visão do gestor por equipe'],
        ],
        'integracoes' => [
            'titulo' => 'Integrações', 'icone' => 'plug-zap', 'fase' => 3,
            'descricao' => 'Status das integrações e teste de conexão, sem exibir segredos.',
            'itens' => ['n8n: webhook configurado e último callback recebido', 'Claude Platform: teste de conexão com chamada mínima', 'PNCP: disponibilidade da API de consulta'],
        ],
        'configuracoes' => [
            'titulo' => 'Configurações', 'icone' => 'sliders-horizontal', 'fase' => 2,
            'descricao' => 'Parâmetros do comercial ajustáveis pelo administrador.',
            'itens' => ['Etapas do funil', 'Pesos do score', 'Motivos de perda'],
        ],
    ];

    public function __invoke(Request $request)
    {
        $chave = $request->route()->defaults['modulo'] ?? 'leads';

        return view('fornecedores.em-construcao', ['modulo' => self::MODULOS[$chave] ?? self::MODULOS['leads']]);
    }
}
