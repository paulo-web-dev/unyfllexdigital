@extends('layouts.fornecedores')
@section('title', 'Empresas')
@php use App\Services\Fornecedores\Formatador as F; @endphp

@section('content')
    <div class="fx-page-head">
        <div>
            <div class="fx-eyebrow">Base</div>
            <h1>Empresas</h1>
            <p>Fornecedores encontrados nas contratações, com o histórico de participações.</p>
        </div>
    </div>

    @unless ($instalado)
        @include('fornecedores._partials.nao-instalado', ['arquivo' => '002_fase1.sql'])
    @else
        <div class="fx-card">
            <form method="GET" class="fx-filters">
                <div style="flex:2 1 260px">
                    <label class="form-label" for="q">Razão social, fantasia ou CNPJ</label>
                    <input type="search" id="q" name="q" value="{{ request('q') }}" class="form-control">
                </div>
                <div>
                    <label class="form-label" for="situacao">Já foi</label>
                    <select id="situacao" name="situacao" class="form-select">
                        <option value="">Qualquer</option>
                        @foreach (\App\Models\Fornecedores\Participacao::SITUACOES as $s)
                            <option value="{{ $s }}" @selected(request('situacao') === $s)>{{ ucfirst($s) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="porte">Porte</label>
                    <select id="porte" name="porte" class="form-select">
                        <option value="">Todos</option>
                        @foreach ($portes as $p)
                            <option value="{{ $p }}" @selected(request('porte') === $p)>{{ $p }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="ordem">Ordenar</label>
                    <select id="ordem" name="ordem" class="form-select">
                        <option value="">Mais recentes</option>
                        <option value="participacoes" @selected(request('ordem') === 'participacoes')>Mais participações</option>
                        <option value="az" @selected(request('ordem') === 'az')>A–Z</option>
                    </select>
                </div>
                @if (request('busca'))<input type="hidden" name="busca" value="{{ request('busca') }}">@endif
                <button class="btn btn-ink"><i data-lucide="search"></i> Filtrar</button>
                @if (request()->hasAny(['q', 'situacao', 'porte', 'ordem', 'busca']))
                    <a href="{{ route('forn.empresas.index') }}" class="btn btn-ghost">Limpar</a>
                @endif
            </form>
            @if (request('busca'))
                <div class="px-4 pt-3 small">Empresas com participação em contratações da busca #{{ request('busca') }}.</div>
            @endif

            @if ($empresas->isEmpty())
                <div class="fx-empty">
                    <div class="fx-empty__icon"><i data-lucide="building-2"></i></div>
                    <strong>Nenhuma empresa encontrada</strong>
                    As empresas entram na base conforme as buscas trazem resultados homologados.
                </div>
            @else
                <div class="table-responsive">
                    <table class="table fx-table align-middle">
                        <thead>
                        <tr><th>Empresa</th><th>CNPJ</th><th>Porte</th><th class="text-end">Participações</th><th class="text-end">Vitórias</th><th>Última</th></tr>
                        </thead>
                        <tbody>
                        @foreach ($empresas as $e)
                            <tr>
                                <td><a class="fx-row-link" href="{{ route('forn.empresas.show', $e) }}">{{ $e->nomeExibicao() }}</a>
                                    @if ($e->nome_fantasia && $e->razao_social)<div class="small fx-muted">{{ $e->razao_social }}</div>@endif</td>
                                <td class="fx-mono small text-nowrap">{{ $e->cnpjFormatado() }}</td>
                                <td class="small">{{ $e->porte ?: '—' }}</td>
                                <td class="text-end">{{ F::numero($e->participacoes_count) }}</td>
                                <td class="text-end fw-semibold">{{ F::numero($e->vitorias_count) }}</td>
                                <td class="small fx-muted">{{ F::data($e->ultima_participacao_em) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @include('fornecedores._partials.paginacao', ['paginator' => $empresas])
        </div>
    @endunless
@endsection
