@extends('layouts.fornecedores')
@section('title', 'Buscas')
@php use App\Services\Fornecedores\Formatador as F; @endphp

@section('content')
    <div class="fx-page-head">
        <div>
            <div class="fx-eyebrow">Coleta · PNCP</div>
            <h1>Buscas</h1>
            <p>Cada busca percorre a API do PNCP por município e período e traz contratações, itens e vencedores.</p>
        </div>
        <div class="fx-actions">
            @if (\App\Services\Fornecedores\Instalacao::fase3b())
                <a href="{{ route('forn.recorrentes.index') }}" class="btn btn-outline-gold"><i data-lucide="calendar-clock"></i> Recorrentes</a>
            @endif
            <a href="{{ route('forn.buscas.create') }}" class="btn btn-gold"><i data-lucide="plus"></i> Nova busca</a>
        </div>
    </div>

    @unless ($instalado)
        @include('fornecedores._partials.nao-instalado', ['arquivo' => '002_fase1.sql'])
    @else
        @if ($travadas > 0)
            <div class="fx-alert fx-alert--warning">
                <i data-lucide="alert-triangle"></i>
                <div><strong>{{ $travadas }} busca(s) travada(s)</strong> — sem novas páginas há mais de {{ config('fornecedores.busca_travada_minutos') }} minutos. Abra a busca e use "Retomar".
                    <a href="{{ route('forn.buscas.index', ['status' => 'travada']) }}">Ver travadas ›</a></div>
            </div>
        @endif

        <div class="fx-card">
            <form method="GET" class="fx-filters">
                <div>
                    <label class="form-label" for="status">Status</label>
                    <select id="status" name="status" class="form-select" data-fx-autosubmit>
                        <option value="">Todos</option>
                        @foreach (['pendente' => 'Pendente', 'em_andamento' => 'Em andamento', 'travada' => 'Travada', 'concluida' => 'Concluída', 'erro' => 'Erro'] as $k => $v)
                            <option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="uf">UF</label>
                    <select id="uf" name="uf" class="form-select" data-fx-autosubmit>
                        <option value="">Todas</option>
                        @foreach (array_keys(\App\Services\Fornecedores\ConsultaService::UFS) as $uf)
                            <option value="{{ $uf }}" @selected(strtoupper((string) request('uf')) === $uf)>{{ $uf }}</option>
                        @endforeach
                    </select>
                </div>
                @if (request()->hasAny(['status', 'uf']))
                    <a href="{{ route('forn.buscas.index') }}" class="btn btn-ghost">Limpar</a>
                @endif
            </form>

            @if ($buscas->isEmpty())
                <div class="fx-empty">
                    <div class="fx-empty__icon"><i data-lucide="radar"></i></div>
                    <strong>Nenhuma busca encontrada</strong>
                    Crie uma busca escolhendo o município e o período.
                </div>
            @else
                <div class="table-responsive">
                    <table class="table fx-table align-middle">
                        <thead>
                        <tr><th>#</th><th>Local</th><th>Período</th><th>Modalidade</th><th>Status</th><th style="min-width:150px">Progresso</th><th class="text-end">Contratações</th><th class="text-end">Empresas novas</th><th>Criada</th></tr>
                        </thead>
                        <tbody>
                        @foreach ($buscas as $b)
                            @php $travada = $b->estaTravada(); $pct = $b->percentual(); @endphp
                            <tr>
                                <td class="fx-mono fx-muted">{{ $b->id }}</td>
                                <td><a class="fx-row-link" href="{{ route('forn.buscas.show', $b) }}">{{ $b->localLabel() }}</a></td>
                                <td class="small">{{ F::data($b->data_inicial) }} a {{ F::data($b->data_final) }}</td>
                                <td class="small">{{ $b->modalidadeLabel() }}</td>
                                <td>@include('fornecedores._partials.status', ['status' => $b->status, 'travada' => $travada])</td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="fx-progress flex-grow-1 {{ $b->status === 'concluida' ? 'fx-progress--done' : ($b->status === 'erro' ? 'fx-progress--error' : '') }}"><span style="width: {{ $pct }}%"></span></div>
                                        <span class="small fx-muted">{{ $pct }}%</span>
                                    </div>
                                </td>
                                <td class="text-end">{{ F::numero($b->total_contratacoes) }}</td>
                                <td class="text-end fw-semibold">{{ F::numero($b->total_empresas_novas) }}</td>
                                <td class="small fx-muted">{{ F::dataHora($b->created_at) }}<br>{{ $b->alvo_id ? 'Rodada diária' : ($b->usuario->nome ?? '') }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @include('fornecedores._partials.paginacao', ['paginator' => $buscas])
        </div>
    @endunless
@endsection
