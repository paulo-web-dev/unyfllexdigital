@extends('layouts.fornecedores')
@section('title', 'Busca #'.$busca->id)
@php
    use App\Services\Fornecedores\Formatador as F;
    $travada = $busca->estaTravada();
    $pct = $busca->percentual();
    $nomes = config('fornecedores.pncp.modalidades');
    $podeRetomar = $busca->status === 'erro' || $travada;
    $podeReprocessar = ! $busca->estaAberta() || $travada;
@endphp

@section('content')
    <div class="fx-page-head">
        <div>
            <div class="fx-eyebrow"><a href="{{ route('forn.buscas.index') }}" class="text-decoration-none">Buscas</a> · #{{ $busca->id }}</div>
            <h1>{{ $busca->localLabel() }}</h1>
            <p>{{ F::data($busca->data_inicial) }} a {{ F::data($busca->data_final) }} · {{ $busca->modalidadeLabel() }}</p>
        </div>
        <div class="fx-actions">
            @if ($podeRetomar)
                <form method="POST" action="{{ route('forn.buscas.retomar', $busca) }}">
                    @csrf
                    <button class="btn btn-gold" @disabled(! $n8nConfigurado)><i data-lucide="play"></i> Retomar</button>
                </form>
            @endif
            @if ($podeReprocessar)
                <form method="POST" action="{{ route('forn.buscas.reprocessar', $busca) }}">
                    @csrf
                    <button class="btn btn-outline-gold" @disabled(! $n8nConfigurado) data-fx-confirm="Reprocessar a busca inteira desde a primeira página? Nada será duplicado."><i data-lucide="rotate-ccw"></i> Reprocessar</button>
                </form>
            @endif
            @if ($busca->total_contratacoes > 0)
                <a href="{{ route('forn.contratacoes.index', ['busca' => $busca->id]) }}" class="btn btn-ink"><i data-lucide="landmark"></i> Contratações</a>
            @endif
        </div>
    </div>

    @if ($travada)
        <div class="fx-alert fx-alert--warning"><i data-lucide="alert-triangle"></i>
            <div><strong>Busca travada.</strong> Nenhuma página chegou nos últimos {{ config('fornecedores.busca_travada_minutos') }} minutos (último lote: {{ F::dataHora($busca->ultimo_lote_em, 'nenhum') }}). Use "Retomar" para continuar da última página processada.</div>
        </div>
    @endif
    @if ($busca->erro_mensagem)
        <div class="fx-alert {{ $busca->status === 'erro' ? 'fx-alert--danger' : 'fx-alert--warning' }}"><i data-lucide="alert-octagon"></i><div>{{ $busca->erro_mensagem }}</div></div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3">
            <div class="fx-card fx-kpi fx-kpi--dark">
                <div class="fx-kpi__icon"><i data-lucide="activity"></i></div>
                <div class="fx-kpi__label">Status</div>
                <div class="mt-2 mb-2">@include('fornecedores._partials.status', ['status' => $busca->status, 'travada' => $travada])</div>
                <div class="fx-progress {{ $busca->status === 'concluida' ? 'fx-progress--done' : ($busca->status === 'erro' ? 'fx-progress--error' : '') }}" style="background:rgba(255,255,255,.1)"><span style="width: {{ $pct }}%"></span></div>
                <div class="fx-kpi__hint">{{ $pct }}% · {{ F::numero($busca->ultima_pagina_processada) }} de {{ F::numero($busca->total_paginas) }} página(s)</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="fx-card fx-kpi">
                <div class="fx-kpi__icon"><i data-lucide="landmark"></i></div>
                <div class="fx-kpi__label">Contratações</div>
                <div class="fx-kpi__value">{{ F::numero($busca->total_contratacoes) }}</div>
                <div class="fx-kpi__hint">gravadas por esta busca</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="fx-card fx-kpi">
                <div class="fx-kpi__icon"><i data-lucide="building-2"></i></div>
                <div class="fx-kpi__label">Empresas novas</div>
                <div class="fx-kpi__value">{{ F::numero($busca->total_empresas_novas) }}</div>
                <div class="fx-kpi__hint"><a href="{{ route('forn.empresas.index', ['busca' => $busca->id]) }}">ver empresas da busca ›</a></div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="fx-card fx-kpi">
                <div class="fx-kpi__icon"><i data-lucide="clock"></i></div>
                <div class="fx-kpi__label">Tempo</div>
                <div class="fx-kpi__value" style="font-size:20px">{{ F::dataHora($busca->iniciada_em, 'não iniciada') }}</div>
                <div class="fx-kpi__hint">
                    @if ($busca->concluida_em) concluída em {{ F::dataHora($busca->concluida_em) }}
                    @else último lote: {{ F::dataHora($busca->ultimo_lote_em, 'nenhum') }} @endif
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="fx-card mb-3">
                <div class="fx-card__head"><h2>Progresso por modalidade</h2></div>
                <div class="fx-card__body">
                    @foreach ($busca->listaModalidades() as $m)
                        @php
                            $p = ($busca->progresso ?? [])[(string) $m] ?? null;
                            $tot = (int) ($p['total'] ?? 0);
                            $pg = (int) ($p['pagina'] ?? 0);
                            $ok = ! empty($p['ok']);
                            $pp = $ok ? 100 : ($tot > 0 ? (int) floor(100 * min($pg, $tot) / $tot) : 0);
                        @endphp
                        <div class="mb-3">
                            <div class="d-flex justify-content-between small mb-1">
                                <span class="fw-semibold">{{ $m }} · {{ $nomes[$m] ?? 'Modalidade '.$m }}</span>
                                <span class="fx-muted">
                                    @if (! $p) aguardando
                                    @elseif ($ok && $tot === 0) sem resultados
                                    @else {{ $pg }}/{{ $tot }} pág. @endif
                                </span>
                            </div>
                            <div class="fx-progress {{ $ok ? 'fx-progress--done' : '' }}"><span style="width: {{ $pp }}%"></span></div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="fx-card">
                <div class="fx-card__head"><h2>Detalhes</h2></div>
                <div class="fx-card__body">
                    <dl class="fx-dl">
                        <dt>Fonte</dt><dd>PNCP · API de Consulta</dd>
                        <dt>UF</dt><dd>{{ $busca->uf }}</dd>
                        <dt>Município</dt><dd>{{ $busca->municipio_nome ?: '—' }} <span class="fx-mono fx-muted">{{ $busca->codigo_ibge }}</span></dd>
                        <dt>Período</dt><dd>{{ F::data($busca->data_inicial) }} a {{ F::data($busca->data_final) }}</dd>
                        <dt>Criada por</dt><dd>{{ $busca->alvo_id ? 'Rodada diária (busca recorrente)' : ($busca->usuario->nome ?? '—') }} em {{ F::dataHora($busca->created_at) }}</dd>
                        @if ($busca->alvo_id)<dt>Endpoint</dt><dd class="fx-mono small">/contratacoes/{{ $busca->endpoint }}</dd>@endif
                    </dl>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="fx-card mb-3">
                <div class="fx-card__head">
                    <h2>Contratações mais recentes</h2>
                    @if ($busca->total_contratacoes > 0)<a href="{{ route('forn.contratacoes.index', ['busca' => $busca->id]) }}" class="small">Ver todas ›</a>@endif
                </div>
                @if ($contratacoesRecentes->isEmpty())
                    <div class="fx-empty"><div class="fx-empty__icon"><i data-lucide="inbox"></i></div><strong>Nada recebido ainda</strong>As contratações aparecem aqui conforme o n8n envia as páginas.</div>
                @else
                    <div class="table-responsive">
                        <table class="table fx-table align-middle">
                            <thead><tr><th>Publicação</th><th>Objeto</th><th class="text-end">Fornecedores</th></tr></thead>
                            <tbody>
                            @foreach ($contratacoesRecentes as $c)
                                <tr>
                                    <td class="small text-nowrap">{{ F::data($c->data_publicacao) }}</td>
                                    <td><a class="fx-row-link" href="{{ route('forn.contratacoes.show', $c) }}"><span class="fx-clamp">{{ $c->objeto ?: $c->numero_controle_pncp }}</span></a>
                                        <div class="small fx-muted">{{ $c->orgao_nome }}</div></td>
                                    <td class="text-end">{{ F::numero($c->participacoes_count) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            <div class="fx-card">
                <div class="fx-card__head">
                    <h2>Execuções</h2>
                    <a href="{{ route('forn.execucoes.index', ['busca' => $busca->id]) }}" class="small">Ver todas ›</a>
                </div>
                @if ($execucoes->isEmpty())
                    <div class="fx-empty"><strong>Nenhuma execução</strong></div>
                @else
                    <div class="table-responsive">
                        <table class="table fx-table align-middle">
                            <thead><tr><th>#</th><th>Início</th><th>Status</th><th>Duração</th><th></th></tr></thead>
                            <tbody>
                            @foreach ($execucoes as $ex)
                                <tr>
                                    <td class="fx-mono">{{ $ex->id }}</td>
                                    <td class="small">{{ F::dataHora($ex->iniciada_em) }}</td>
                                    <td>@include('fornecedores._partials.status', ['status' => $ex->status])</td>
                                    <td class="small">{{ F::duracao($ex->duracao_ms) }}</td>
                                    <td class="text-end"><a href="{{ route('forn.execucoes.show', $ex) }}" class="btn btn-sm btn-ghost">Detalhe ›</a></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection

@if ($busca->estaAberta() && ! $travada)
    @push('scripts')
        {{-- Atualiza a página enquanto a busca corre. --}}
        <script>setTimeout(function () { window.location.reload(); }, 15000);</script>
    @endpush
@endif
