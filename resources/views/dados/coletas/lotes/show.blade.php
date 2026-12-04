@extends('layouts.dados')
@section('title', 'Lote #'.$lote->id)
@php
    use App\Services\DadosGerenciais\Formatador as F;
    use App\Models\DadosGerenciais\Coleta;
    use App\Models\DadosGerenciais\ColetaLote;
    $p = $painel;
    $fim = $p['concluidas'] + $p['falharam'] + $p['canceladas'];
    $pct = $p['total'] ? (int) round($fim / $p['total'] * 100) : 0;
    $cls = ['ativo' => 'brand dg-badge--running', 'pausado' => 'warning', 'cancelado' => 'neutral', 'concluido' => 'success'][$lote->status] ?? 'neutral';
@endphp

@section('content')
    <div class="dg-page-head">
        <div>
            <div class="dg-eyebrow"><a href="{{ route('dg.coletas.index') }}">Coletas</a> · lote #{{ $lote->id }}</div>
            <h1>{{ $lote->descricao }}</h1>
            <p><span class="dg-badge dg-badge--{{ $cls }}" data-dg-lote-status>{{ ColetaLote::STATUS[$lote->status] ?? $lote->status }}</span>
                · criado por {{ $lote->usuario->nome ?? '—' }} em {{ F::dataHora($lote->created_at) }}
                @if ($lote->pulados) · {{ F::numero($lote->pulados) }} pulado(s) na criação @endif
                @if ($lote->forcar) · forçado @endif
                @if ($lote->concluido_em) · concluído em {{ F::dataHora($lote->concluido_em) }} @endif
            </p>
        </div>
        <div class="dg-actions">
            @if ($lote->status === ColetaLote::ATIVO)
                <form method="POST" action="{{ route('dg.coletas.lotes.pausar', $lote) }}">@csrf<button class="btn btn-outline-green" type="submit"><i data-lucide="pause"></i> Pausar</button></form>
            @elseif ($lote->status === ColetaLote::PAUSADO)
                <form method="POST" action="{{ route('dg.coletas.lotes.retomar', $lote) }}">@csrf<button class="btn btn-green" type="submit"><i data-lucide="play"></i> Retomar</button></form>
            @endif
            @if ($lote->status !== ColetaLote::CANCELADO && ($p['erro'] + $p['falharam']) > 0)
                <form method="POST" action="{{ route('dg.coletas.lotes.reenviar', $lote) }}">@csrf<button class="btn btn-ink" type="submit" data-dg-confirm="Reenviar as {{ $p['erro'] + $p['falharam'] }} coleta(s) com erro ou que falharam? Elas continuam de onde pararam."><i data-lucide="rotate-cw"></i> Reenviar as com erro ({{ $p['erro'] + $p['falharam'] }})</button></form>
            @endif
            @if ($lote->aberto())
                <form method="POST" action="{{ route('dg.coletas.lotes.cancelar', $lote) }}">@csrf<button class="btn btn-outline-danger" type="submit" data-dg-confirm="Cancelar o lote? As da fila não rodam mais e as que estão rodando param no próximo lote do n8n."><i data-lucide="square"></i> Cancelar lote</button></form>
            @endif
        </div>
    </div>

    @if ($lote->aberto() && $semVolta)
        <div class="dg-alert dg-alert--danger" data-dg-fila-parada>
            <i data-lucide="alarm-clock-off"></i>
            <div>
                <strong>O dados:fila não roda há mais de {{ config('dados_gerenciais.fila.alerta_sem_volta_minutos', 5) }} min</strong>
                (última volta: {{ $ultimaVolta ? F::dataHora($ultimaVolta) : 'nunca' }}). Sem ele, reenvios automáticos, coletas travadas e a volta da concorrência ficam parados,
                e as vagas só são preenchidas quando uma coleta termina. Confira o cron do agendador no servidor
                (<code>schedule:run</code> a cada minuto) e o log em <code>storage/logs</code>.
            </div>
        </div>
    @endif

    @include('dados.coletas.lotes._fila', ['estado' => $estado, 'limite' => $p['limite'], 'limiteConfigurado' => $limiteConfigurado, 'ocupadas' => app(\App\Services\DadosGerenciais\FilaService::class)->ocupadas(), 'naFila' => $p['na_fila'], 'loteId' => $lote->id])

    <div class="row g-3 mb-3">
        @foreach ([
            ['Total', $p['total'], 'layers', null],
            ['Concluídas', $p['concluidas'], 'check-circle-2', 'concluida'],
            ['Rodando', $p['rodando'], 'loader', 'em_andamento'],
            ['Na fila', $p['na_fila'], 'list-ordered', 'na_fila'],
            ['Com erro', $p['erro'], 'rotate-cw', 'erro'],
            ['Falharam', $p['falharam'], 'x-octagon', 'falhou'],
        ] as [$rot, $n, $ico, $st])
            <div class="col-6 col-md-4 col-xl-2">
                <a href="{{ route('dg.coletas.lotes.show', ['lote' => $lote->id, 'status' => $st]) }}" class="dg-card dg-kpi d-block text-decoration-none" data-dg-lote-kpi="{{ $st ?? 'total' }}">
                    <div class="dg-kpi__label"><i data-lucide="{{ $ico }}" style="width:14px;height:14px"></i> {{ $rot }}</div>
                    <div class="dg-kpi__value">{{ F::numero($n) }}</div>
                </a>
            </div>
        @endforeach
    </div>

    <div class="dg-card mb-3">
        <div class="dg-card__body">
            <div class="d-flex justify-content-between flex-wrap gap-2 mb-2">
                <strong>{{ $pct }}% · {{ $fim }} de {{ $p['total'] }} terminadas @if ($p['canceladas'])<span class="dg-muted small">({{ $p['canceladas'] }} canceladas)</span>@endif</strong>
                <span data-dg-lote-previsao>
                    @if ($p['previsao'])
                        Tempo restante: <strong>{{ F::estimativa($p['segundos_restantes']) }}</strong> · previsão de término: <strong>{{ F::dataHora($p['previsao']) }}</strong>
                        <span class="small dg-muted">({{ $p['base_estimativa'] }}, ~{{ F::estimativa($p['media_segundos']) }} por coleta, {{ $p['limite'] }} ao mesmo tempo)</span>
                    @elseif ($lote->status === ColetaLote::PAUSADO && $p['restantes'])
                        Pausado: {{ F::numero($p['restantes']) }} coleta(s) aguardando.
                    @else
                        Nada pendente.
                    @endif
                </span>
            </div>
            <div class="dg-progress {{ $lote->status === 'concluido' ? 'dg-progress--done' : '' }}" style="height: 12px"><span style="width: {{ $pct }}%"></span></div>
            @if ($p['erro'])
                <div class="small mt-2 dg-muted"><i data-lucide="info" style="width:14px;height:14px"></i> As coletas com erro são reenviadas sozinhas a partir de onde pararam ({{ implode(', ', array_map(fn ($m) => $m >= 60 ? ($m / 60).' h' : $m.' min', app(\App\Services\DadosGerenciais\FilaService::class)->intervalos())) }}). Depois da última tentativa ficam como "falhou".</div>
            @endif
        </div>
    </div>

    <div class="dg-card mb-3">
        <form method="GET" class="dg-filters">
            <div>
                <label class="form-label" for="f-status">Status</label>
                <select id="f-status" name="status" class="form-select" data-dg-autosubmit>
                    <option value="">Todos</option>
                    @foreach (Coleta::STATUS as $k => $v)<option value="{{ $k }}" @selected($status === $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
        </form>
        <div class="table-responsive">
            <table class="table dg-table align-middle">
                <thead><tr><th>#</th><th>{{ $lote->mercado() ? 'Mês' : 'Município' }}</th><th>Status</th><th>Etapa / progresso</th><th class="text-end">Contratações</th><th>Tentativas</th><th>Último sinal</th></tr></thead>
                <tbody>
                @forelse ($coletas as $c)
                    <tr>
                        <td><a href="{{ route('dg.coletas.show', $c) }}" class="dg-row-link">#{{ $c->id }}</a><div class="small dg-muted">fila {{ $c->posicao_fila }}</div></td>
                        <td>
                            @if ($c->mercado())
                                <strong>{{ Coleta::MESES[(int) $c->mes] ?? $c->mes }}/{{ $c->ano }}</strong> <span class="dg-muted small">{{ $c->uf }}</span>
                            @else
                                <a href="{{ route('dg.municipios.show', ['municipio' => $c->codigo_ibge, 'ano' => $c->ano]) }}" class="dg-row-link">{{ $c->municipio->nome ?? $c->codigo_ibge }}</a> <span class="dg-muted small">{{ $c->municipio->uf ?? '' }}</span>
                            @endif
                        </td>
                        <td>@include('dados._partials.status-coleta', ['c' => $c])
                            @if ($c->status === 'erro' && $c->proxima_tentativa_em)<div class="small dg-muted">reenvio em {{ F::dataHora($c->proxima_tentativa_em) }}</div>@endif
                            @if (in_array($c->status, ['erro', 'falhou'], true) && $c->erro_mensagem)<div class="small text-danger" style="max-width:340px">{{ \Illuminate\Support\Str::limit($c->erro_mensagem, 160) }}</div>@endif
                        </td>
                        <td style="min-width: 200px">
                            <div class="small mb-1">{{ $c->status === Coleta::NA_FILA ? 'aguardando vaga na fila' : $c->descricaoCursor() }}</div>
                            <div class="dg-progress {{ $c->status === 'concluida' ? 'dg-progress--done' : (in_array($c->status, ['erro', 'falhou'], true) ? 'dg-progress--error' : '') }}"><span style="width: {{ $c->progresso() }}%"></span></div>
                        </td>
                        <td class="text-end dg-num">{{ F::numero($c->total_contratacoes) }}</td>
                        <td class="small">{{ $c->tentativas ? $c->tentativas.' reenvio(s)' : '—' }}@if ($c->pncp_429)<div class="dg-muted">{{ $c->pncp_429 }}× 429</div>@endif</td>
                        <td class="small dg-muted">{{ F::quando($c->lote_recebido_em ?? $c->iniciada_em) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="dg-muted">Nenhuma coleta {{ $status ? 'com este status' : '' }}.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @include('dados._partials.paginacao', ['paginator' => $coletas])
    </div>

    @if ($execucoes->isNotEmpty())
        <div class="dg-card">
            <div class="dg-card__head"><h2>Registros da fila</h2><small>concorrência e coletas que falharam</small></div>
            <div class="table-responsive">
                <table class="table dg-table mb-0">
                    <tbody>
                    @foreach ($execucoes as $e)
                        <tr>
                            <td><a href="{{ route('dg.execucoes.show', $e) }}">#{{ $e->id }}</a></td>
                            <td>@include('dados._partials.status-execucao', ['status' => $e->status])</td>
                            <td class="small">{{ $e->resumoArray()['texto'] ?? $e->workflow }}</td>
                            <td class="small dg-muted">{{ F::dataHora($e->created_at) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
