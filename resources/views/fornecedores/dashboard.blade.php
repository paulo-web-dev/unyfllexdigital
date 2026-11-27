@extends('layouts.fornecedores')
@section('title', 'Dashboard')
@php use App\Services\Fornecedores\Formatador as F; @endphp

@section('content')
    <div class="fx-page-head">
        <div>
            <div class="fx-eyebrow">{{ now()->locale('pt_BR')->translatedFormat('l, d \d\e F') }}</div>
            <h1>Olá, {{ strtok($usuario->nome, ' ') }}</h1>
            <p>Visão geral da coleta e da operação comercial.</p>
        </div>
        @if ($usuario->temPapel('admin', 'gestor'))
            <div class="fx-actions">
                <a href="{{ route('forn.buscas.create') }}" class="btn btn-gold"><i data-lucide="plus"></i> Nova busca no PNCP</a>
            </div>
        @endif
    </div>

    @unless ($fase1)
        @include('fornecedores._partials.nao-instalado', ['arquivo' => '002_fase1.sql'])
    @endunless

    {{-- KPIs reais (Fase 1) --}}
    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3">
            <div class="fx-card fx-kpi fx-kpi--dark">
                <div class="fx-kpi__icon"><i data-lucide="building-2"></i></div>
                <div class="fx-kpi__label">Empresas na base</div>
                <div class="fx-kpi__value">{{ F::numero($kpis['empresas']) }}</div>
                <div class="fx-kpi__hint">+{{ F::numero($kpis['empresas_30d']) }} nos últimos 30 dias</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="fx-card fx-kpi">
                <div class="fx-kpi__icon"><i data-lucide="landmark"></i></div>
                <div class="fx-kpi__label">Contratações</div>
                <div class="fx-kpi__value">{{ F::numero($kpis['contratacoes']) }}</div>
                <div class="fx-kpi__hint">+{{ F::numero($kpis['contratacoes_30d']) }} nos últimos 30 dias</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="fx-card fx-kpi">
                <div class="fx-kpi__icon"><i data-lucide="radar"></i></div>
                <div class="fx-kpi__label">Buscas</div>
                <div class="fx-kpi__value">{{ F::numero($kpis['buscas']) }}</div>
                <div class="fx-kpi__hint">
                    {{ F::numero($kpis['buscas_abertas']) }} em andamento
                    @if ($kpis['buscas_travadas'] > 0)
                        · <span class="text-warning fw-semibold">{{ $kpis['buscas_travadas'] }} travada(s)</span>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="fx-card fx-kpi {{ $kpis['execucoes_erro_7d'] > 0 ? 'fx-kpi--alert' : '' }}">
                <div class="fx-kpi__icon"><i data-lucide="{{ $kpis['execucoes_erro_7d'] > 0 ? 'alert-triangle' : 'shield-check' }}"></i></div>
                <div class="fx-kpi__label">Execuções com erro</div>
                <div class="fx-kpi__value">{{ F::numero($kpis['execucoes_erro_7d']) }}</div>
                <div class="fx-kpi__hint">nos últimos 7 dias</div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-8">
            <div class="fx-card h-100">
                <div class="fx-card__head">
                    <h2>Empresas novas por dia</h2>
                    <small>últimos 30 dias</small>
                </div>
                <div class="fx-card__body" style="height:280px">
                    <canvas id="fx-grafico-empresas" aria-label="Empresas novas por dia" role="img"></canvas>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="fx-card h-100">
                <div class="fx-card__head"><h2>Base de participações</h2></div>
                <div class="fx-card__body">
                    <dl class="fx-dl">
                        <dt>Participações</dt><dd class="fw-bold">{{ F::numero($kpis['participacoes']) }}</dd>
                        <dt>Empresas vencedoras</dt><dd class="fw-bold">{{ F::numero($kpis['vencedoras']) }}</dd>
                    </dl>
                    <hr>
                    <p class="small fx-muted mb-0">
                        A API do PNCP informa só o resultado homologado (quem venceu). Inabilitadas e desclassificadas entram com a leitura das atas, na Fase 3.
                    </p>
                </div>
            </div>
        </div>
    </div>

    {{-- CRM (Fase 2) — cards preparados --}}
    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <div class="fx-placeholder">
                <span class="fx-badge fx-badge--gold fx-badge--plain mb-2">Fase 2</span>
                <strong>Leads por etapa</strong>
                Novo · Em rota · Contatado · Interessado · Proposta · Matriculado
            </div>
        </div>
        <div class="col-md-4">
            <div class="fx-placeholder">
                <span class="fx-badge fx-badge--gold fx-badge--plain mb-2">Fase 2</span>
                <strong>Ligações do dia vs. meta</strong>
                @if ($metaLigacoes)
                    Sua meta: {{ F::numero($metaLigacoes) }} ligações por dia.
                @else
                    Meta diária definida no cadastro do vendedor.
                @endif
            </div>
        </div>
        <div class="col-md-4">
            <div class="fx-placeholder">
                <span class="fx-badge fx-badge--gold fx-badge--plain mb-2">Fase 2</span>
                <strong>Agenda de retornos</strong>
                Retornos e tarefas do dia aparecem aqui.
            </div>
        </div>
    </div>

    @if ($usuario->temPapel('admin', 'gestor'))
        <div class="row g-3">
            <div class="col-lg-7">
                <div class="fx-card h-100">
                    <div class="fx-card__head">
                        <h2>Buscas recentes</h2>
                        <a href="{{ route('forn.buscas.index') }}" class="small">Ver todas ›</a>
                    </div>
                    @if ($buscasRecentes->isEmpty())
                        <div class="fx-empty">
                            <div class="fx-empty__icon"><i data-lucide="radar"></i></div>
                            <strong>Nenhuma busca ainda</strong>
                            Crie a primeira busca para começar a coletar empresas.
                        </div>
                    @else
                        <div class="table-responsive">
                            <table class="table fx-table align-middle">
                                <thead><tr><th>Local</th><th>Período</th><th>Status</th><th class="text-end">Empresas novas</th></tr></thead>
                                <tbody>
                                @foreach ($buscasRecentes as $b)
                                    <tr>
                                        <td><a class="fx-row-link" href="{{ route('forn.buscas.show', $b) }}">{{ $b->localLabel() }}</a></td>
                                        <td class="fx-muted">{{ F::data($b->data_inicial) }} a {{ F::data($b->data_final) }}</td>
                                        <td>@include('fornecedores._partials.status', ['status' => $b->status, 'travada' => $b->estaTravada()])</td>
                                        <td class="text-end fw-semibold">{{ F::numero($b->total_empresas_novas) }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
            <div class="col-lg-5">
                <div class="fx-card h-100">
                    <div class="fx-card__head">
                        <h2>Últimos erros</h2>
                        <a href="{{ route('forn.execucoes.index', ['status' => 'erro']) }}" class="small">Ver execuções ›</a>
                    </div>
                    @if ($execucoesErro->isEmpty())
                        <div class="fx-empty">
                            <div class="fx-empty__icon"><i data-lucide="shield-check"></i></div>
                            <strong>Tudo certo</strong>
                            Nenhuma execução com erro registrada.
                        </div>
                    @else
                        <ul class="list-unstyled m-0">
                            @foreach ($execucoesErro as $ex)
                                <li class="px-3 py-3 border-bottom">
                                    <div class="d-flex justify-content-between gap-2">
                                        <a class="fw-semibold text-decoration-none" href="{{ route('forn.execucoes.show', $ex) }}">#{{ $ex->id }} · {{ $ex->workflow ?: $ex->tipo }}</a>
                                        <span class="small fx-muted">{{ F::dataHora($ex->iniciada_em) }}</span>
                                    </div>
                                    <div class="small text-danger text-truncate">{{ \Illuminate\Support\Str::limit($ex->erro, 140) }}</div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </div>
    @endif
@endsection

@push('scripts')
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
    <script>
        (function () {
            var el = document.getElementById('fx-grafico-empresas');
            if (!el || !window.Chart) return;
            var ctx = el.getContext('2d');
            var grad = ctx.createLinearGradient(0, 0, 0, 260);
            grad.addColorStop(0, 'rgba(201,162,39,.35)');
            grad.addColorStop(1, 'rgba(201,162,39,0)');
            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: @json($grafico['labels']),
                    datasets: [{
                        label: 'Empresas novas', data: @json($grafico['valores']),
                        borderColor: '#C9A227', backgroundColor: grad, fill: true, tension: .35,
                        pointRadius: 0, pointHoverRadius: 5, pointHoverBackgroundColor: '#8A6D12', borderWidth: 2.5
                    }]
                },
                options: {
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false }, tooltip: { backgroundColor: '#1C1A16', titleColor: '#E6C866', padding: 10 } },
                    scales: {
                        x: { grid: { display: false }, ticks: { color: '#7A7266', maxTicksLimit: 8 } },
                        y: { beginAtZero: true, grid: { color: '#ECE6D6' }, ticks: { color: '#7A7266', precision: 0 } }
                    }
                }
            });
        })();
    </script>
@endpush
