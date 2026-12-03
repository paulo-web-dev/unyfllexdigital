@extends('layouts.fornecedores')
@section('title', 'Kanban')
@php
    use App\Models\Fornecedores\Lead;
    use App\Services\Fornecedores\Formatador as F;
@endphp

@section('content')
    <div class="fx-page-head">
        <div>
            <div class="fx-eyebrow"><a href="{{ route('forn.leads.index') }}" class="text-decoration-none">Leads</a> · Kanban</div>
            <h1>Funil comercial</h1>
            <p>Arraste o card para mudar a etapa. Cada mudança fica registrada na timeline do lead.</p>
        </div>
        <div class="fx-actions">
            <a href="{{ route('forn.leads.index', request()->query()) }}" class="btn btn-outline-gold"><i data-lucide="list"></i> Lista</a>
        </div>
    </div>

    @unless ($instalado)
        @include('fornecedores._partials.nao-instalado', ['arquivo' => '004_fase2.sql'])
    @else
        <form method="GET" class="fx-card fx-filters mb-3" style="border-radius:var(--forn-radius)">
            <div style="flex:2 1 200px">
                <label class="form-label" for="q">Empresa, CNPJ ou contato</label>
                <input type="search" id="q" name="q" value="{{ request('q') }}" class="form-control">
            </div>
            @if ($usuario->vePorTodos())
                <div>
                    <label class="form-label" for="vendedor">Responsável</label>
                    <select id="vendedor" name="vendedor" class="form-select" data-fx-autosubmit>
                        <option value="">Todos</option>
                        <option value="sem" @selected(request('vendedor') === 'sem')>Sem responsável</option>
                        @foreach ($vendedores as $v)<option value="{{ $v->id }}" @selected((string) request('vendedor') === (string) $v->id)>{{ $v->nome }}</option>@endforeach
                    </select>
                </div>
            @endif
            <div style="flex:0 1 110px">
                <label class="form-label" for="score_min">Score ≥</label>
                <input type="number" id="score_min" name="score_min" value="{{ request('score_min') }}" min="0" max="100" class="form-control">
            </div>
            @if (! empty($etiquetas) && $etiquetas->isNotEmpty())
                <div>
                    <label class="form-label" for="etiqueta">Etiqueta</label>
                    <select id="etiqueta" name="etiqueta" class="form-select">
                        <option value="">Todas</option>
                        @foreach ($etiquetas as $et)<option value="{{ $et }}" @selected(request('etiqueta') === $et)>{{ $et }}</option>@endforeach
                    </select>
                </div>
            @endif
            @if (\App\Services\Fornecedores\Instalacao::lp())
                <div>
                    <label class="form-label" for="origem">Origem</label>
                    <select id="origem" name="origem" class="form-select">
                        <option value="">Todas</option>
                        @foreach (\App\Models\Fornecedores\Lead::ORIGENS as $k => $r)<option value="{{ $k }}" @selected(request('origem') === $k)>{{ $r }}</option>@endforeach
                    </select>
                </div>
            @endif
            <button class="btn btn-ink"><i data-lucide="search"></i> Filtrar</button>
        </form>

        <div class="fx-kanban" data-fx-kanban data-url="{{ route('forn.leads.etapa', ['lead' => '__ID__']) }}" data-admin="{{ $usuario->isAdmin() ? 1 : 0 }}" data-gestao="{{ $usuario->vePorTodos() ? 1 : 0 }}">
            @foreach (Lead::ETAPAS as $etapa => $rotulo)
                <section class="fx-kcol fx-kcol--{{ $etapa }}" aria-label="{{ $rotulo }}">
                    <header class="fx-kcol__head">
                        @include('fornecedores._partials.etapa', ['etapa' => $etapa])
                        <span class="fx-kcol__count" data-fx-count="{{ $etapa }}">{{ F::numero($totais[$etapa]) }}</span>
                    </header>
                    <div class="fx-kcol__body" data-fx-coluna="{{ $etapa }}">
                        @foreach ($colunas[$etapa] as $l)
                            <article class="fx-kcard" data-id="{{ $l->id }}" data-etapa="{{ $etapa }}">
                                <div class="d-flex gap-2 align-items-start">
                                    @include('fornecedores._partials.score', ['score' => $l->score, 'motivo' => $l->motivo_score])
                                    <div style="min-width:0">
                                        <a href="{{ route('forn.leads.show', $l) }}" class="fx-kcard__nome">{{ $l->nome_exibido }}</a>
                                        <div class="fx-kcard__meta">
                                            @include('fornecedores._partials.etiquetas', ['lead' => $l])
                                            {{ $l->cidade_exibida }}
                                        </div>
                                        @if ($pc = $l->principal())<div class="fx-kcard__meta" data-contato-principal><i data-lucide="user" style="width:12px;height:12px"></i> {{ $pc->rotulo() }}</div>@endif
                                    </div>
                                </div>
                                <div class="fx-kcard__rodape">
                                    <span>@if ($t = $l->telefonePrincipalDeContato())<i data-lucide="phone" style="width:12px;height:12px"></i> {{ F::telefone($t) }}@else <span class="fx-muted">sem telefone</span>@endif</span>
                                    @if ($l->proxima_acao_em)<span class="{{ $l->proxima_acao_em->lt(now()) ? 'fx-vencida' : '' }}" title="Próxima ação">{{ F::quando($l->proxima_acao_em) }}</span>@endif
                                    @if ($usuario->vePorTodos())<span class="fx-kcard__resp" title="{{ $l->responsavel->nome ?? 'Sem responsável' }}">{{ $l->responsavel ? mb_strtoupper(mb_substr($l->responsavel->nome, 0, 2)) : '—' }}</span>@endif
                                </div>
                            </article>
                        @endforeach
                        @if ($totais[$etapa] > $colunas[$etapa]->count())
                            <a class="fx-kcol__mais" href="{{ route('forn.leads.index', array_merge(request()->query(), ['etapa' => $etapa])) }}">+ {{ F::numero($totais[$etapa] - $colunas[$etapa]->count()) }} na lista ›</a>
                        @endif
                    </div>
                </section>
            @endforeach
        </div>

        {{-- Modal: motivo da perda --}}
        <div class="modal fade" id="fx-modal-perdido" tabindex="-1" aria-labelledby="fx-mp-t" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
                <div class="modal-header"><h5 class="modal-title" id="fx-mp-t">Por que o lead foi perdido?</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button></div>
                <div class="modal-body">
                    <label class="form-label" for="fx-mp-motivo">Motivo</label>
                    <select id="fx-mp-motivo" class="form-select">
                        @foreach ($motivos as $m)<option value="{{ $m }}">{{ $m }}</option>@endforeach
                    </select>
                    <input id="fx-mp-outro" class="form-control mt-2" placeholder="Detalhe (opcional)" maxlength="200">
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-ghost" data-bs-dismiss="modal">Cancelar</button><button type="button" class="btn btn-gold" data-fx-confirmar>Marcar como perdido</button></div>
            </div></div>
        </div>
        {{-- Modal: confirmação de opt-out --}}
        <div class="modal fade" id="fx-modal-optout" tabindex="-1" aria-labelledby="fx-mo-t" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
                <div class="modal-header"><h5 class="modal-title" id="fx-mo-t">Confirmar opt-out</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button></div>
                <div class="modal-body">A empresa pediu para não ser contatada? O lead sai de rotas, distribuição e exportação, e <strong>só um administrador</strong> pode tirá-lo desta etapa.</div>
                <div class="modal-footer"><button type="button" class="btn btn-ghost" data-bs-dismiss="modal">Cancelar</button><button type="button" class="btn btn-ink" data-fx-confirmar>Confirmar opt-out</button></div>
            </div></div>
        </div>
        <div class="fx-toast" data-fx-toast role="status" aria-live="polite" hidden></div>
    @endunless
@endsection

@if ($instalado)
    @push('scripts')
        <script src="https://cdnjs.cloudflare.com/ajax/libs/Sortable/1.15.2/Sortable.min.js"></script>
        <script src="{{ asset('js/fornecedores/kanban.js') }}"></script>
    @endpush
@endif
