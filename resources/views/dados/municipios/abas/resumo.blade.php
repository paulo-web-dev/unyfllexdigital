@php use App\Services\DadosGerenciais\Formatador as F; @endphp
<div class="row g-3 mb-3">
    <div class="col-sm-6 col-xl">
        <div class="dg-card dg-kpi"><div class="dg-kpi__icon"><i data-lucide="landmark"></i></div><div class="dg-kpi__label">Total contratado @if (($resumo->cobertura ?? null) === 'mercado')<span class="dg-badge dg-badge--warning" title="Só dispensa e inexigibilidade (coleta de mercado)">parcial</span>@endif</div>
            <div class="dg-kpi__value" title="{{ F::moeda($resumo->total_contratado ?? 0) }}">{{ F::moedaCurta($resumo->total_contratado ?? 0) }}</div>
            <div class="dg-kpi__hint">{{ F::numero($resumo->qtd_contratacoes ?? 0) }} contratações · {{ F::numero($resumo->qtd_contratos_avulsos ?? 0) }} contratos avulsos</div></div>
    </div>
    <div class="col-sm-6 col-xl">
        <div class="dg-card dg-kpi"><div class="dg-kpi__icon"><i data-lucide="graduation-cap"></i></div><div class="dg-kpi__label">Capacitação</div>
            <div class="dg-kpi__value" title="{{ F::moeda($cap) }}">{{ F::moedaCurta($cap) }}</div>
            <div class="dg-kpi__hint">{{ F::numero($resumo->qtd_capacitacao ?? 0) }} registros · {{ F::percentual($cap, (float) ($resumo->total_contratado ?? 0)) }} do total</div></div>
    </div>
    <div class="col-sm-6 col-xl">
        <div class="dg-card dg-kpi dg-kpi--dark"><div class="dg-kpi__icon"><i data-lucide="badge-check"></i></div><div class="dg-kpi__label">Unyflex</div>
            <div class="dg-kpi__value" title="{{ F::moeda($resumo->total_unyflex ?? 0) }}">{{ F::moedaCurta($resumo->total_unyflex ?? 0) }}</div>
            <div class="dg-kpi__hint">{{ F::moedaCurta($unyCap) }} em capacitação</div></div>
    </div>
    <div class="col-sm-6 col-xl">
        <div class="dg-card dg-kpi"><div class="dg-kpi__icon"><i data-lucide="pie-chart"></i></div><div class="dg-kpi__label">% Unyflex na capacitação</div>
            <div class="dg-kpi__value">{{ F::percentual($unyCap, $cap) }}</div>
            <div class="dg-share"><span style="width: {{ $cap > 0 ? number_format(min(100, $unyCap / $cap * 100), 2, '.', '') : 0 }}%"></span></div></div>
    </div>
    <div class="col-sm-6 col-xl">
        <div class="dg-card dg-kpi"><div class="dg-kpi__icon"><i data-lucide="building"></i></div><div class="dg-kpi__label">Órgãos com registro</div>
            <div class="dg-kpi__value">{{ F::numero($resumo->qtd_orgaos ?? 0) }}</div>
            <div class="dg-kpi__hint">{{ F::numero($contagens['orgaos']) }} órgãos conhecidos</div></div>
    </div>
</div>

<div class="row g-3">
    <div class="col-xl-7">
        <div class="dg-card h-100">
            <div class="dg-card__head"><h2>Capacitação por fornecedor · {{ $ano }}</h2><small>valor contratado</small></div>
            <div class="dg-card__body">
                @if (empty($porFornecedor))
                    <div class="dg-empty py-4"><strong>Sem capacitação identificada em {{ $ano }}</strong></div>
                @else
                    <div class="dg-chart" style="height: {{ max(220, count($porFornecedor) * 34 + 40) }}px">
                        <canvas data-dg-grafico="fornecedores" data-dg-fonte="dg-graf-fornecedores" aria-label="Capacitação por fornecedor"></canvas>
                    </div>
                    <script type="application/json" id="dg-graf-fornecedores">@json($porFornecedor)</script>
                @endif
            </div>
        </div>
    </div>
    <div class="col-xl-5">
        <div class="dg-card h-100">
            <div class="dg-card__head"><h2>Comparativo entre anos</h2><small>anos já coletados</small></div>
            <div class="dg-card__body">
                @if ($historico->count() < 1)
                    <div class="dg-empty py-4"><strong>Nenhum ano coletado</strong></div>
                @else
                    <div class="dg-chart dg-chart--sm">
                        <canvas data-dg-grafico="anos" data-dg-fonte="dg-graf-anos" aria-label="Capacitação e Unyflex por ano"></canvas>
                    </div>
                    @php
                        $grafAnos = [
                            'anos' => $historico->pluck('ano')->values(),
                            'capacitacao' => $historico->map(fn ($r) => (float) $r->total_capacitacao)->values(),
                            'unyflex' => $historico->map(fn ($r) => (float) $r->total_unyflex_capacitacao)->values(),
                        ];
                    @endphp
                    <script type="application/json" id="dg-graf-anos">@json($grafAnos)</script>
                    <div class="table-responsive mt-3">
                        <table class="table dg-table align-middle mb-0">
                            <thead><tr><th>Ano</th><th class="text-end">Total</th><th class="text-end">Capacitação</th><th class="text-end">Unyflex</th><th class="text-end">%</th></tr></thead>
                            <tbody>
                            @foreach ($historico->sortByDesc('ano') as $h)
                                <tr>
                                    <td><a href="{{ route('dg.municipios.show', ['municipio' => $municipio->codigo_ibge, 'ano' => $h->ano]) }}" class="dg-row-link">{{ $h->ano }}</a></td>
                                    <td class="text-end dg-num">{{ F::moedaCurta($h->total_contratado) }}@if (($h->cobertura ?? null) === 'mercado')<span class="dg-muted" title="Só coleta de mercado: parcial">*</span>@endif</td>
                                    <td class="text-end dg-num">{{ F::moedaCurta($h->total_capacitacao) }}</td>
                                    <td class="text-end dg-num">{{ F::moedaCurta($h->total_unyflex_capacitacao) }}</td>
                                    <td class="text-end dg-num">{{ F::percentual((float) $h->total_unyflex_capacitacao, (float) $h->total_capacitacao) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

@push('scripts')
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
    <script src="{{ asset('js/dados/graficos.js') }}"></script>
@endpush
