@extends('layouts.dados')
@section('title', 'Dashboard')
@php
    use App\Services\DadosGerenciais\Formatador as F;
    use App\Services\DadosGerenciais\Tempo;
@endphp

@section('content')
    @unless ($instalado)
        <div class="dg-page-head"><div><div class="dg-eyebrow">Visão geral</div><h1>Dashboard</h1></div></div>
        @include('dados._partials.nao-instalado', ['arquivo' => '001_fase0.sql'])
    @else
        <div class="dg-page-head">
            <div>
                <div class="dg-eyebrow">Visão geral · {{ $escopo === 'carteira' ? 'carteira de clientes' : 'todos os municípios coletados' }}</div>
                <h1>Dashboard {{ $ano }}</h1>
                <p>Valores <strong>contratados</strong> registrados no PNCP (homologação, contrato e empenho), não valores pagos.</p>
            </div>
            <form method="GET" class="dg-actions">
                <select name="escopo" class="form-select form-select-sm" data-dg-autosubmit aria-label="Escopo">
                    <option value="carteira" @selected($escopo === 'carteira')>Carteira (clientes)</option>
                    <option value="todos" @selected($escopo === 'todos')>Todos os coletados</option>
                </select>
                <select name="ano" class="form-select form-select-sm" data-dg-autosubmit aria-label="Ano">
                    @for ($a = Tempo::anoAtual(); $a >= config('dados_gerenciais.ano_minimo'); $a--)
                        <option value="{{ $a }}" @selected($a === $ano)>{{ $a }}{{ in_array($a, $anos, true) ? ' •' : '' }}</option>
                    @endfor
                </select>
            </form>
        </div>

        @unless ($fase1)
            @include('dados._partials.nao-instalado', ['arquivo' => '002_fase1.sql'])
        @endunless

        @php
            $k = $kpis ?? [];
            $cap = (float) ($k['total_capacitacao'] ?? 0);
            $unyCap = (float) ($k['total_unyflex_capacitacao'] ?? 0);
            $pct = $cap > 0 ? min(100, $unyCap / $cap * 100) : 0;
        @endphp

        <div class="row g-3 mb-3">
            <div class="col-sm-6 col-xl-3">
                <div class="dg-card dg-kpi">
                    <div class="dg-kpi__icon"><i data-lucide="map-pinned"></i></div>
                    <div class="dg-kpi__label">Municípios clientes</div>
                    <div class="dg-kpi__value">{{ F::numero($clientes) }}</div>
                    <div class="dg-kpi__hint">
                        @if ($fase1)
                            {{ F::numero($k['municipios_coletados'] ?? 0) }} {{ $escopo === 'carteira' ? 'clientes' : 'municípios' }} com {{ $ano }} coletado
                        @else
                            de {{ F::numero($municipios) }} municípios importados
                        @endif
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="dg-card dg-kpi">
                    <div class="dg-kpi__icon"><i data-lucide="graduation-cap"></i></div>
                    <div class="dg-kpi__label">Contratado em capacitação</div>
                    <div class="dg-kpi__value" title="{{ F::moeda($cap) }}">{{ F::moedaCurta($cap) }}</div>
                    <div class="dg-kpi__hint">{{ F::numero($k['qtd_capacitacao'] ?? 0) }} contratações · total geral {{ F::moedaCurta($k['total_contratado'] ?? 0) }}@if (($k['municipios_parciais'] ?? 0) > 0)<span data-dg-parcial title="Municípios só com a coleta de mercado (dispensa e inexigibilidade, sem contratos)">*</span>@endif</div>
                    @if (($k['municipios_parciais'] ?? 0) > 0)<div class="dg-kpi__hint" data-dg-parciais>* {{ F::numero($k['municipios_parciais']) }} município(s) só com dados de mercado: total contratado parcial</div>@endif
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="dg-card dg-kpi dg-kpi--dark">
                    <div class="dg-kpi__icon"><i data-lucide="badge-check"></i></div>
                    <div class="dg-kpi__label">Contratado com a Unyflex</div>
                    <div class="dg-kpi__value" title="{{ F::moeda($k['total_unyflex'] ?? 0) }}">{{ F::moedaCurta($k['total_unyflex'] ?? 0) }}</div>
                    <div class="dg-kpi__hint">em {{ F::numero($k['municipios_com_unyflex'] ?? 0) }} município(s) · {{ F::moedaCurta($unyCap) }} em capacitação</div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="dg-card dg-kpi">
                    <div class="dg-kpi__icon"><i data-lucide="pie-chart"></i></div>
                    <div class="dg-kpi__label">Participação Unyflex</div>
                    <div class="dg-kpi__value">{{ F::percentual($unyCap, $cap) }}</div>
                    <div class="dg-share" role="img" aria-label="Participação {{ F::percentual($unyCap, $cap) }}"><span style="width: {{ number_format($pct, 2, '.', '') }}%"></span></div>
                    <div class="dg-kpi__hint">Unyflex ÷ capacitação contratada</div>
                </div>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-xl-6">
                <div class="dg-card h-100">
                    <div class="dg-card__head">
                        <h2>Principais concorrentes em capacitação</h2>
                        @if ($fase1)<a href="{{ route('dg.fornecedores.index', ['ano' => $ano]) }}" class="small">Ver ranking ›</a>@endif
                    </div>
                    @if ($concorrentes->isEmpty())
                        <div class="dg-empty py-4"><strong>Sem dados em {{ $ano }}</strong>Colete os municípios para ver quem mais vende capacitação.</div>
                    @else
                        <div class="table-responsive">
                            <table class="table dg-table align-middle">
                                <thead><tr><th>Fornecedor</th><th class="text-end">Municípios</th><th class="text-end">Valor contratado</th></tr></thead>
                                <tbody>
                                @foreach ($concorrentes as $f)
                                    <tr>
                                        <td>
                                            <a href="{{ route('dg.fornecedores.show', $f->id) }}" class="dg-row-link">{{ $f->razao_social ?: F::cnpj($f->cnpj) }}</a>
                                            @if ($f->marcado_concorrente)<span class="dg-badge dg-badge--warning ms-1">concorrente</span>@endif
                                        </td>
                                        <td class="text-end dg-num">{{ F::numero($f->municipios) }}</td>
                                        <td class="text-end dg-num">{{ F::moeda($f->total) }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>

            <div class="col-xl-6">
                <div class="dg-card h-100">
                    <div class="dg-card__head">
                        <h2>Coletas recentes</h2>
                        @if ($fase1 && $dgUsuario->podeEditar())<a href="{{ route('dg.coletas.index') }}" class="small">Coletas ›</a>@endif
                    </div>
                    @if ($coletas->isEmpty())
                        <div class="dg-empty py-4"><strong>Nenhuma coleta ainda</strong>{{ $dgUsuario->podeEditar() ? 'Crie a primeira em Coletas.' : 'Um gestor ou administrador cria as coletas.' }}</div>
                    @else
                        <div class="table-responsive">
                            <table class="table dg-table align-middle">
                                <thead><tr><th>Município</th><th>Ano</th><th>Status</th><th>Atualizada</th></tr></thead>
                                <tbody>
                                @foreach ($coletas as $c)
                                    <tr>
                                        <td>
                                            @if (($c->modo ?? null) === 'mercado')
                                                @php $rotMercado = 'Mercado '.$c->uf.' · '.(\App\Models\DadosGerenciais\Coleta::MESES[(int) $c->mes] ?? $c->mes); @endphp
                                                @if ($dgUsuario->podeEditar())<a href="{{ route('dg.coletas.show', $c->id) }}" class="dg-row-link">{{ $rotMercado }}</a>@else<strong>{{ $rotMercado }}</strong>@endif
                                            @elseif ($dgUsuario->podeEditar())
                                                <a href="{{ route('dg.coletas.show', $c->id) }}" class="dg-row-link">{{ $c->municipio_nome ?? $c->codigo_ibge }}</a>
                                            @else
                                                <a href="{{ route('dg.municipios.show', ['municipio' => $c->codigo_ibge, 'ano' => $c->ano]) }}" class="dg-row-link">{{ $c->municipio_nome ?? $c->codigo_ibge }}</a>
                                            @endif
                                            <span class="dg-muted small">{{ $c->municipio_uf }}</span>
                                        </td>
                                        <td>{{ $c->ano }}</td>
                                        <td>@include('dados._partials.status-coleta', ['c' => $c])</td>
                                        <td class="small dg-muted">{{ F::quando($c->updated_at) }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>

            <div class="col-12">
                <div class="dg-card">
                    <div class="dg-card__head">
                        <h2>Execuções com erro</h2>
                        <span class="dg-badge dg-badge--{{ $erros_7d ? 'danger' : 'success' }}"><i data-lucide="{{ $erros_7d ? 'alert-octagon' : 'check' }}"></i> {{ F::numero($erros_7d) }} nos últimos 7 dias</span>
                    </div>
                    @if ($erros->isEmpty())
                        <div class="dg-card__body dg-muted">Nenhuma execução com erro.</div>
                    @else
                        <div class="table-responsive">
                            <table class="table dg-table align-middle">
                                <thead><tr><th>Quando</th><th>Tipo</th><th>Workflow</th><th>Erro</th><th></th></tr></thead>
                                <tbody>
                                @foreach ($erros as $e)
                                    <tr>
                                        <td class="small text-nowrap">{{ F::quando($e->created_at) }}</td>
                                        <td>{{ \App\Models\DadosGerenciais\Execucao::TIPOS_ROTULOS[$e->tipo] ?? $e->tipo }}</td>
                                        <td class="small dg-mono">{{ $e->workflow ?? '—' }}</td>
                                        <td class="small"><span class="dg-clamp">{{ $e->erro }}</span></td>
                                        <td class="text-end">@if ($dgUsuario->podeEditar())<a href="{{ route('dg.execucoes.show', $e) }}" class="btn btn-xs btn-outline-green">Detalhes</a>@endif</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        @if ($municipios === 0)
            <div class="dg-alert dg-alert--info mt-3"><i data-lucide="info"></i><div>Nenhum município importado ainda. No servidor, rode <code>php artisan dados:importar-municipios PR SC</code>.</div></div>
        @endif
        @if ($cnpjs === 0)
            <div class="dg-alert dg-alert--warning mt-3"><i data-lucide="alert-triangle"></i><div>Nenhum CNPJ próprio ativo: nada será identificado como Unyflex. Cadastre em Configurações.</div></div>
        @endif
    @endunless
@endsection
