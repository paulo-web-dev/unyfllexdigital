@extends('layouts.dados')
@section('title', 'Municípios')
@php
    use App\Services\DadosGerenciais\Formatador as F;
    use App\Services\DadosGerenciais\Tempo;
@endphp

@section('content')
    <div class="dg-page-head">
        <div>
            <div class="dg-eyebrow">Análise</div>
            <h1>Municípios</h1>
            <p>Valores <strong>contratados</strong> em {{ $ano ?? '' }} por município (PNCP). Clique no nome para abrir a ficha.</p>
        </div>
    </div>

    @unless ($instalado)
        @include('dados._partials.nao-instalado', ['arquivo' => '002_fase1.sql'])
    @else
        <div class="row g-3 mb-3">
            <div class="col-sm-6 col-xl-3"><div class="dg-card dg-kpi"><div class="dg-kpi__label">Municípios no filtro</div><div class="dg-kpi__value">{{ F::numero($totais->municipios) }}</div><div class="dg-kpi__hint">{{ F::numero($totais->coletados) }} com {{ $ano }} coletado</div></div></div>
            <div class="col-sm-6 col-xl-3"><div class="dg-card dg-kpi"><div class="dg-kpi__label">Total contratado</div><div class="dg-kpi__value" title="{{ F::moeda($totais->total_contratado) }}">{{ F::moedaCurta($totais->total_contratado) }}</div><div class="dg-kpi__hint">todas as categorias @if (($totais->parciais ?? 0) > 0)· {{ F::numero($totais->parciais) }} parcial(is) (só mercado)@endif</div></div></div>
            <div class="col-sm-6 col-xl-3"><div class="dg-card dg-kpi"><div class="dg-kpi__label">Capacitação</div><div class="dg-kpi__value" title="{{ F::moeda($totais->total_capacitacao) }}">{{ F::moedaCurta($totais->total_capacitacao) }}</div><div class="dg-kpi__hint">valor contratado</div></div></div>
            <div class="col-sm-6 col-xl-3"><div class="dg-card dg-kpi dg-kpi--dark"><div class="dg-kpi__label">Unyflex na capacitação</div><div class="dg-kpi__value" title="{{ F::moeda($totais->total_unyflex_capacitacao) }}">{{ F::moedaCurta($totais->total_unyflex_capacitacao) }}</div><div class="dg-kpi__hint">{{ F::percentual((float) $totais->total_unyflex_capacitacao, (float) $totais->total_capacitacao) }} de participação</div></div></div>
        </div>

        <div class="dg-card">
            <form method="GET" class="dg-filters">
                <div style="flex:1 1 220px">
                    <label class="form-label" for="busca">Buscar</label>
                    <input type="search" id="busca" name="busca" value="{{ $f['busca'] ?? '' }}" class="form-control" placeholder="Nome ou código IBGE">
                </div>
                <div>
                    <label class="form-label" for="ano">Ano</label>
                    <select id="ano" name="ano" class="form-select" data-dg-autosubmit>
                        @for ($a = Tempo::anoAtual(); $a >= config('dados_gerenciais.ano_minimo'); $a--)
                            <option value="{{ $a }}" @selected($a === $ano)>{{ $a }}{{ in_array($a, $anos, true) ? ' •' : '' }}</option>
                        @endfor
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
                    <label class="form-label" for="cliente">Cliente</label>
                    <select id="cliente" name="cliente" class="form-select" data-dg-autosubmit>
                        <option value="">Todos</option>
                        <option value="1" @selected(($f['cliente'] ?? '') === '1')>Sim</option>
                        <option value="0" @selected(($f['cliente'] ?? '') === '0')>Não</option>
                    </select>
                </div>
                <div>
                    <label class="form-label" for="coletado">Coletado no ano</label>
                    <select id="coletado" name="coletado" class="form-select" data-dg-autosubmit>
                        <option value="">Todos</option>
                        <option value="1" @selected(($f['coletado'] ?? '') === '1')>Sim</option>
                        <option value="0" @selected(($f['coletado'] ?? '') === '0')>Não</option>
                    </select>
                </div>
                <div>
                    <label class="form-label" for="ordem">Ordenar</label>
                    <select id="ordem" name="ordem" class="form-select" data-dg-autosubmit>
                        <option value="nome" @selected(($f['ordem'] ?? 'nome') === 'nome')>Nome</option>
                        <option value="capacitacao" @selected(($f['ordem'] ?? '') === 'capacitacao')>Maior capacitação</option>
                        <option value="unyflex" @selected(($f['ordem'] ?? '') === 'unyflex')>Maior Unyflex</option>
                        <option value="coleta" @selected(($f['ordem'] ?? '') === 'coleta')>Última coleta</option>
                    </select>
                </div>
                <button class="btn btn-ink"><i data-lucide="search"></i> Filtrar</button>
            </form>

            @if ($municipios->isEmpty())
                <div class="dg-empty">
                    <div class="dg-empty__icon"><i data-lucide="map"></i></div>
                    <strong>Nenhum município</strong>
                    {{ \App\Models\DadosGerenciais\Municipio::count() ? 'Ajuste os filtros.' : 'Importe os municípios: php artisan dados:importar-municipios PR SC' }}
                </div>
            @else
                <div class="table-responsive">
                    <table class="table dg-table align-middle">
                        <thead>
                        <tr>
                            <th>Município</th>
                            <th>Cliente</th>
                            <th class="text-end">Total contratado</th>
                            <th class="text-end">Capacitação</th>
                            <th class="text-end">Unyflex (capac.)</th>
                            <th class="text-end">%</th>
                            <th>Última coleta</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($municipios as $m)
                            <tr class="{{ (float) $m->total_unyflex_capacitacao > 0 ? 'is-unyflex' : '' }}">
                                <td>
                                    <a href="{{ route('dg.municipios.show', ['municipio' => $m->codigo_ibge, 'ano' => $ano]) }}" class="dg-row-link">{{ $m->nome }}</a>
                                    <span class="dg-muted small">{{ $m->uf }} · {{ $m->codigo_ibge }}</span>
                                </td>
                                <td>@if ($m->cliente)<span class="dg-badge dg-badge--brand"><i data-lucide="star"></i> Cliente</span>@else<span class="dg-muted small">—</span>@endif</td>
                                @if ($m->resumo_id)
                                    <td class="text-end dg-num">{{ F::moeda($m->total_contratado) }}@if (($m->cobertura ?? null) === 'mercado')<span class="dg-badge dg-badge--warning ms-1" data-dg-parcial title="Só a coleta de mercado da UF (dispensa e inexigibilidade, sem contratos): total contratado parcial">parcial</span>@endif</td>
                                    <td class="text-end dg-num">{{ F::moeda($m->total_capacitacao) }}</td>
                                    <td class="text-end dg-num">{{ F::moeda($m->total_unyflex_capacitacao) }}</td>
                                    <td class="text-end dg-num">{{ F::percentual((float) $m->total_unyflex_capacitacao, (float) $m->total_capacitacao) }}</td>
                                @else
                                    <td colspan="4" class="text-end small dg-muted">não coletado em {{ $ano }}</td>
                                @endif
                                <td class="small dg-muted">{{ F::dataHora($m->ultima_coleta_em, 'nunca') }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @include('dados._partials.paginacao', ['paginator' => $municipios])
        </div>
    @endunless
@endsection
