@extends('layouts.dados')
@section('title', $fornecedor->razao_social ?: 'Fornecedor')
@php
    use App\Services\DadosGerenciais\Formatador as F;
    use App\Models\DadosGerenciais\Valor;
@endphp

@section('content')
    <div class="dg-page-head">
        <div>
            <div class="dg-eyebrow"><a href="{{ route('dg.fornecedores.index') }}">Fornecedores</a></div>
            <h1>
                {{ $fornecedor->razao_social ?: 'CNPJ sem nome' }}
                @if ($unyflex)<span class="dg-unyflex align-middle">Unyflex</span>@endif
                @if ($fornecedor->marcado_concorrente)<span class="dg-badge dg-badge--warning align-middle">concorrente</span>@endif
            </h1>
            <p class="dg-mono">{{ F::cnpj($fornecedor->cnpj) }} @if ($fornecedor->porte)· {{ $fornecedor->porte }}@endif @if ($fornecedor->natureza_juridica)· {{ $fornecedor->natureza_juridica }}@endif</p>
        </div>
        <div class="dg-actions">
            <form method="GET" class="m-0">
                <select name="ano" class="form-select form-select-sm" data-dg-autosubmit aria-label="Ano">
                    <option value="">Todos os anos</option>
                    @foreach ($anos as $a)<option value="{{ $a }}" @selected($ano === $a)>{{ $a }}</option>@endforeach
                </select>
            </form>
            @if ($dgUsuario->podeEditar() && ! $unyflex)
                <form method="POST" action="{{ route('dg.fornecedores.concorrente', $fornecedor) }}" class="m-0">@csrf
                    <button class="btn btn-outline-green" type="submit"><i data-lucide="swords"></i> {{ $fornecedor->marcado_concorrente ? 'Desmarcar concorrente' : 'Marcar como concorrente' }}</button>
                </form>
            @endif
        </div>
    </div>

    @php
        $totalGeral = (float) $municipios->sum('total');
        $totalCap = (float) $municipios->sum('capacitacao');
    @endphp
    <div class="row g-3 mb-3">
        <div class="col-sm-4"><div class="dg-card dg-kpi"><div class="dg-kpi__label">Valor contratado</div><div class="dg-kpi__value" title="{{ F::moeda($totalGeral) }}">{{ F::moedaCurta($totalGeral) }}</div><div class="dg-kpi__hint">{{ $ano ? 'em '.$ano : 'todos os anos coletados' }}</div></div></div>
        <div class="col-sm-4"><div class="dg-card dg-kpi"><div class="dg-kpi__label">Em capacitação</div><div class="dg-kpi__value" title="{{ F::moeda($totalCap) }}">{{ F::moedaCurta($totalCap) }}</div></div></div>
        <div class="col-sm-4"><div class="dg-card dg-kpi"><div class="dg-kpi__label">Municípios atendidos</div><div class="dg-kpi__value">{{ F::numero($municipios->pluck('codigo_ibge')->unique()->count()) }}</div></div></div>
    </div>

    <div class="row g-3">
        <div class="col-xl-5">
            <div class="dg-card">
                <div class="dg-card__head"><h2>Municípios atendidos</h2></div>
                @if ($municipios->isEmpty())
                    <div class="dg-card__body dg-muted">Nenhum valor neste recorte.</div>
                @else
                    <div class="table-responsive">
                        <table class="table dg-table align-middle mb-0">
                            <thead><tr><th>Município</th><th>Ano</th><th class="text-end">Capacitação</th><th class="text-end">Total</th></tr></thead>
                            <tbody>
                            @foreach ($municipios as $m)
                                <tr>
                                    <td><a href="{{ route('dg.municipios.show', ['municipio' => $m->codigo_ibge, 'ano' => $m->ano, 'aba' => 'concorrentes']) }}" class="dg-row-link">{{ $m->nome }}</a> <span class="small dg-muted">{{ $m->uf }}</span> @if ($m->cliente)<span class="dg-badge dg-badge--brand">cliente</span>@endif</td>
                                    <td>{{ $m->ano }}</td>
                                    <td class="text-end dg-num">{{ F::moeda($m->capacitacao) }}</td>
                                    <td class="text-end dg-num">{{ F::moeda($m->total) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
        <div class="col-xl-7">
            <div class="dg-card">
                <div class="dg-card__head"><h2>Contratações e contratos</h2></div>
                @if ($registros->isEmpty())
                    <div class="dg-card__body dg-muted">Nenhum registro.</div>
                @else
                    <div class="table-responsive">
                        <table class="table dg-table align-middle">
                            <thead><tr><th>Data</th><th>Município</th><th>Objeto</th><th>Categoria</th><th class="text-end">Valor</th></tr></thead>
                            <tbody>
                            @foreach ($registros as $r)
                                <tr>
                                    <td class="small text-nowrap">{{ F::data($r->data_ref) }}</td>
                                    <td class="small">{{ $r->municipio_nome }} <span class="dg-muted">{{ $r->municipio_uf }}</span></td>
                                    <td class="small" style="min-width: 240px">
                                        <a href="{{ $r->origem_tipo === 'contratacao' ? route('dg.contratacoes.show', $r->origem_id) : route('dg.contratos.show', $r->origem_id) }}" class="dg-row-link"><span class="dg-clamp">{{ $r->objeto ?: '(sem objeto)' }}</span></a>
                                    </td>
                                    <td><span class="dg-badge dg-badge--{{ ['capacitacao' => 'brand', 'consultoria' => 'info'][$r->categoria] ?? 'neutral' }}">{{ config('dados_gerenciais.categorias.'.$r->categoria) }}</span></td>
                                    <td class="text-end dg-num {{ $r->fonte_valor === 'estimado' ? 'text-decoration-line-through dg-muted' : '' }}" title="{{ Valor::FONTES[$r->fonte_valor] ?? '' }}">{{ F::moeda($r->valor) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                @include('dados._partials.paginacao', ['paginator' => $registros])
            </div>
        </div>
    </div>
@endsection
