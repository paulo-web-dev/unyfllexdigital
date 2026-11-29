@extends('layouts.fornecedores')
@section('title', 'Contratações')
@php use App\Services\Fornecedores\Formatador as F; @endphp

@section('content')
    <div class="fx-page-head">
        <div>
            <div class="fx-eyebrow">Coleta · PNCP</div>
            <h1>Contratações</h1>
            <p>Contratações públicas coletadas pelas buscas, com itens e fornecedores homologados.</p>
        </div>
        @if ($instalado && $fase3)
            <div class="fx-actions">
                <form method="POST" action="{{ route('forn.contratacoes.atas.filtradas') }}">
                    @csrf
                    @foreach (\App\Services\Fornecedores\ConsultaService::FILTROS_CONTRATACAO as $campo)
                        @if (request()->filled($campo))<input type="hidden" name="{{ $campo }}" value="{{ request($campo) }}">@endif
                    @endforeach
                    <button class="btn btn-gold" data-fx-confirm="Colocar na fila de atas as contratações deste filtro (até 200, as mais recentes; já processadas ficam de fora)? Cada documento lido custa uma chamada à IA."><i data-lucide="file-search"></i> Processar atas das filtradas</button>
                </form>
            </div>
        @endif
    </div>

    @unless ($instalado)
        @include('fornecedores._partials.nao-instalado', ['arquivo' => '002_fase1.sql'])
    @else
        <div class="fx-card">
            <form method="GET" class="fx-filters">
                <div style="flex:2 1 240px">
                    <label class="form-label" for="q">Objeto ou nº de controle</label>
                    <input type="search" id="q" name="q" value="{{ request('q') }}" class="form-control" placeholder="ex.: material de limpeza">
                </div>
                <div style="flex:1 1 180px">
                    <label class="form-label" for="orgao">Órgão</label>
                    <input type="search" id="orgao" name="orgao" value="{{ request('orgao') }}" class="form-control" placeholder="Nome ou CNPJ">
                </div>
                <div style="flex:1 1 150px">
                    <label class="form-label" for="municipio">Cidade</label>
                    <input type="search" id="municipio" name="municipio" value="{{ request('municipio') }}" class="form-control" placeholder="Nome ou IBGE">
                </div>
                <div>
                    <label class="form-label" for="uf">UF</label>
                    <select id="uf" name="uf" class="form-select">
                        <option value="">Todas</option>
                        @foreach (array_keys(\App\Services\Fornecedores\ConsultaService::UFS) as $uf)
                            <option value="{{ $uf }}" @selected(strtoupper((string) request('uf')) === $uf)>{{ $uf }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="modalidade">Modalidade</label>
                    <select id="modalidade" name="modalidade" class="form-select">
                        <option value="">Todas</option>
                        @foreach (config('fornecedores.pncp.modalidades') as $cod => $nome)
                            <option value="{{ $cod }}" @selected((string) request('modalidade') === (string) $cod)>{{ $nome }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="de">Publicada de</label>
                    <input type="date" id="de" name="de" value="{{ request('de') }}" class="form-control">
                </div>
                <div>
                    <label class="form-label" for="ate">até</label>
                    <input type="date" id="ate" name="ate" value="{{ request('ate') }}" class="form-control">
                </div>
                @if ($fase3)
                    <div>
                        <label class="form-label" for="atas">Atas</label>
                        <select id="atas" name="atas" class="form-select">
                            <option value="">Todas</option>
                            @foreach (\App\Models\Fornecedores\Contratacao::ATAS_ROTULOS as $k => $v)
                                <option value="{{ $k }}" @selected(request('atas') === $k)>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                @if (request('busca'))<input type="hidden" name="busca" value="{{ request('busca') }}">@endif
                <button class="btn btn-ink"><i data-lucide="search"></i> Filtrar</button>
                @if (request()->hasAny(['q', 'orgao', 'municipio', 'uf', 'modalidade', 'de', 'ate', 'busca', 'atas']))
                    <a href="{{ route('forn.contratacoes.index') }}" class="btn btn-ghost">Limpar</a>
                @endif
            </form>
            @if (request('busca'))
                <div class="px-4 pt-3 small">Filtrando pela <a href="{{ route('forn.buscas.show', request('busca')) }}">busca #{{ request('busca') }}</a>.</div>
            @endif

            @if ($contratacoes->isEmpty())
                <div class="fx-empty">
                    <div class="fx-empty__icon"><i data-lucide="landmark"></i></div>
                    <strong>Nenhuma contratação encontrada</strong>
                    Ajuste os filtros ou rode uma busca no PNCP.
                </div>
            @else
                <div class="table-responsive">
                    <table class="table fx-table align-middle">
                        <thead>
                        <tr><th>Publicação</th><th>Objeto</th><th>Órgão / Cidade</th><th>Modalidade</th><th class="text-end">Estimado</th><th class="text-end">Homologado</th><th class="text-end">Fornec.</th>@if ($fase3)<th>Atas</th>@endif</tr>
                        </thead>
                        <tbody>
                        @foreach ($contratacoes as $c)
                            <tr>
                                <td class="small text-nowrap">{{ F::data($c->data_publicacao) }}</td>
                                <td>
                                    <a class="fx-row-link" href="{{ route('forn.contratacoes.show', $c) }}"><span class="fx-clamp">{{ $c->objeto ?: '(sem objeto)' }}</span></a>
                                    <div class="small fx-muted fx-mono">{{ $c->numero_controle_pncp }}</div>
                                </td>
                                <td class="small">{{ $c->orgao_nome ?: '—' }}<div class="fx-muted">{{ $c->municipio }}{{ $c->uf ? '/'.$c->uf : '' }}</div></td>
                                <td class="small">{{ $c->modalidadeLabel() }}</td>
                                <td class="text-end small text-nowrap">{{ F::moeda($c->valor_estimado) }}</td>
                                <td class="text-end small text-nowrap fw-semibold">{{ F::moeda($c->valor_homologado) }}</td>
                                <td class="text-end">{{ F::numero($c->participacoes_count) }}</td>
                                @if ($fase3)<td>@include('fornecedores._partials.status-atas', ['c' => $c])</td>@endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @include('fornecedores._partials.paginacao', ['paginator' => $contratacoes])
        </div>
    @endunless
@endsection
