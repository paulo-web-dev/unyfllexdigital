{{-- Métricas de propostas (tela Propostas e Dashboard). $m = PropostaMetricasService::resumo(). Comissão só quando $m['mostra_comissao'] (admin). --}}
@php
    $pct = fn ($v) => $v === null ? '—' : number_format($v, 1, ',', '.').'%';
    $meta = $m['meta'];
    $alvo = $m['filtro']['vendedor'] ? $meta['por_vendedor'] : $meta['total'];
    $progresso = $alvo > 0 ? min(100, round($meta['vendidas'] / $alvo * 100)) : 0;
    $compacto = $compacto ?? false;
@endphp
<div class="row g-3 mb-3">
    <div class="col-6 col-xl-3">
        <div class="fx-card fx-kpi fx-kpi--dark">
            <div class="fx-kpi__icon"><i data-lucide="ticket"></i></div>
            <div class="fx-kpi__label">Inscrições vendidas</div>
            <div class="fx-kpi__value" data-metrica="inscricoes">{{ \App\Services\Fornecedores\Formatador::numero($meta['vendidas']) }}<span style="font-size:18px;color:var(--forn-on-dark-muted)"> / {{ \App\Services\Fornecedores\Formatador::numero($alvo) }}</span></div>
            <div class="fx-kpi__hint">meta {{ $m['filtro']['vendedor'] ? 'do vendedor' : 'da turma' }} · <span data-metrica="vagas">{{ \App\Services\Fornecedores\Formatador::numero($meta['vagas_restantes']) }}</span> de {{ \App\Services\Fornecedores\Formatador::numero($meta['vagas']) }} vagas restantes</div>
            <div class="fx-progress mt-2"><span style="width:{{ $progresso }}%"></span></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="fx-card fx-kpi">
            <div class="fx-kpi__icon"><i data-lucide="file-text"></i></div>
            <div class="fx-kpi__label">Propostas geradas</div>
            <div class="fx-kpi__value">{{ \App\Services\Fornecedores\Formatador::numero($m['funil']['geradas']) }}</div>
            <div class="fx-kpi__hint">{{ \App\Services\Fornecedores\Formatador::numero($m['funil']['enviadas']) }} enviadas · {{ \App\Services\Fornecedores\Formatador::numero($m['funil']['visualizadas']) }} visualizadas</div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="fx-card fx-kpi">
            <div class="fx-kpi__icon"><i data-lucide="badge-dollar-sign"></i></div>
            <div class="fx-kpi__label">Valor vendido</div>
            <div class="fx-kpi__value" style="font-size:26px" data-metrica="vendido">{{ \App\Services\Fornecedores\Formatador::moeda($m['valor_vendido']) }}</div>
            <div class="fx-kpi__hint">de {{ \App\Services\Fornecedores\Formatador::moeda($m['valor_proposto']) }} proposto · ticket médio {{ $m['ticket_medio'] !== null ? \App\Services\Fornecedores\Formatador::moeda($m['ticket_medio']) : '—' }}</div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="fx-card fx-kpi">
            <div class="fx-kpi__icon"><i data-lucide="percent"></i></div>
            <div class="fx-kpi__label">Taxas sobre as enviadas</div>
            <div class="fx-kpi__value" style="font-size:22px">{{ $pct($m['taxas']['pagamento']) }} <small class="fx-muted" style="font-size:13px">pagas</small></div>
            <div class="fx-kpi__hint">{{ $pct($m['taxas']['visualizacao']) }} visualizadas · {{ $pct($m['taxas']['aceite']) }} aceitas</div>
        </div>
    </div>
</div>

@unless ($compacto)
<div class="fx-card mb-3">
    <div class="fx-card__head"><h2><i data-lucide="filter" style="width:17px;height:17px"></i> Funil de propostas</h2>
        <small>{{ $m['filtro']['de'] || $m['filtro']['ate'] ? 'emitidas '.($m['filtro']['de'] ? 'de '.\Carbon\Carbon::parse($m['filtro']['de'])->format('d/m/Y').' ' : '').($m['filtro']['ate'] ? 'até '.\Carbon\Carbon::parse($m['filtro']['ate'])->format('d/m/Y') : '') : 'todas as emitidas' }}</small></div>
    <div class="fx-card__body">
        <div class="d-flex flex-wrap gap-2">
            @foreach (['geradas' => 'geradas', 'enviadas' => 'enviadas', 'visualizadas' => 'visualizadas', 'aceitas' => 'aceitas', 'pagas' => 'pagas', 'recusadas' => 'recusadas', 'expiradas' => 'expiradas', 'aguardando' => 'aguardando aprovação'] as $k => $rot)
                <span class="fx-chip" data-funil="{{ $k }}"><strong>{{ \App\Services\Fornecedores\Formatador::numero($m['funil'][$k]) }}</strong>&nbsp;{{ $rot }}</span>
            @endforeach
        </div>
    </div>
</div>
@endunless

<div class="fx-card fx-card--flush mb-3">
    <div class="fx-card__head"><h2><i data-lucide="users" style="width:17px;height:17px"></i> Por vendedor</h2>
        <small>geradas, vendido, ticket e desconto no período · inscrições{{ $m['mostra_comissao'] ? ' e comissão' : '' }} na campanha inteira</small></div>
    <div class="table-responsive">
        <table class="table fx-table align-middle mb-0">
            <thead><tr>
                <th>Vendedor</th><th class="text-end">Geradas</th><th class="text-end">Pagas</th><th class="text-end">Vendido</th>
                <th class="text-end">Ticket médio</th><th class="text-end">Desconto médio</th><th class="text-end">Inscrições / meta</th>
                @if ($m['mostra_comissao'])<th class="text-end">Comissão estimada</th>@endif
            </tr></thead>
            <tbody>
            @forelse ($m['vendedores'] as $v)
                <tr data-vendedor="{{ $v['id'] }}">
                    <td class="fw-semibold">{{ $v['nome'] }}</td>
                    <td class="text-end">{{ \App\Services\Fornecedores\Formatador::numero($v['geradas']) }}</td>
                    <td class="text-end">{{ \App\Services\Fornecedores\Formatador::numero($v['pagas']) }}</td>
                    <td class="text-end">{{ \App\Services\Fornecedores\Formatador::moeda($v['vendido']) }}</td>
                    <td class="text-end">{{ $v['ticket_medio'] !== null ? \App\Services\Fornecedores\Formatador::moeda($v['ticket_medio']) : '—' }}</td>
                    <td class="text-end">{{ $v['desconto_medio'] !== null ? number_format($v['desconto_medio'], 1, ',', '.').'%' : '—' }}</td>
                    <td class="text-end">{{ \App\Services\Fornecedores\Formatador::numero($v['inscricoes']) }} / {{ \App\Services\Fornecedores\Formatador::numero($v['meta']) }}</td>
                    @if ($m['mostra_comissao'])
                        <td class="text-end" data-comissao>{{ \App\Services\Fornecedores\Formatador::moeda($v['comissao']['total']) }}@if ($v['comissao']['bonus'] > 0)<div class="small fx-muted">inclui bônus de {{ \App\Services\Fornecedores\Formatador::moeda($v['comissao']['bonus']) }}</div>@endif</td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="8" class="fx-muted text-center py-3">Nenhuma proposta ainda.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($m['mostra_comissao'])
        <div class="small fx-muted px-3 py-2" data-comissao>Comissão estimada: {{ number_format($m['regras_comissao']['percentual'], 1, ',', '.') }}% do valor vendido na campanha + bônus de {{ \App\Services\Fornecedores\Formatador::moeda($m['regras_comissao']['bonus']) }} para quem passar de {{ \App\Services\Fornecedores\Formatador::moeda($m['regras_comissao']['acima_de']) }}. Total: <strong>{{ \App\Services\Fornecedores\Formatador::moeda($m['comissao_total']) }}</strong>. Visível só para administradores.</div>
    @endif
</div>

@if ($m['aguardando_aprovacao']->isNotEmpty())
    <div class="fx-card fx-card--flush mb-3" style="border-color:var(--forn-warning)" id="aguardando-aprovacao">
        <div class="fx-card__head"><h2><i data-lucide="shield-alert" style="width:17px;height:17px"></i> Aguardando aprovação de desconto</h2><span class="fx-badge fx-badge--warning fx-badge--plain">{{ $m['aguardando_aprovacao']->count() }}</span></div>
        <div class="table-responsive">
            <table class="table fx-table align-middle mb-0">
                <tbody>
                @foreach ($m['aguardando_aprovacao'] as $pa)
                    <tr>
                        <td><a class="fx-row-link" href="{{ route('forn.propostas.show', $pa) }}">{{ $pa->numero }}</a><div class="small fx-muted">{{ $pa->lead->nome_exibido ?? '—' }}</div></td>
                        <td class="small">{{ $pa->consultor->nome ?? '—' }}</td>
                        <td class="small text-nowrap">{{ $pa->participantes }} part. · {{ \App\Services\Fornecedores\Formatador::moeda($pa->valor_final) }}</td>
                        <td><span class="fx-badge fx-badge--warning">{{ \App\Services\Fornecedores\PropostaService::pct($pa->desconto_percentual) }} de desconto</span></td>
                        <td class="text-end text-nowrap">
                            <form method="POST" action="{{ route('forn.propostas.aprovar', $pa) }}" class="d-inline">@csrf<button class="btn btn-sm btn-gold"><i data-lucide="check"></i> Aprovar</button></form>
                            <a href="{{ route('forn.propostas.show', $pa) }}#aprovacao" class="btn btn-sm btn-ghost">Recusar…</a>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
