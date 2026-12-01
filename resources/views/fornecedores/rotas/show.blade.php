@extends('layouts.fornecedores')
@section('title', 'Rota de '.$rota->vendedor->nome)
@php
    use App\Services\Fornecedores\Formatador as F;
    $editavel = $rota->status !== 'concluida';
    $motivos = ['lp' => ['gold', 'Pré-inscrição LP'], 'retorno' => ['info', 'Retorno'], 'score' => ['gold', 'Score'], 'antigo' => ['neutral', 'Sem contato'], 'manual' => ['neutral', 'Manual']];
@endphp

@section('content')
    <div class="fx-page-head">
        <div>
            <div class="fx-eyebrow"><a href="{{ route('forn.rotas.index', ['data' => $rota->data->format('Y-m-d')]) }}" class="text-decoration-none">Rotas</a> · {{ F::data($rota->data) }}</div>
            <h1>Rota de {{ $rota->vendedor->nome }}</h1>
            <p>{{ $progresso['total'] }} lead(s) · meta {{ $rota->meta_ligacoes }} · {{ $progresso['feitos'] }} feito(s) · <span class="fx-badge fx-badge--{{ ['rascunho' => 'warning', 'aberta' => 'info', 'concluida' => 'success'][$rota->status] }}">{{ $rota->statusLabel() }}</span></p>
        </div>
        <div class="fx-actions">
            @if ($rota->status === 'rascunho')
                <form method="POST" action="{{ route('forn.rotas.liberar', $rota) }}">@csrf<button class="btn btn-gold"><i data-lucide="send"></i> Liberar para {{ strtok($rota->vendedor->nome, ' ') }}</button></form>
            @endif
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="fx-card">
                <div class="fx-card__head"><h2>Ordem de ligação</h2>@if ($editavel)<small>arraste para reordenar</small>@endif</div>
                @if ($rota->itensEmOrdem->isEmpty())
                    <div class="fx-empty"><div class="fx-empty__icon"><i data-lucide="phone-off"></i></div><strong>Rota vazia</strong>A carteira não tem leads com telefone válido em etapa aberta. Adicione manualmente ao lado.</div>
                @else
                    <ol class="fx-rota-lista" data-fx-rota-ordem="{{ $editavel ? route('forn.rotas.ordem', $rota) : '' }}">
                        @foreach ($rota->itensEmOrdem as $i)
                            <li class="fx-rota-item fx-rota-item--{{ $i->status }}" data-id="{{ $i->id }}">
                                @if ($editavel && $i->status === 'pendente')<span class="fx-rota-alca" title="Arrastar"><i data-lucide="grip-vertical"></i></span>@else<span class="fx-rota-alca"></span>@endif
                                @include('fornecedores._partials.score', ['score' => $i->lead->score, 'motivo' => $i->lead->motivo_score])
                                <div class="flex-grow-1" style="min-width:0">
                                    <a class="fw-semibold text-decoration-none" href="{{ route('forn.leads.show', $i->lead) }}">{{ $i->lead->nome_exibido }}</a>
                                    @include('fornecedores._partials.etiquetas', ['lead' => $i->lead])
                                    <div class="small fx-muted">{{ F::telefone($i->lead->telefonePrincipalDeContato()) }} · @include('fornecedores._partials.etapa', ['etapa' => $i->lead->etapa])
                                        @if ($i->lead->proxima_acao_em) · retorno {{ F::quando($i->lead->proxima_acao_em) }}@endif</div>
                                </div>
                                <span class="fx-badge fx-badge--{{ $motivos[$i->motivo_inclusao][0] ?? 'neutral' }} fx-badge--plain">{{ $motivos[$i->motivo_inclusao][1] ?? '—' }}</span>
                                @if ($i->status === 'pendente')
                                    @if ($editavel)
                                        <form method="POST" action="{{ route('forn.rotas.itens.destroy', [$rota, $i]) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-ghost" title="Remover da rota" aria-label="Remover"><i data-lucide="x"></i></button></form>
                                    @endif
                                @else
                                    <span class="fx-badge fx-badge--{{ $i->status === 'feito' ? 'success' : 'warning' }}">{{ $i->status === 'feito' ? ($i->atividade?->resultadoLabel() ?? 'Feito') : 'Pulado' }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                @endif
            </div>
        </div>
        <div class="col-lg-4">
            @if ($editavel)
                <div class="fx-card">
                    <div class="fx-card__head"><h2>Adicionar lead</h2></div>
                    <div class="fx-card__body">
                        @if ($candidatos->isEmpty())
                            <p class="fx-muted mb-0">Nenhum outro lead ligável na carteira de {{ $rota->vendedor->nome }}.</p>
                        @else
                            <form method="POST" action="{{ route('forn.rotas.itens.store', $rota) }}">
                                @csrf
                                <label class="form-label small" for="lead_id">Lead da carteira (por score)</label>
                                <select id="lead_id" name="lead_id" class="form-select mb-2">
                                    @foreach ($candidatos as $c)<option value="{{ $c->id }}">{{ $c->score }} · {{ $c->nome_exibido }}</option>@endforeach
                                </select>
                                <button class="btn btn-ink w-100"><i data-lucide="plus"></i> Adicionar ao fim</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection

@if ($editavel)
    @push('scripts')
        <script src="https://cdnjs.cloudflare.com/ajax/libs/Sortable/1.15.2/Sortable.min.js"></script>
        <script>
            (function () {
                var lista = document.querySelector('[data-fx-rota-ordem]');
                if (!lista || !window.Sortable || !lista.getAttribute('data-fx-rota-ordem')) return;
                var csrf = document.querySelector('meta[name="csrf-token"]').content;
                new Sortable(lista, {
                    handle: '.fx-rota-alca', draggable: '.fx-rota-item--pendente', animation: 150, ghostClass: 'is-fantasma',
                    onEnd: function () {
                        var ids = Array.prototype.map.call(lista.querySelectorAll('.fx-rota-item'), function (li) { return li.getAttribute('data-id'); });
                        fetch(lista.getAttribute('data-fx-rota-ordem'), {
                            method: 'POST', credentials: 'same-origin',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                            body: JSON.stringify({ ids: ids })
                        });
                    }
                });
            })();
        </script>
    @endpush
@endif
