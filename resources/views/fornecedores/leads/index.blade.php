@extends('layouts.fornecedores')
@section('title', 'Leads')
@php
    use App\Models\Fornecedores\Lead;
    use App\Services\Fornecedores\Formatador as F;
@endphp

@section('content')
    <div class="fx-page-head">
        <div>
            <div class="fx-eyebrow">Comercial · CRM</div>
            <h1>Leads</h1>
            <p>{{ $instalado && $usuario->isVendedor() ? 'Sua carteira de empresas para contato.' : 'Empresas em prospecção, por etapa, score e responsável.' }}</p>
        </div>
        @if ($instalado)
            <div class="fx-actions">
                <a href="{{ route('forn.leads.kanban', request()->only(['vendedor', 'q', 'uf'])) }}" class="btn btn-outline-gold"><i data-lucide="columns-3"></i> Kanban</a>
                @if ($usuario->vePorTodos())
                    <form method="POST" action="{{ route('forn.leads.distribuir') }}">
                        @csrf
                        @foreach (\App\Services\Fornecedores\ConsultaService::FILTROS_LEAD as $f)
                            @if (request()->filled($f) && $f !== 'vendedor')<input type="hidden" name="{{ $f }}" value="{{ request($f) }}">@endif
                        @endforeach
                        <button class="btn btn-outline-gold" data-fx-confirm="Distribuir os leads abertos SEM responsável{{ request()->hasAny(\App\Services\Fornecedores\ConsultaService::FILTROS_LEAD) ? ' do filtro atual' : '' }} entre os vendedores ativos, em rodízio, por score?"><i data-lucide="shuffle"></i> Distribuir</button>
                    </form>
                    <a href="{{ route('forn.leads.exportar', request()->query()) }}" class="btn btn-outline-gold"><i data-lucide="download"></i> Exportar CSV</a>
                @endif
            </div>
        @endif
    </div>

    @unless ($instalado)
        @include('fornecedores._partials.nao-instalado', ['arquivo' => '004_fase2.sql'])
    @else
        <div class="fx-chips">
            <a href="{{ route('forn.leads.index', request()->except(['etapa', 'page'])) }}" class="fx-chip {{ request('etapa') ? '' : 'is-active' }}">Todas <b>{{ F::numero($porEtapa->except('opt_out')->sum()) }}</b></a>
            @foreach (Lead::ETAPAS as $k => $rotulo)
                <a href="{{ route('forn.leads.index', array_merge(request()->except(['etapa', 'page']), ['etapa' => $k])) }}" class="fx-chip {{ request('etapa') === $k ? 'is-active' : '' }}">{{ $rotulo }} <b>{{ F::numero($porEtapa[$k] ?? 0) }}</b></a>
            @endforeach
        </div>

        <div class="fx-card">
            <form method="GET" class="fx-filters">
                @if (request('etapa'))<input type="hidden" name="etapa" value="{{ request('etapa') }}">@endif
                <div style="flex:2 1 200px">
                    <label class="form-label" for="q">Empresa, CNPJ ou contato</label>
                    <input type="search" id="q" name="q" value="{{ request('q') }}" class="form-control">
                </div>
                @if ($usuario->vePorTodos())
                    <div>
                        <label class="form-label" for="vendedor">Responsável</label>
                        <select id="vendedor" name="vendedor" class="form-select">
                            <option value="">Todos</option>
                            <option value="sem" @selected(request('vendedor') === 'sem')>Sem responsável</option>
                            @foreach ($vendedores as $v)
                                <option value="{{ $v->id }}" @selected((string) request('vendedor') === (string) $v->id)>{{ $v->nome }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div style="flex:0 1 110px">
                    <label class="form-label" for="score_min">Score ≥</label>
                    <input type="number" id="score_min" name="score_min" value="{{ request('score_min') }}" min="0" max="100" class="form-control">
                </div>
                <div style="flex:0 1 90px">
                    <label class="form-label" for="uf">UF</label>
                    <select id="uf" name="uf" class="form-select">
                        <option value="">Todas</option>
                        @foreach (array_keys(\App\Services\Fornecedores\ConsultaService::UFS) as $uf)
                            <option value="{{ $uf }}" @selected(strtoupper((string) request('uf')) === $uf)>{{ $uf }}</option>
                        @endforeach
                    </select>
                </div>
                <div style="flex:1 1 130px">
                    <label class="form-label" for="municipio">Município</label>
                    <input type="search" id="municipio" name="municipio" value="{{ request('municipio') }}" class="form-control">
                </div>
                <div>
                    <label class="form-label" for="telefone">Telefone</label>
                    <select id="telefone" name="telefone" class="form-select">
                        <option value="">Tanto faz</option>
                        <option value="1" @selected(request('telefone') === '1')>Tem telefone</option>
                        <option value="0" @selected(request('telefone') === '0')>Sem telefone</option>
                    </select>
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
                <div>
                    <label class="form-label" for="sem_contato">Sem contato há</label>
                    <select id="sem_contato" name="sem_contato" class="form-select">
                        <option value="">Qualquer</option>
                        @foreach (array_unique([7, $diasSemContato, 30, 60]) as $d)
                            <option value="{{ $d }}" @selected((string) request('sem_contato') === (string) $d)>{{ $d }}+ dias</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-check align-self-end mb-2">
                    <input class="form-check-input" type="checkbox" name="vencida" value="1" id="vencida" @checked(request('vencida') === '1')>
                    <label class="form-check-label small" for="vencida">Próxima ação vencida</label>
                </div>
                <div>
                    <label class="form-label" for="ordem">Ordenar</label>
                    <select id="ordem" name="ordem" class="form-select">
                        <option value="">Maior score</option>
                        <option value="proxima" @selected(request('ordem') === 'proxima')>Próxima ação</option>
                        <option value="contato" @selected(request('ordem') === 'contato')>Sem contato há mais tempo</option>
                        <option value="recentes" @selected(request('ordem') === 'recentes')>Mais recentes</option>
                        <option value="az" @selected(request('ordem') === 'az')>A–Z</option>
                    </select>
                </div>
                <button class="btn btn-ink"><i data-lucide="search"></i> Filtrar</button>
                @if (request()->except('page'))
                    <a href="{{ route('forn.leads.index') }}" class="btn btn-ghost">Limpar</a>
                @endif
            </form>

            @if ($leads->isEmpty())
                <div class="fx-empty">
                    <div class="fx-empty__icon"><i data-lucide="kanban-square"></i></div>
                    <strong>Nenhum lead encontrado</strong>
                    @if ($usuario->vePorTodos())
                        Gere leads a partir da tela <a href="{{ route('forn.empresas.index') }}">Empresas</a>.
                    @else
                        Quando o gestor distribuir leads para você, eles aparecem aqui.
                    @endif
                </div>
            @else
                <form method="POST" id="fx-sel-leads">
                    @csrf
                    @if ($usuario->vePorTodos())
                        <div class="fx-bulk" data-fx-bulk>
                            <span class="small fx-muted"><span data-fx-bulk-count>0</span> selecionado(s)</span>
                            <input type="hidden" name="acao" value="atribuir" data-fx-acao>
                            <select name="vendedor_id" class="form-select form-select-sm" style="width:auto" aria-label="Vendedor">
                                <option value="">Atribuir a…</option>
                                <option value="nenhum">— ninguém —</option>
                                @foreach ($vendedores as $v)<option value="{{ $v->id }}">{{ $v->nome }}</option>@endforeach
                            </select>
                            <button class="btn btn-sm btn-outline-gold" formaction="{{ route('forn.leads.massa') }}" onclick="this.form.querySelector('[data-fx-acao]').value='atribuir'" data-fx-bulk-btn disabled><i data-lucide="user-check"></i> Atribuir</button>
                            <span class="fx-muted">|</span>
                            <select name="etapa" class="form-select form-select-sm" style="width:auto" aria-label="Etapa">
                                <option value="">Mover para…</option>
                                @foreach (Lead::ETAPAS as $k => $r)<option value="{{ $k }}">{{ $r }}</option>@endforeach
                            </select>
                            <select name="motivo" class="form-select form-select-sm" style="width:auto" aria-label="Motivo da perda">
                                <option value="">Motivo (se perdido)</option>
                                @foreach ($motivos as $m)<option value="{{ $m }}">{{ $m }}</option>@endforeach
                            </select>
                            <button class="btn btn-sm btn-outline-gold" formaction="{{ route('forn.leads.massa') }}" onclick="this.form.querySelector('[data-fx-acao]').value='etapa'" data-fx-bulk-btn disabled><i data-lucide="move-right"></i> Mover</button>
                            <span class="fx-muted">|</span>
                            <button class="btn btn-sm btn-ghost" formaction="{{ route('forn.leads.recalcular-score') }}" data-fx-bulk-btn disabled><i data-lucide="refresh-cw"></i> Recalcular score</button>
                        </div>
                    @endif
                    <div class="table-responsive">
                        <table class="table fx-table align-middle">
                            <thead>
                            <tr>
                                @if ($usuario->vePorTodos())<th style="width:36px"><input type="checkbox" class="form-check-input" data-fx-check-all aria-label="Selecionar todos"></th>@endif
                                <th style="width:52px">Score</th><th>Empresa</th><th>Etapa</th>
                                @if ($usuario->vePorTodos())<th>Responsável</th>@endif
                                <th>Telefone</th><th>Local</th><th>Último contato</th><th>Próxima ação</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($leads as $l)
                                @php $vencida = $l->proxima_acao_em && $l->proxima_acao_em->lt(now()); @endphp
                                <tr>
                                    @if ($usuario->vePorTodos())<td><input type="checkbox" class="form-check-input" name="ids[]" value="{{ $l->id }}" data-fx-check aria-label="Selecionar"></td>@endif
                                    <td>@include('fornecedores._partials.score', ['score' => $l->score, 'motivo' => $l->motivo_score])</td>
                                    <td>
                                        <a class="fx-row-link" href="{{ route('forn.leads.show', $l) }}">{{ $l->nome_exibido }}</a>
                                        @include('fornecedores._partials.etiquetas', ['lead' => $l])
                                        <div class="small fx-muted fx-mono">{{ $l->empresa ? $l->empresa->cnpjFormatado() : (\App\Services\Fornecedores\Instalacao::contatos() ? 'sem CNPJ' : ($l->contato_nome ?: '—')) }}</div>
                                        @if ($pc = $l->principal())<div class="small" data-contato-principal><i data-lucide="user" style="width:12px;height:12px"></i> {{ $pc->rotulo() }}</div>@endif
                                    </td>
                                    <td>@include('fornecedores._partials.etapa', ['etapa' => $l->etapa])
                                        @if ($l->etapa === 'perdido' && $l->motivo_perda)<div class="small fx-muted">{{ $l->motivo_perda }}</div>@endif</td>
                                    @if ($usuario->vePorTodos())<td class="small">{{ $l->responsavel->nome ?? '—' }}</td>@endif
                                    <td class="small text-nowrap">
                                        @if ($tel = $l->telefonePrincipalDeContato())
                                            <a href="tel:+55{{ $tel }}" class="text-decoration-none">{{ F::telefone($tel) }}</a>
                                        @else <span class="fx-muted">—</span> @endif
                                    </td>
                                    <td class="small">{{ $l->cidade_exibida ?: '—' }}</td>
                                    <td class="small fx-muted text-nowrap">{{ F::quando($l->ultimo_contato_em, 'nunca') }}</td>
                                    <td class="small text-nowrap {{ $vencida ? 'fx-vencida' : '' }}">{{ F::quando($l->proxima_acao_em) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </form>
            @endif
            @include('fornecedores._partials.paginacao', ['paginator' => $leads])
        </div>
    @endunless
@endsection
