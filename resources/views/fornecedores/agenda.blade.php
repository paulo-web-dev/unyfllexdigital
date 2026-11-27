@extends('layouts.fornecedores')
@section('title', 'Agenda')
@php
    use App\Services\Fornecedores\Formatador as F;
    use App\Services\Fornecedores\Tempo;
@endphp

@section('content')
    <div class="fx-page-head">
        <div>
            <div class="fx-eyebrow">{{ Tempo::agora()->locale('pt_BR')->translatedFormat('l, d \d\e F') }}</div>
            <h1>Agenda</h1>
            <p>Retornos combinados nas ligações e tarefas dos leads.</p>
        </div>
        @if ($instalado && $usuario->vePorTodos())
            <form method="GET" class="fx-actions">
                <select name="vendedor" class="form-select" data-fx-autosubmit aria-label="Vendedor">
                    <option value="">Todos os vendedores</option>
                    @foreach ($vendedores as $v)<option value="{{ $v->id }}" @selected((string) request('vendedor') === (string) $v->id)>{{ $v->nome }}</option>@endforeach
                </select>
            </form>
        @endif
    </div>

    @unless ($instalado)
        @include('fornecedores._partials.nao-instalado', ['arquivo' => '004_fase2.sql'])
    @else
        @php
            $secoes = [
                ['Atrasados', 'alarm-clock-off', $atrasados, 'danger', 'Nenhum retorno atrasado.'],
                ['Hoje', 'calendar-check', $hoje, 'gold', 'Nada mais agendado para hoje.'],
                ['Próximos 7 dias', 'calendar-range', $proximos, 'neutral', 'Nada agendado para os próximos dias.'],
            ];
        @endphp
        <div class="row g-3">
            @foreach ($secoes as [$titulo, $icone, $itens, $cor, $vazio])
                <div class="col-lg-4">
                    <div class="fx-card h-100 fx-agenda fx-agenda--{{ $cor }}">
                        <div class="fx-card__head">
                            <h2><i data-lucide="{{ $icone }}" style="width:17px;height:17px"></i> {{ $titulo }}</h2>
                            <span class="fx-badge fx-badge--{{ $cor === 'gold' ? 'gold' : $cor }} fx-badge--plain">{{ $itens->count() }}</span>
                        </div>
                        @if ($itens->isEmpty())
                            <div class="fx-empty py-4"><span class="small">{{ $vazio }}</span></div>
                        @else
                            <ul class="fx-tl">
                                @foreach ($itens as $t)
                                    <li class="fx-tl__item">
                                        <span class="fx-tl__icon fx-tl__icon--tarefa"><i data-lucide="calendar-clock"></i></span>
                                        <div>
                                            <div class="d-flex justify-content-between gap-2">
                                                <strong class="{{ $titulo === 'Atrasados' ? 'fx-vencida' : '' }}">{{ F::quando($t->agendado_para) }}</strong>
                                                <form method="POST" action="{{ route('forn.atividades.concluir', $t) }}">@csrf<button class="btn btn-sm btn-ghost" title="Concluir" aria-label="Concluir"><i data-lucide="check"></i></button></form>
                                            </div>
                                            <a href="{{ route('forn.leads.show', $t->lead) }}" class="fw-semibold text-decoration-none">{{ $t->lead->empresa->nomeExibicao() }}</a>
                                            @if ($tel = $t->lead->empresa->telefonePrincipal())
                                                · <a href="tel:+55{{ $tel }}" class="small">{{ F::telefone($tel) }}</a>
                                            @endif
                                            @if ($t->descricao)<div class="fx-tl__texto small">{{ \Illuminate\Support\Str::limit($t->descricao, 160) }}</div>@endif
                                            @if ($usuario->vePorTodos())<div class="fx-tl__meta">{{ $t->usuario->nome ?? '—' }}</div>@endif
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endunless
@endsection
