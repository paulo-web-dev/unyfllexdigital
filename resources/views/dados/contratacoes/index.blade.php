@extends('layouts.dados')
@section('title', 'Contratações')
@php use App\Services\DadosGerenciais\Tempo; @endphp

@section('content')
    <div class="dg-page-head">
        <div>
            <div class="dg-eyebrow">Análise</div>
            <h1>Contratações</h1>
            <p>Busca em todas as contratações coletadas. Valores <strong>contratados</strong> (PNCP), não pagos.</p>
        </div>
    </div>

    @unless ($instalado)
        @include('dados._partials.nao-instalado', ['arquivo' => '002_fase1.sql'])
    @else
        <div class="dg-card">
            <form method="GET" class="dg-filters">
                <div style="flex:1 1 220px">
                    <label class="form-label" for="busca">Objeto ou nº PNCP</label>
                    <input type="search" id="busca" name="busca" value="{{ $f['busca'] ?? '' }}" class="form-control" placeholder="ex.: capacitação">
                </div>
                <div style="flex:1 1 200px">
                    <label class="form-label" for="fornecedor">Fornecedor</label>
                    <input type="search" id="fornecedor" name="fornecedor" value="{{ $f['fornecedor'] ?? '' }}" class="form-control" placeholder="Nome ou CNPJ">
                </div>
                <div style="flex:1 1 200px">
                    <label class="form-label" for="municipio-texto">Município</label>
                    <div class="dg-ac" data-dg-ac="{{ route('dg.municipios.buscar') }}">
                        <input type="text" id="municipio-texto" class="form-control" autocomplete="off" placeholder="Todos" data-dg-ac-texto value="{{ $municipio ? $municipio->nome_uf : '' }}">
                        <input type="hidden" name="municipio" value="{{ $f['municipio'] ?? '' }}" data-dg-ac-valor>
                        <ul class="dg-ac__list" hidden></ul>
                    </div>
                </div>
                <div>
                    <label class="form-label" for="uf">UF</label>
                    <select id="uf" name="uf" class="form-select">
                        <option value="">Todas</option>
                        @foreach (config('dados_gerenciais.ufs') as $uf)<option value="{{ $uf }}" @selected(($f['uf'] ?? '') === $uf)>{{ $uf }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="ano">Ano</label>
                    <select id="ano" name="ano" class="form-select">
                        <option value="">Todos</option>
                        @for ($a = Tempo::anoAtual(); $a >= config('dados_gerenciais.ano_minimo'); $a--)<option value="{{ $a }}" @selected((string) ($f['ano'] ?? '') === (string) $a)>{{ $a }}</option>@endfor
                    </select>
                </div>
                <div>
                    <label class="form-label" for="modalidade">Modalidade</label>
                    <select id="modalidade" name="modalidade" class="form-select">
                        <option value="">Todas</option>
                        @foreach (config('dados_gerenciais.pncp.modalidades') as $k => $v)<option value="{{ $k }}" @selected((string) ($f['modalidade'] ?? '') === (string) $k)>{{ $v }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="categoria">Categoria</label>
                    <select id="categoria" name="categoria" class="form-select">
                        <option value="">Todas</option>
                        @foreach (config('dados_gerenciais.categorias') as $k => $v)<option value="{{ $k }}" @selected(($f['categoria'] ?? '') === $k)>{{ $v }}</option>@endforeach
                    </select>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="unyflex" value="1" id="unyflex" @checked(! empty($f['unyflex']))>
                    <label class="form-check-label small" for="unyflex">Só Unyflex</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="sem_fornecedor" value="1" id="sem_fornecedor" @checked(! empty($f['sem_fornecedor']))>
                    <label class="form-check-label small" for="sem_fornecedor">Só sem fornecedor</label>
                </div>
                <button class="btn btn-ink"><i data-lucide="search"></i> Buscar</button>
                @if (array_filter($f))<a href="{{ route('dg.contratacoes.index') }}" class="btn btn-ghost">Limpar</a>@endif
            </form>
            @include('dados._partials.tabela-contratacoes', ['contratacoes' => $contratacoes, 'mostrarMunicipio' => true, 'interno' => false])
        </div>
    @endunless
@endsection
