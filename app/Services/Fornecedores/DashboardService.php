<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Busca;
use App\Models\Fornecedores\Contratacao;
use App\Models\Fornecedores\Empresa;
use App\Models\Fornecedores\Execucao;
use App\Models\Fornecedores\Lead;
use App\Models\Fornecedores\LeadAtividade;
use App\Models\Fornecedores\LpInscricao;
use App\Models\Fornecedores\Participacao;
use App\Models\Fornecedores\Usuario;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * KPIs do dashboard. Só lê o que já existe; tabelas ausentes viram zeros + aviso.
 * Vendedor vê só os números dele (CRM); admin/gestor veem tudo, inclusive a coleta.
 * "Hoje", "semana" e "mês" são calculados no fuso de Brasília.
 */
class DashboardService
{
    public function __construct(private EnriquecimentoService $enriquecimento) {}

    public function montar(Usuario $usuario): array
    {
        $dados = [
            'fase1' => Instalacao::fase1(),
            'fase2' => Instalacao::fase2(),
            'fase3b' => Instalacao::fase3b(),
            'retornoAtas' => null,
            'uso' => null,
            'rodadas' => collect(),
            'kpis' => [
                'buscas' => 0, 'buscas_abertas' => 0, 'buscas_travadas' => 0,
                'contratacoes' => 0, 'contratacoes_30d' => 0,
                'empresas' => 0, 'empresas_30d' => 0,
                'participacoes' => 0, 'vencedoras' => 0,
                'execucoes_erro_7d' => 0,
            ],
            'buscasRecentes' => collect(),
            'execucoesErro' => collect(),
            'grafico' => ['labels' => [], 'valores' => []],
            'metaLigacoes' => $usuario->meta_ligacoes_dia,
            'crm' => null,
        ];

        if ($dados['fase1'] && $usuario->vePorTodos()) {
            try {
                $this->coleta($dados);
            } catch (Throwable $e) {
                Log::warning('[fornecedores] dashboard (coleta): '.$e->getMessage());
            }
        }
        if ($dados['fase3b'] && $usuario->vePorTodos()) {
            try {
                $atas = app(AtaService::class);
                $dados['retornoAtas'] = $atas->retornoMes();
                $dados['uso'] = $atas->limiteDiario() + ['automatico' => $atas->automaticoAtivo(), 'automatico_ligado' => (bool) app(ConfigService::class)->get('atas_automatico')];
                $dados['rodadas'] = app(RecorrenteService::class)->rodadas(7);
            } catch (Throwable $e) {
                Log::warning('[fornecedores] dashboard (atas): '.$e->getMessage());
            }
        }
        if ($dados['fase2']) {
            try {
                $dados['crm'] = $this->crm($usuario);
            } catch (Throwable $e) {
                Log::warning('[fornecedores] dashboard (crm): '.$e->getMessage());
            }
        }
        $dados['lp'] = null;
        if ($usuario->vePorTodos() && Instalacao::lp()) {
            try {
                $dados['lp'] = $this->lp();
            } catch (Throwable $e) {
                Log::warning('[fornecedores] dashboard (lp): '.$e->getMessage());
            }
        }

        return $dados;
    }

    private function coleta(array &$dados): void
    {
        $limite30 = now()->subDays(30);
        $k = &$dados['kpis'];
        $k['buscas'] = Busca::count();
        $k['buscas_abertas'] = Busca::whereIn('status', [Busca::PENDENTE, Busca::EM_ANDAMENTO])->count();
        $k['buscas_travadas'] = Busca::travadas()->count();
        $k['contratacoes'] = Contratacao::count();
        $k['contratacoes_30d'] = Contratacao::where('created_at', '>=', $limite30)->count();
        $k['empresas'] = Empresa::count();
        $k['empresas_30d'] = Empresa::where('created_at', '>=', $limite30)->count();
        $k['participacoes'] = Participacao::count();
        $k['vencedoras'] = Participacao::where('situacao', 'vencedor')->distinct()->count('empresa_id');
        $k['execucoes_erro_7d'] = Execucao::where('status', Execucao::ERRO)->where('iniciada_em', '>=', now()->subDays(7))->count();
        unset($k);

        $dados['buscasRecentes'] = Busca::latest('id')->limit(5)->get();
        $dados['execucoesErro'] = Execucao::where('status', Execucao::ERRO)->latest('id')->limit(5)->get();
        $dados['grafico'] = $this->empresasNovasPorDia(30);
    }

    /** Números do CRM no escopo do usuário. */
    private function crm(Usuario $usuario): array
    {
        $todos = $usuario->vePorTodos();
        $leads = fn () => ConsultaService::escopoVendedor(Lead::query(), $usuario);
        $ligacoes = fn () => LeadAtividade::where('tipo', 'ligacao')->when(! $todos, fn ($q) => $q->where('usuario_id', $usuario->id));
        $atendidos = "'".implode("','", AtividadeService::ATENDIDOS)."'";

        $hojeIni = Tempo::inicioDoDiaUtc();
        $hojeFim = Tempo::fimDoDiaUtc();
        $semana = Tempo::agora()->subDays(6)->startOfDay()->utc();
        $mesIni = Tempo::agora()->startOfMonth()->utc();

        $funil = $leads()->selectRaw('etapa, COUNT(*) as n')->groupBy('etapa')->pluck('n', 'etapa');
        $l7 = $ligacoes()->where('created_at', '>=', $semana)->selectRaw("COUNT(*) as n, SUM(CASE WHEN resultado IN ({$atendidos}) THEN 1 ELSE 0 END) as a")->first();

        // Ligações de hoje por vendedor × meta
        $porVendedor = $ligacoes()->whereBetween('created_at', [$hojeIni, $hojeFim])
            ->selectRaw('usuario_id, COUNT(*) as n')->groupBy('usuario_id')->pluck('n', 'usuario_id');
        $vendedores = $todos
            ? Usuario::where('papel', Usuario::PAPEL_VENDEDOR)->where('ativo', true)->orderBy('nome')->get()
            : collect([$usuario]);
        $padrao = (int) app(ConfigService::class)->get('meta_ligacoes_padrao');
        $ligacoesHoje = $vendedores->map(fn (Usuario $v) => [
            'nome' => $v->nome, 'feitas' => (int) ($porVendedor[$v->id] ?? 0), 'meta' => (int) ($v->meta_ligacoes_dia ?: $padrao),
        ])->values();

        return [
            'funil' => collect(array_keys(Lead::ETAPAS))->mapWithKeys(fn ($e) => [$e => (int) ($funil[$e] ?? 0)])->all(),
            'total' => (int) $funil->except('opt_out')->sum(),
            'ligacoes_hoje' => $ligacoesHoje,
            'ligacoes_hoje_total' => (int) $ligacoesHoje->sum('feitas'),
            'meta_hoje_total' => (int) $ligacoesHoje->sum('meta'),
            'ligacoes_7d' => (int) ($l7->n ?? 0),
            'taxa_atendimento_7d' => ($l7->n ?? 0) > 0 ? (int) round(100 * $l7->a / $l7->n) : null,
            'leads_novos_semana' => $leads()->where('created_at', '>=', $semana)->count(),
            'retornos_atrasados' => LeadAtividade::whereNotNull('agendado_para')->whereNull('concluido_em')->where('agendado_para', '<', now())
                ->when(! $todos, fn ($q) => $q->where('usuario_id', $usuario->id))
                ->whereHas('lead', fn ($l) => $l->where('etapa', '<>', 'opt_out'))->count(),
            'retornos_hoje' => LeadAtividade::whereNotNull('agendado_para')->whereNull('concluido_em')->where('agendado_para', '>=', now())->where('agendado_para', '<', $hojeFim)
                ->when(! $todos, fn ($q) => $q->where('usuario_id', $usuario->id))->count(),
            'matriculados_mes' => $leads()->where('etapa', 'matriculado')->where('etapa_alterada_em', '>=', $mesIni)->count(),
            'enriquecimento_pendente' => $todos ? $this->enriquecimento->contarPendentes() : null,
            'sem_responsavel' => $todos ? Lead::abertos()->whereNull('responsavel_id')->count() : null,
        ];
    }

    /**
     * LP "Seja Fornecedor" (admin/gestor): alerta quando o responsável configurado não existe ou está
     * inativo (checado na hora) e quando há pré-inscrições com erro no CRM nos últimos 7 dias.
     */
    private function lp(): array
    {
        $inicioHoje = Tempo::inicioDoDiaUtc();

        return [
            'responsavel_problema' => LpInscricaoService::situacaoResponsavel(),
            'erros_7d' => LpInscricao::where('status', LpInscricao::ERRO)->where('created_at', '>=', now()->subDays(7))->count(),
            'hoje' => LpInscricao::where('created_at', '>=', $inicioHoje)->count(),
            'sem_responsavel' => Lead::where('origem', 'lp')->abertos()->whereNull('responsavel_id')->count(),
        ];
    }

    /** Empresas novas por dia (últimos N dias, datas de Brasília), para o gráfico. */
    private function empresasNovasPorDia(int $dias): array
    {
        $inicio = Tempo::agora()->subDays($dias - 1)->startOfDay();
        $porDia = [];
        foreach (Empresa::where('created_at', '>=', $inicio->copy()->utc())->pluck('created_at') as $c) {
            $dia = Tempo::local($c)->toDateString();
            $porDia[$dia] = ($porDia[$dia] ?? 0) + 1;
        }

        $labels = [];
        $valores = [];
        for ($i = 0; $i < $dias; $i++) {
            $d = $inicio->copy()->addDays($i);
            $labels[] = $d->format('d/m');
            $valores[] = (int) ($porDia[$d->toDateString()] ?? 0);
        }

        return ['labels' => $labels, 'valores' => $valores];
    }
}
