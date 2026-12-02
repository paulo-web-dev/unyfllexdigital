<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Proposta;
use App\Models\Fornecedores\Usuario;
use Illuminate\Database\Eloquent\Builder;

/**
 * Métricas das propostas (tela Propostas e Dashboard).
 *   - Período (filtro de/até pela data de emissão + vendedor): funil, taxas, valores, ticket e desconto médios.
 *   - Campanha (desde o início, só com o filtro de vendedor): inscrições vendidas × meta, vagas restantes e
 *     comissão estimada. Comissão: só o admin recebe (e vê) esses números.
 * Consultas agregadas SEM ORDER BY (MySQL 8 / ONLY_FULL_GROUP_BY); a ordenação é feita no PHP.
 */
class PropostaMetricasService
{
    public function __construct(private PropostaService $propostas, private ConfigService $config) {}

    /**
     * @param  string|null  $de  Y-m-d (Brasília), inclusive
     * @param  string|null  $ate  Y-m-d (Brasília), inclusive
     */
    public function resumo(Usuario $u, ?string $de = null, ?string $ate = null, ?int $vendedorId = null): array
    {
        $this->propostas->expirarVencidas();
        $regras = $this->config->comercial();
        $admin = $u->isAdmin();
        if (! $u->vePorTodos()) {
            $vendedorId = null; // o escopo do vendedor já restringe
        }

        // ---------------------------------------------------------------- período
        $periodo = $this->base($u, $vendedorId)
            ->when($de, fn ($q) => $q->where('emitida_em', '>=', Tempo::inicioDoDiaUtc($de)))
            ->when($ate, fn ($q) => $q->where('emitida_em', '<', Tempo::fimDoDiaUtc($ate)));

        $t = (array) (clone $periodo)->toBase()->selectRaw(
            "COUNT(*) AS geradas,
             SUM(CASE WHEN enviada_em IS NOT NULL THEN 1 ELSE 0 END) AS enviadas,
             SUM(CASE WHEN primeira_visualizacao_em IS NOT NULL THEN 1 ELSE 0 END) AS visualizadas,
             SUM(CASE WHEN aceita_em IS NOT NULL THEN 1 ELSE 0 END) AS aceitas,
             SUM(CASE WHEN status = 'paga' THEN 1 ELSE 0 END) AS pagas,
             SUM(CASE WHEN status = 'recusada' THEN 1 ELSE 0 END) AS recusadas,
             SUM(CASE WHEN status = 'expirada' THEN 1 ELSE 0 END) AS expiradas,
             SUM(CASE WHEN status = 'cancelada' THEN 1 ELSE 0 END) AS canceladas,
             SUM(CASE WHEN status = 'aguardando_aprovacao' THEN 1 ELSE 0 END) AS aguardando,
             SUM(CASE WHEN status <> 'cancelada' THEN valor_final ELSE 0 END) AS valor_proposto,
             SUM(CASE WHEN status = 'paga' THEN valor_pago ELSE 0 END) AS valor_vendido"
        )->first();
        $n = fn ($k) => (int) ($t[$k] ?? 0);
        $taxa = fn ($a, $b) => $b > 0 ? round($a / $b * 100, 1) : null;

        $porVendedorPeriodo = (clone $periodo)->toBase()->selectRaw(
            "consultor_id,
             COUNT(*) AS geradas,
             SUM(CASE WHEN status = 'paga' THEN 1 ELSE 0 END) AS pagas,
             SUM(CASE WHEN status <> 'cancelada' THEN valor_final ELSE 0 END) AS proposto,
             SUM(CASE WHEN status = 'paga' THEN valor_pago ELSE 0 END) AS vendido,
             AVG(CASE WHEN status <> 'cancelada' THEN desconto_percentual END) AS desconto_medio"
        )->groupBy('consultor_id')->get()->keyBy('consultor_id');

        // ---------------------------------------------------------------- campanha (desde o início)
        $campanha = $this->base($u, $vendedorId)->toBase()->selectRaw(
            "consultor_id,
             SUM(CASE WHEN status = 'paga' THEN participantes ELSE 0 END) AS inscricoes,
             SUM(CASE WHEN status = 'paga' THEN valor_pago ELSE 0 END) AS vendido"
        )->groupBy('consultor_id')->get()->keyBy('consultor_id');
        // vagas restantes contam TODAS as inscrições pagas (não dependem do filtro nem do papel)
        $inscricoesTotal = (int) Proposta::where('status', 'paga')->sum('participantes');

        $ids = collect($porVendedorPeriodo->keys())->merge($campanha->keys())
            ->merge($u->vePorTodos() && ! $vendedorId ? Usuario::where('papel', Usuario::PAPEL_VENDEDOR)->where('ativo', true)->pluck('id') : [])
            ->merge($vendedorId ? [$vendedorId] : [])
            ->merge(! $u->vePorTodos() ? [$u->id] : [])
            ->unique()->values();
        $nomes = Usuario::whereIn('id', $ids)->pluck('nome', 'id');

        $vendedores = [];
        foreach ($ids as $id) {
            $p = $porVendedorPeriodo[$id] ?? null;
            $c = $campanha[$id] ?? null;
            $vendidoPeriodo = round((float) ($p->vendido ?? 0), 2);
            $pagas = (int) ($p->pagas ?? 0);
            $vendidoCampanha = round((float) ($c->vendido ?? 0), 2);
            $linha = [
                'id' => (int) $id,
                'nome' => $nomes[$id] ?? '#'.$id,
                'geradas' => (int) ($p->geradas ?? 0),
                'pagas' => $pagas,
                'proposto' => round((float) ($p->proposto ?? 0), 2),
                'vendido' => $vendidoPeriodo,
                'ticket_medio' => $pagas > 0 ? round($vendidoPeriodo / $pagas, 2) : null,
                'desconto_medio' => isset($p->desconto_medio) ? round((float) $p->desconto_medio, 1) : null,
                'inscricoes' => (int) ($c->inscricoes ?? 0),
                'vendido_campanha' => $vendidoCampanha,
                'meta' => (int) $regras['meta_por_vendedor'],
            ];
            if ($admin) {
                $linha['comissao'] = $this->comissao($vendidoCampanha, $regras);
            }
            $vendedores[] = $linha;
        }
        usort($vendedores, fn ($a, $b) => [$b['vendido_campanha'], $b['geradas'], $a['nome']] <=> [$a['vendido_campanha'], $a['geradas'], $b['nome']]);

        $inscricoesFiltro = array_sum(array_column($vendedores, 'inscricoes'));
        $res = [
            'filtro' => ['de' => $de, 'ate' => $ate, 'vendedor' => $vendedorId],
            'funil' => [
                'geradas' => $n('geradas'), 'enviadas' => $n('enviadas'), 'visualizadas' => $n('visualizadas'), 'aceitas' => $n('aceitas'),
                'pagas' => $n('pagas'), 'recusadas' => $n('recusadas'), 'expiradas' => $n('expiradas'), 'canceladas' => $n('canceladas'),
                'aguardando' => $n('aguardando'),
            ],
            'taxas' => [
                'visualizacao' => $taxa($n('visualizadas'), $n('enviadas')),
                'aceite' => $taxa($n('aceitas'), $n('enviadas')),
                'pagamento' => $taxa($n('pagas'), $n('enviadas')),
            ],
            'valor_proposto' => round((float) ($t['valor_proposto'] ?? 0), 2),
            'valor_vendido' => round((float) ($t['valor_vendido'] ?? 0), 2),
            'ticket_medio' => $n('pagas') > 0 ? round((float) $t['valor_vendido'] / $n('pagas'), 2) : null,
            'vendedores' => $vendedores,
            'meta' => [
                'total' => (int) $regras['meta_total'],
                'por_vendedor' => (int) $regras['meta_por_vendedor'],
                'vendidas' => $u->vePorTodos() && ! $vendedorId ? $inscricoesTotal : $inscricoesFiltro,
                'vagas' => (int) $regras['vagas'],
                'vagas_restantes' => max(0, (int) $regras['vagas'] - $inscricoesTotal),
            ],
            'aguardando_aprovacao' => $admin
                ? Proposta::with(['lead.empresa', 'consultor:id,nome'])->where('status', 'aguardando_aprovacao')->orderBy('emitida_em')->limit(20)->get()
                : collect(),
            'mostra_comissao' => $admin,
        ];
        if ($admin) {
            $res['comissao_total'] = round(array_sum(array_map(fn ($v) => $v['comissao']['total'], $vendedores)), 2);
            $res['regras_comissao'] = ['percentual' => (float) $regras['comissao_percentual'], 'bonus' => (float) $regras['bonus_valor'], 'acima_de' => (float) $regras['bonus_acima_de']];
        }

        return $res;
    }

    /** 5% do vendido + bônus (R$ 2.000) quando o vendido passa de R$ 50.000 (configuráveis). */
    public function comissao(float $vendido, ?array $regras = null): array
    {
        $regras ??= $this->config->comercial();
        $base = round($vendido * (float) $regras['comissao_percentual'] / 100, 2);
        $bonus = $vendido > (float) $regras['bonus_acima_de'] ? round((float) $regras['bonus_valor'], 2) : 0.0;

        return ['base' => $base, 'bonus' => $bonus, 'total' => round($base + $bonus, 2)];
    }

    /**
     * Propostas emitidas (com número). Gestor/admin: todas (ou as do vendedor filtrado, pelo consultor).
     * Vendedor: as que ele assina como consultor (meta, vendido e ticket são do consultor).
     */
    private function base(Usuario $u, ?int $vendedorId): Builder
    {
        $q = Proposta::query()->whereNotNull('numero');

        return $u->vePorTodos()
            ? $q->when($vendedorId, fn ($w) => $w->where('consultor_id', $vendedorId))
            : $q->where('consultor_id', $u->id);
    }
}
