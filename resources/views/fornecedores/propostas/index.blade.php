@extends('layouts.fornecedores')
@section('title', 'Propostas')
@php
    use App\Models\Fornecedores\Proposta;
    use App\Services\Fornecedores\Formatador as F;
@endphp

@section('content')
    <div class="fx-page-head">
        <div>
            <div class="fx-eyebrow">Comercial · Imersão Seja Fornecedor</div>
            <h1>Propostas</h1>
            <p>Gere, envie e acompanhe as propostas da imersão. O link mostra quando o cliente abriu.</p>
        </div>
        @if ($instalado)
            <div class="fx-actions">
                <a href="{{ route('forn.propostas.create') }}" class="btn btn-gold"><i data-lucide="file-plus-2"></i> Nova proposta</a>
            </div>
        @endif
    </div>

    @unless ($instalado)
        @include('fornecedores._partials.nao-instalado', ['arquivo' => '008_propostas.sql'])
    @else
        <form method="GET" class="fx-filters mb-3">
            <div style="flex:2 1 200px">
                <label class="form-label" for="q">Número, empresa, CNPJ ou contato</label>
                <input type="search" id="q" name="q" value="{{ request('q') }}" class="form-control">
            </div>
            <div>
                <label class="form-label" for="status">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">Todos</option>
                    @foreach (Proposta::STATUS as $k => $rot)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $rot }}</option>@endforeach
                </select>
            </div>
            @if ($usuario->vePorTodos())
                <div>
                    <label class="form-label" for="vendedor">Vendedor</label>
                    <select id="vendedor" name="vendedor" class="form-select">
                        <option value="">Todos</option>
                        @foreach ($vendedores as $v)<option value="{{ $v->id }}" @selected((string) request('vendedor') === (string) $v->id)>{{ $v->nome }}</option>@endforeach
                    </select>
                </div>
            @endif
            <div>
                <label class="form-label" for="de">Emitidas de</label>
                <input type="date" id="de" name="de" value="{{ request('de') }}" class="form-control">
            </div>
            <div>
                <label class="form-label" for="ate">até</label>
                <input type="date" id="ate" name="ate" value="{{ request('ate') }}" class="form-control">
            </div>
            <div class="d-flex gap-2 align-items-end">
                <button class="btn btn-gold"><i data-lucide="search"></i> Filtrar</button>
                @if (request()->hasAny(['q', 'status', 'vendedor', 'de', 'ate']))<a href="{{ route('forn.propostas.index') }}" class="btn btn-ghost">Limpar</a>@endif
            </div>
        </form>

        @include('fornecedores._partials.propostas-metricas', ['m' => $m])
        @if (! empty($pagamentosMetricas))
            @include('fornecedores._partials.pagamentos-metricas', ['pm' => $pagamentosMetricas])
        @endif

        <div class="fx-card fx-card--flush">
            <div class="fx-card__head"><h2><i data-lucide="files" style="width:17px;height:17px"></i> Propostas</h2><small>{{ F::numero($propostas->total()) }} no filtro</small></div>
            @if ($propostas->isEmpty())
                <div class="fx-empty"><div class="fx-empty__icon"><i data-lucide="file-text"></i></div><strong>Nenhuma proposta</strong>Gere a primeira em "Nova proposta" ou pelo botão "Gerar proposta" na ficha do lead.</div>
            @else
                <div class="table-responsive">
                    <table class="table fx-table align-middle mb-0">
                        <thead><tr>
                            <th>Número</th><th>Lead</th><th>Status</th>@if ($usuario->vePorTodos())<th>Consultor</th>@endif
                            <th class="text-end">Part.</th><th class="text-end">Valor final</th><th>Validade</th><th>Visualizações</th>
                        </tr></thead>
                        <tbody>
                        @foreach ($propostas as $p)
                            <tr>
                                <td class="text-nowrap"><a class="fx-row-link fx-mono" href="{{ route('forn.propostas.show', $p) }}">{{ $p->numero ?: 'rascunho #'.$p->id }}</a>
                                    <div class="small fx-muted">{{ F::quando($p->emitida_em ?? $p->created_at) }}</div></td>
                                <td><a href="{{ route('forn.leads.show', $p->lead_id) }}" class="text-decoration-none fw-semibold">{{ $p->lead->nome_exibido ?? '—' }}</a>
                                    @if ($p->contato_ac)<div class="small fx-muted">A/C {{ $p->contato_ac }}</div>@endif</td>
                                <td>@include('fornecedores._partials.status-proposta', ['status' => $p->status])
                                    @if ($p->desconto_percentual > 0)<div class="small fx-muted">{{ \App\Services\Fornecedores\PropostaService::pct($p->desconto_percentual) }} de desconto</div>@endif</td>
                                @if ($usuario->vePorTodos())<td class="small">{{ $p->consultor->nome ?? '—' }}</td>@endif
                                <td class="text-end">{{ $p->participantes }}</td>
                                <td class="text-end text-nowrap">{{ F::moeda($p->status === 'paga' ? $p->valor_pago : $p->valor_final) }}@if ($p->status === 'paga')<div class="small fx-muted">pago</div>@endif</td>
                                <td class="small text-nowrap {{ in_array($p->status, Proposta::EXPIRAVEIS, true) && $p->venceu() ? 'fx-vencida' : '' }}">{{ F::data($p->validade) }}</td>
                                <td class="small text-nowrap">@if ($p->visualizacoes)aberta {{ $p->visualizacoes }}x<div class="fx-muted">última {{ F::quando($p->ultima_visualizacao_em) }}</div>@else<span class="fx-muted">—</span>@endif</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="p-3">@include('fornecedores._partials.paginacao', ['paginator' => $propostas])</div>
            @endif
        </div>
    @endunless
@endsection
