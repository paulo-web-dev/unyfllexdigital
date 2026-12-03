@extends('layouts.fornecedores')
@section('title', 'Dashboard')
@php
    use App\Models\Fornecedores\Lead;
    use App\Services\Fornecedores\Formatador as F;
    $gestao = $usuario->vePorTodos();
@endphp

@section('content')
    <div class="fx-page-head">
        <div>
            <div class="fx-eyebrow">{{ \App\Services\Fornecedores\Tempo::agora()->locale('pt_BR')->translatedFormat('l, d \d\e F') }}</div>
            <h1>Olá, {{ strtok($usuario->nome, ' ') }}</h1>
            <p>{{ $gestao ? 'Visão geral da coleta e da operação comercial.' : 'Seus números de hoje e da semana.' }}</p>
        </div>
        <div class="fx-actions">
            @if ($fase2)
                <a href="{{ route('forn.rotas.minha') }}" class="btn {{ $gestao ? 'btn-outline-gold' : 'btn-gold' }}"><i data-lucide="phone-call"></i> Minha rota</a>
            @endif
            @if ($gestao)
                <a href="{{ route('forn.buscas.create') }}" class="btn btn-gold"><i data-lucide="plus"></i> Nova busca no PNCP</a>
            @endif
        </div>
    </div>

    @unless ($fase1)
        @include('fornecedores._partials.nao-instalado', ['arquivo' => '002_fase1.sql'])
    @endunless
    @if ($fase1 && ! $fase2)
        @include('fornecedores._partials.nao-instalado', ['arquivo' => '004_fase2.sql'])
    @endif

    @if (! empty($lp))
        @if ($lp['responsavel_problema'])
            <div class="fx-alert fx-alert--danger" data-fx-alerta-lp><i data-lucide="user-x"></i><div>
                <strong>Pré-inscrições da LP sem responsável:</strong> {{ $lp['responsavel_problema'] }}
                Cadastre o vendedor em @if ($usuario->isAdmin())<a href="{{ route('forn.usuarios.index') }}">Usuários</a>@else Usuários (admin)@endif com o e-mail de <code>LP_SEJAFORNECEDOR_RESPONSAVEL_EMAIL</code> (e rode <code>config:cache</code> se trocar o e-mail).
                @if ($lp['sem_responsavel'])<a href="{{ route('forn.leads.index', ['origem' => 'lp', 'vendedor' => 'sem', 'etapa' => 'abertos']) }}">{{ $lp['sem_responsavel'] }} lead(s) da LP sem responsável</a>.@endif
            </div></div>
        @endif
        @if ($lp['erros_7d'])
            <div class="fx-alert fx-alert--warning"><i data-lucide="alert-triangle"></i><div>
                <strong>{{ $lp['erros_7d'] }} pré-inscrição(ões) da LP</strong> com erro ao criar o lead nos últimos 7 dias (os dados estão guardados).
                <a href="{{ route('forn.execucoes.index', ['tipo' => 'lp', 'status' => 'erro']) }}">Ver execuções</a>.
            </div></div>
        @endif
    @endif

    @if (! empty($pagamentosAlertas))
        @include('fornecedores._partials.pagamentos-alertas', ['pa' => $pagamentosAlertas])
    @endif

    @if (! empty($propostasMetricas))
        {{-- ===================== Propostas (008) ===================== --}}
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h2 class="h5 mb-0"><i data-lucide="file-signature" style="width:18px;height:18px"></i> Propostas · Imersão Seja Fornecedor</h2>
            <a href="{{ route('forn.propostas.index') }}" class="small">Ver propostas ›</a>
        </div>
        @include('fornecedores._partials.propostas-metricas', ['m' => $propostasMetricas, 'compacto' => true])
    @endif

    @if ($crm)
        {{-- ===================== CRM ===================== --}}
        <div class="row g-3 mb-3">
            <div class="col-6 col-xl-3">
                <a href="{{ $gestao ? route('forn.rotas.index') : route('forn.rotas.minha') }}" class="fx-card fx-kpi fx-kpi--dark d-block text-decoration-none">
                    <div class="fx-kpi__icon"><i data-lucide="phone-call"></i></div>
                    <div class="fx-kpi__label">Ligações hoje</div>
                    <div class="fx-kpi__value">{{ F::numero($crm['ligacoes_hoje_total']) }}<span style="font-size:18px;color:var(--forn-on-dark-muted)"> / {{ F::numero($crm['meta_hoje_total']) }}</span></div>
                    <div class="fx-kpi__hint">meta {{ $gestao ? 'somada dos vendedores' : 'do dia' }}</div>
                </a>
            </div>
            <div class="col-6 col-xl-3">
                <div class="fx-card fx-kpi">
                    <div class="fx-kpi__icon"><i data-lucide="phone-incoming"></i></div>
                    <div class="fx-kpi__label">Taxa de atendimento</div>
                    <div class="fx-kpi__value">{{ $crm['taxa_atendimento_7d'] !== null ? $crm['taxa_atendimento_7d'].'%' : '—' }}</div>
                    <div class="fx-kpi__hint">{{ F::numero($crm['ligacoes_7d']) }} ligação(ões) nos últimos 7 dias</div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <a href="{{ route('forn.agenda.index') }}" class="fx-card fx-kpi d-block text-decoration-none {{ $crm['retornos_atrasados'] > 0 ? 'fx-kpi--alert' : '' }}">
                    <div class="fx-kpi__icon"><i data-lucide="{{ $crm['retornos_atrasados'] > 0 ? 'alarm-clock-off' : 'calendar-check' }}"></i></div>
                    <div class="fx-kpi__label">Retornos atrasados</div>
                    <div class="fx-kpi__value">{{ F::numero($crm['retornos_atrasados']) }}</div>
                    <div class="fx-kpi__hint">{{ F::numero($crm['retornos_hoje']) }} ainda hoje</div>
                </a>
            </div>
            <div class="col-6 col-xl-3">
                <div class="fx-card fx-kpi">
                    <div class="fx-kpi__icon"><i data-lucide="graduation-cap"></i></div>
                    <div class="fx-kpi__label">Matriculados no mês</div>
                    <div class="fx-kpi__value">{{ F::numero($crm['matriculados_mes']) }}</div>
                    <div class="fx-kpi__hint">{{ F::numero($crm['leads_novos_semana']) }} lead(s) novo(s) na semana</div>
                </div>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-lg-7">
                <div class="fx-card h-100">
                    <div class="fx-card__head"><h2>Funil por etapa</h2><a href="{{ route('forn.leads.kanban') }}" class="small">Abrir kanban ›</a></div>
                    <div class="fx-card__body">
                        @php $maxFunil = max(1, max($crm['funil'])); @endphp
                        @foreach (Lead::ETAPAS as $etapa => $rotulo)
                            <a href="{{ route('forn.leads.index', ['etapa' => $etapa]) }}" class="fx-funil text-decoration-none">
                                <span class="fx-funil__rotulo">{{ $rotulo }}</span>
                                <span class="fx-funil__barra"><span class="fx-funil__fill fx-funil__fill--{{ $etapa }}" style="width: {{ max(2, round(100 * $crm['funil'][$etapa] / $maxFunil)) }}%"></span></span>
                                <span class="fx-funil__n">{{ F::numero($crm['funil'][$etapa]) }}</span>
                            </a>
                        @endforeach
                        @if ($gestao)
                            <div class="d-flex gap-3 flex-wrap small mt-3">
                                @if ($crm['sem_responsavel'])<a href="{{ route('forn.leads.index', ['vendedor' => 'sem', 'etapa' => 'abertos']) }}">{{ F::numero($crm['sem_responsavel']) }} lead(s) aberto(s) sem responsável ›</a>@endif
                                @if ($crm['enriquecimento_pendente'])<a href="{{ route('forn.empresas.index', ['enriquecimento' => 'pendente']) }}">{{ F::numero($crm['enriquecimento_pendente']) }} empresa(s) aguardando enriquecimento ›</a>@endif
                            </div>
                        @endif
                    </div>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="fx-card h-100">
                    <div class="fx-card__head"><h2>Ligações de hoje × meta</h2></div>
                    <div class="fx-card__body">
                        @forelse ($crm['ligacoes_hoje'] as $v)
                            @php $pct = $v['meta'] ? min(100, round(100 * $v['feitas'] / $v['meta'])) : 0; @endphp
                            <div class="mb-3">
                                <div class="d-flex justify-content-between small mb-1"><span class="fw-semibold">{{ $v['nome'] }}</span><span><strong>{{ $v['feitas'] }}</strong> / {{ $v['meta'] }}</span></div>
                                <div class="fx-progress {{ $pct >= 100 ? 'fx-progress--done' : '' }}"><span style="width: {{ $pct }}%"></span></div>
                            </div>
                        @empty
                            <p class="fx-muted mb-0">Nenhum vendedor ativo.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if ($gestao && $fase1)
        {{-- ===================== Coleta (admin/gestor) ===================== --}}
        <div class="fx-eyebrow mt-4 mb-2">Coleta · PNCP</div>
        <div class="row g-3 mb-3">
            <div class="col-6 col-xl-3">
                <div class="fx-card fx-kpi">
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
                        @if ($kpis['buscas_travadas'] > 0) · <span class="text-warning fw-semibold">{{ $kpis['buscas_travadas'] }} travada(s)</span>@endif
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

        @if ($fase3b && $retornoAtas)
            @php
                $r = $retornoAtas;
                $usd = fn ($v) => $v === null ? '—' : 'US$ '.number_format((float) $v, 2, ',', '.');
                $usd4 = fn ($v) => $v === null ? '—' : 'US$ '.number_format((float) $v, 4, ',', '.');
            @endphp
            <div class="row g-3 mb-3">
                <div class="col-lg-7">
                    <div class="fx-card h-100">
                        <div class="fx-card__head"><h2>Retorno das atas</h2><a href="{{ route('forn.atas.index', ['revisao' => '']) }}" class="small">{{ \Illuminate\Support\Str::ucfirst(\App\Services\Fornecedores\Tempo::agora()->translatedFormat('F')) }} · ver atas ›</a></div>
                        <div class="fx-card__body">
                            <div class="row g-3">
                                <div class="col-6 col-md-4"><div class="fx-kpi__label">Documentos lidos</div><div class="fs-4 fw-bold">{{ F::numero($r['documentos_lidos']) }}</div><div class="small fx-muted">{{ F::numero($r['leituras_ia']) }} chamada(s) à IA</div></div>
                                <div class="col-6 col-md-4"><div class="fx-kpi__label">Trouxeram perdedor</div><div class="fs-4 fw-bold">{{ $r['pct_com_perdedor'] !== null ? F::numero($r['pct_com_perdedor'], 1).'%' : '—' }}</div><div class="small fx-muted">{{ F::numero($r['com_perdedor']) }} documento(s)</div></div>
                                <div class="col-6 col-md-4"><div class="fx-kpi__label">Custo no mês</div><div class="fs-4 fw-bold">{{ $r['custo_brl'] !== null ? F::moeda($r['custo_brl']) : $usd($r['custo_usd']) }}</div><div class="small fx-muted">{{ $usd($r['custo_usd']) }}@if ($r['custo_medio_usd'] !== null) · média {{ $usd4($r['custo_medio_usd']) }}/leitura @endif</div></div>
                                <div class="col-6 col-md-4"><div class="fx-kpi__label">Leads gerados por ata</div><div class="fs-4 fw-bold">{{ F::numero($r['leads_gerados']) }}</div></div>
                                <div class="col-6 col-md-4"><div class="fx-kpi__label">Custo por lead</div><div class="fs-4 fw-bold">{{ $r['custo_por_lead_brl'] !== null ? F::moeda($r['custo_por_lead_brl']) : $usd($r['custo_por_lead_usd']) }}</div></div>
                                <div class="col-6 col-md-4"><div class="fx-kpi__label">Hoje</div><div class="fs-4 fw-bold">{{ F::numero($uso['documentos']) }}/{{ F::numero($uso['max_documentos']) }}</div>
                                    <div class="small fx-muted">{{ $uso['custo_brl'] !== null ? F::moeda($uso['custo_brl']).' de '.F::moeda($uso['max_brl']) : $usd($uso['custo_usd']) }}</div></div>
                            </div>
                            <hr>
                            <p class="small mb-0">
                                Modo automático:
                                @if ($uso['automatico']) <span class="fx-badge fx-badge--success">ativo</span>
                                @elseif ($uso['automatico_ligado']) <span class="fx-badge fx-badge--warning">bloqueado: preencha a cotação do dólar</span>
                                @else <span class="fx-badge fx-badge--neutral">desligado</span> @endif
                                @if ($uso['atingido']) · <span class="text-warning fw-semibold">{{ ucfirst($uso['atingido']) }} atingido hoje</span>@endif
                                @if ($r['cotacao'] === null) · <span class="fx-muted">valores em US$ (sem cotação em Configurações)</span>@endif
                            </p>
                        </div>
                    </div>
                </div>
                <div class="col-lg-5">
                    @include('fornecedores.buscas._rodadas', ['rodadas' => $rodadas, 'titulo' => 'Rodadas diárias', 'compacto' => true])
                </div>
            </div>
        @endif

        <div class="row g-3 mb-3">
            <div class="col-lg-8">
                <div class="fx-card h-100">
                    <div class="fx-card__head"><h2>Empresas novas por dia</h2><small>últimos 30 dias</small></div>
                    <div class="fx-card__body" style="height:260px"><canvas id="fx-grafico-empresas" aria-label="Empresas novas por dia" role="img"></canvas></div>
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
                        <p class="small fx-muted mb-0">A API do PNCP informa só o resultado homologado (quem venceu). Inabilitadas e desclassificadas entram com a leitura das atas, na Fase 3.</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-lg-7">
                <div class="fx-card h-100">
                    <div class="fx-card__head"><h2>Buscas recentes</h2><a href="{{ route('forn.buscas.index') }}" class="small">Ver todas ›</a></div>
                    @if ($buscasRecentes->isEmpty())
                        <div class="fx-empty"><div class="fx-empty__icon"><i data-lucide="radar"></i></div><strong>Nenhuma busca ainda</strong>Crie a primeira busca para começar a coletar empresas.</div>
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
                    <div class="fx-card__head"><h2>Últimos erros</h2><a href="{{ route('forn.execucoes.index', ['status' => 'erro']) }}" class="small">Ver execuções ›</a></div>
                    @if ($execucoesErro->isEmpty())
                        <div class="fx-empty"><div class="fx-empty__icon"><i data-lucide="shield-check"></i></div><strong>Tudo certo</strong>Nenhuma execução com erro registrada.</div>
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

@if ($gestao && $fase1)
    @push('scripts')
        <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
        <script>
            (function () {
                var el = document.getElementById('fx-grafico-empresas');
                if (!el || !window.Chart) return;
                var ctx = el.getContext('2d');
                var grad = ctx.createLinearGradient(0, 0, 0, 240);
                grad.addColorStop(0, 'rgba(201,162,39,.35)');
                grad.addColorStop(1, 'rgba(201,162,39,0)');
                new Chart(ctx, {
                    type: 'line',
                    data: { labels: @json($grafico['labels']), datasets: [{ label: 'Empresas novas', data: @json($grafico['valores']), borderColor: '#C9A227', backgroundColor: grad, fill: true, tension: .35, pointRadius: 0, pointHoverRadius: 5, pointHoverBackgroundColor: '#8A6D12', borderWidth: 2.5 }] },
                    options: {
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false }, tooltip: { backgroundColor: '#1C1A16', titleColor: '#E6C866', padding: 10 } },
                        scales: { x: { grid: { display: false }, ticks: { color: '#7A7266', maxTicksLimit: 8 } }, y: { beginAtZero: true, grid: { color: '#ECE6D6' }, ticks: { color: '#7A7266', precision: 0 } } }
                    }
                });
            })();
        </script>
    @endpush
@endif
