@extends('layouts.dados')
@section('title', 'Fornecedores')
@php use App\Services\DadosGerenciais\Formatador as F; @endphp

@section('content')
    <div class="dg-page-head">
        <div>
            <div class="dg-eyebrow">Análise</div>
            <h1>Fornecedores</h1>
            <p>Ranking por valor <strong>contratado</strong> nos municípios coletados. Pessoas físicas não são identificadas (LGPD).</p>
        </div>
    </div>

    @unless ($instalado)
        @include('dados._partials.nao-instalado', ['arquivo' => '002_fase1.sql'])
    @else
        <div class="dg-card">
            <form method="GET" class="dg-filters">
                <div style="flex:1 1 220px">
                    <label class="form-label" for="busca">Buscar</label>
                    <input type="search" id="busca" name="busca" value="{{ $f['busca'] ?? '' }}" class="form-control" placeholder="Razão social ou CNPJ">
                </div>
                <div>
                    <label class="form-label" for="ano">Ano</label>
                    <select id="ano" name="ano" class="form-select" data-dg-autosubmit>
                        <option value="">Todos</option>
                        @foreach ($anos as $a)<option value="{{ $a }}" @selected((string) ($f['ano'] ?? '') === (string) $a)>{{ $a }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="uf">UF</label>
                    <select id="uf" name="uf" class="form-select" data-dg-autosubmit>
                        <option value="">Todas</option>
                        @foreach (config('dados_gerenciais.ufs') as $uf)<option value="{{ $uf }}" @selected(($f['uf'] ?? '') === $uf)>{{ $uf }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="categoria">Categoria</label>
                    <select id="categoria" name="categoria" class="form-select" data-dg-autosubmit>
                        @foreach (config('dados_gerenciais.categorias') as $k => $v)<option value="{{ $k }}" @selected($f['categoria'] === $k)>{{ $v }}</option>@endforeach
                        <option value="todas" @selected($f['categoria'] === 'todas')>Todas</option>
                    </select>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="clientes" value="1" id="clientes" @checked(! empty($f['clientes'])) data-dg-autosubmit>
                    <label class="form-check-label small" for="clientes">Só municípios clientes</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="concorrentes" value="1" id="concorrentes" @checked(! empty($f['concorrentes'])) data-dg-autosubmit>
                    <label class="form-check-label small" for="concorrentes">Só marcados como concorrente</label>
                </div>
                <button class="btn btn-ink"><i data-lucide="search"></i> Filtrar</button>
            </form>

            @if ($ranking->isEmpty())
                <div class="dg-empty"><div class="dg-empty__icon"><i data-lucide="building-2"></i></div><strong>Nenhum fornecedor neste recorte</strong></div>
            @else
                <div class="table-responsive">
                    <table class="table dg-table align-middle">
                        <thead><tr><th>#</th><th>Fornecedor</th><th>Porte</th><th class="text-end">Municípios</th><th class="text-end">Registros</th><th class="text-end">Valor contratado</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($ranking as $r)
                            <tr class="{{ $r->is_unyflex ? 'is-unyflex' : '' }}">
                                <td class="dg-muted">{{ $ranking->firstItem() + $loop->index }}</td>
                                <td>
                                    @if ($r->is_unyflex)<span class="dg-unyflex">Unyflex</span>@endif
                                    <a href="{{ route('dg.fornecedores.show', array_filter(['fornecedor' => $r->id, 'ano' => $f['ano'] ?? null])) }}" class="dg-row-link">{{ $r->razao_social ?: 'CNPJ sem nome' }}</a>
                                    @if ($r->marcado_concorrente)<span class="dg-badge dg-badge--warning ms-1">concorrente</span>@endif
                                    <div class="small dg-muted dg-mono">{{ F::cnpj($r->cnpj) }}</div>
                                </td>
                                <td class="small">{{ $r->porte ?: '—' }}</td>
                                <td class="text-end dg-num">{{ F::numero($r->municipios) }}</td>
                                <td class="text-end dg-num">{{ F::numero($r->qtd) }}</td>
                                <td class="text-end dg-num">{{ F::moeda($r->total) }}</td>
                                <td class="text-end">
                                    @if ($dgUsuario->podeEditar() && ! $r->is_unyflex)
                                        <form method="POST" action="{{ route('dg.fornecedores.concorrente', $r->id) }}" class="d-inline">@csrf
                                            <button class="btn btn-xs btn-outline-green" type="submit">{{ $r->marcado_concorrente ? 'Desmarcar' : 'Concorrente' }}</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ((float) $semId->pf > 0 || (float) $semId->nao_identificado > 0)
                <div class="dg-card__body border-top small dg-muted">
                    Fora do ranking no mesmo recorte: pessoa física {{ F::moeda($semId->pf) }} · fornecedor não identificado {{ F::moeda($semId->nao_identificado) }}.
                </div>
            @endif
            @include('dados._partials.paginacao', ['paginator' => $ranking])
        </div>
    @endunless
@endsection
