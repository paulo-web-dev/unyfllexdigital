@extends('layouts.fornecedores')
@section('title', 'Minha rota de hoje')
@php
    use App\Services\Fornecedores\Formatador as F;
    use App\Services\Fornecedores\Tempo;
@endphp

@section('content')
    <div class="fx-rota-app">
        <div class="fx-rota-topo">
            <div>
                <div class="fx-eyebrow">{{ Tempo::agora()->locale('pt_BR')->translatedFormat('l, d/m') }}</div>
                <h1 class="fx-rota-titulo">Minha rota</h1>
            </div>
            @if ($instalado && $rota && $liberada)
                <div class="fx-rota-placar" aria-label="Progresso">
                    <strong>{{ $progresso['feitos'] }}</strong><span>/{{ $progresso['meta'] }}</span>
                </div>
            @endif
        </div>

        @unless ($instalado)
            @include('fornecedores._partials.nao-instalado', ['arquivo' => '004_fase2.sql'])
        @else
            @if ($rota && $liberada)
                <div class="fx-progress fx-rota-barra {{ $progresso['pct'] >= 100 ? 'fx-progress--done' : '' }}" role="progressbar" aria-valuenow="{{ $progresso['pct'] }}" aria-valuemin="0" aria-valuemax="100"><span style="width: {{ $progresso['pct'] }}%"></span></div>
                <div class="d-flex justify-content-between small fx-muted mb-3">
                    <span>{{ $progresso['feitos'] }} feita(s) · {{ $progresso['pendentes'] }} na fila · {{ $progresso['pulados'] }} pulada(s)</span>
                    <span>{{ $progresso['pct'] }}% da meta</span>
                </div>
            @endif

            @if (! $rota)
                <div class="fx-card"><div class="fx-empty">
                    <div class="fx-empty__icon"><i data-lucide="calendar-x"></i></div>
                    <strong>Sem rota para hoje</strong>
                    O gestor ainda não gerou a sua rota de ligações. Enquanto isso, veja <a href="{{ route('forn.agenda.index') }}">sua agenda</a> ou <a href="{{ route('forn.leads.index') }}">seus leads</a>.
                </div></div>
            @elseif (! $liberada)
                <div class="fx-card"><div class="fx-empty">
                    <div class="fx-empty__icon"><i data-lucide="hourglass"></i></div>
                    <strong>Rota em revisão</strong>
                    Sua rota de hoje está pronta e aguarda a liberação do gestor.
                </div></div>
            @elseif (! $item)
                <div class="fx-card fx-rota-fim"><div class="fx-empty">
                    <div class="fx-empty__icon"><i data-lucide="party-popper"></i></div>
                    <strong>Rota concluída!</strong>
                    {{ $progresso['feitos'] }} ligação(ões) registrada(s) hoje.
                    @if ($progresso['pulados'] > 0)
                        <form method="POST" action="{{ route('forn.rotas.minha.retomar') }}" class="mt-3">@csrf<button class="btn btn-gold"><i data-lucide="undo-2"></i> Retomar {{ $progresso['pulados'] }} pulada(s)</button></form>
                    @endif
                </div></div>
            @else
                @php $lead = $item->lead; $empresa = $lead->empresa; @endphp
                <article class="fx-card fx-rota-lead">
                    <div class="fx-rota-lead__head">
                        @include('fornecedores._partials.score', ['score' => $lead->score, 'motivo' => $lead->motivo_score])
                        <div style="min-width:0">
                            <h2 class="fx-rota-lead__nome">{{ $empresa->nomeExibicao() }}</h2>
                            <div class="d-flex gap-1 flex-wrap align-items-center">
                                @include('fornecedores._partials.etapa', ['etapa' => $lead->etapa])
                                @include('fornecedores._partials.selos', ['empresa' => $empresa])
                                @if ($item->motivo_inclusao === 'retorno')<span class="fx-badge fx-badge--info fx-badge--plain">Retorno agendado</span>@endif
                            </div>
                        </div>
                    </div>

                    <div class="fx-rota-telefones">
                        @foreach ($empresa->telefonesValidos() as $t)
                            <a class="fx-rota-ligar" href="tel:+55{{ $t }}"><i data-lucide="phone-call"></i><span>{{ F::telefone($t) }}</span></a>
                        @endforeach
                    </div>

                    <dl class="fx-rota-info">
                        <div><dt>Último contato</dt><dd>{{ $ultimo ? F::quando($ultimo->created_at).' · '.$ultimo->resultadoLabel() : 'Primeiro contato' }}</dd></div>
                        @if ($lead->proxima_acao_em)<div><dt>Retorno combinado</dt><dd class="{{ $lead->proxima_acao_em->lt(now()) ? 'fx-vencida' : '' }}">{{ F::quando($lead->proxima_acao_em) }}</dd></div>@endif
                        <div><dt>Licitações</dt><dd>{{ $participacoes['total'] }} participação(ões) · {{ $participacoes['venceu'] }} venceu · {{ $participacoes['perdeu'] }} perdeu</dd></div>
                        <div><dt>Local</dt><dd>{{ $empresa->municipio ? $empresa->municipio.'/'.$empresa->uf : ($empresa->uf ?: '—') }}@if ($empresa->cnae_descricao) · {{ \Illuminate\Support\Str::limit($empresa->cnae_descricao, 60) }}@endif</dd></div>
                    </dl>
                    @if ($ultimo && $ultimo->descricao)
                        <div class="fx-rota-nota"><i data-lucide="quote"></i> {{ \Illuminate\Support\Str::limit($ultimo->descricao, 220) }}</div>
                    @endif
                    <a href="{{ route('forn.leads.show', $lead) }}" class="small">Abrir ficha completa ›</a>
                </article>

                <div class="fx-card mt-3">
                    <div class="fx-card__body">
                        @include('fornecedores._partials.registro-contato', [
                            'action' => route('forn.rotas.minha.resultado', $item),
                            'empresa' => $empresa,
                            'botao' => 'Registrar e ir para o próximo',
                            'compacto' => true,
                        ])
                        <form method="POST" action="{{ route('forn.rotas.minha.pular', $item) }}" class="mt-2">
                            @csrf
                            <button class="btn btn-ghost w-100"><i data-lucide="skip-forward"></i> Pular este lead</button>
                        </form>
                    </div>
                </div>

                @if ($proximos->isNotEmpty())
                    <div class="fx-card mt-3">
                        <div class="fx-card__head"><h2>Próximos</h2><small>{{ $progresso['pendentes'] - 1 }} na fila</small></div>
                        <ul class="list-unstyled m-0">
                            @foreach ($proximos as $p)
                                <li class="d-flex align-items-center gap-2 px-3 py-2 border-bottom">
                                    @include('fornecedores._partials.score', ['score' => $p->lead->score])
                                    <span class="text-truncate">{{ $p->lead->empresa->nomeExibicao() }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            @endif
        @endunless
    </div>
@endsection
