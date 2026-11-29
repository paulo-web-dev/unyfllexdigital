@extends('layouts.fornecedores')
@section('title', $alvo->exists ? 'Editar alvo' : 'Novo alvo')

@section('content')
    <div class="fx-page-head">
        <div>
            <div class="fx-eyebrow"><a href="{{ route('forn.recorrentes.index') }}" class="text-decoration-none">Buscas recorrentes</a> · {{ $alvo->exists ? 'Editar' : 'Novo' }}</div>
            <h1>{{ $alvo->exists ? $alvo->nome : 'Novo alvo' }}</h1>
            <p>UF inteira (deixe o município vazio) ou um município, e as modalidades a percorrer.</p>
        </div>
    </div>

    <div class="fx-card" style="max-width:720px">
        <form method="POST" action="{{ $alvo->exists ? route('forn.recorrentes.update', $alvo) : route('forn.recorrentes.store') }}" class="fx-card__body" novalidate>
            @csrf
            @if ($alvo->exists) @method('PUT') @endif
            <div class="mb-3">
                <label class="form-label" for="nome">Nome</label>
                <input id="nome" name="nome" maxlength="120" value="{{ old('nome', $alvo->nome) }}" class="form-control @error('nome') is-invalid @enderror" placeholder="ex.: Curitiba — pregão eletrônico">
                @error('nome')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="row g-2 mb-3">
                <div class="col-4 col-md-2">
                    <label class="form-label" for="uf">UF</label>
                    <select id="uf" name="uf" class="form-select @error('uf') is-invalid @enderror">
                        @foreach (array_keys(\App\Services\Fornecedores\ConsultaService::UFS) as $uf)<option value="{{ $uf }}" @selected(old('uf', $alvo->uf ?: 'PR') === $uf)>{{ $uf }}</option>@endforeach
                    </select>
                </div>
                <div class="col-8 col-md-4">
                    <label class="form-label" for="codigo_ibge">Código IBGE <span class="fx-muted small">(opcional)</span></label>
                    <input id="codigo_ibge" name="codigo_ibge" maxlength="7" inputmode="numeric" value="{{ old('codigo_ibge', $alvo->codigo_ibge) }}" class="form-control fx-mono @error('codigo_ibge') is-invalid @enderror">
                    @error('codigo_ibge')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="municipio_nome">Município</label>
                    <input id="municipio_nome" name="municipio_nome" maxlength="120" value="{{ old('municipio_nome', $alvo->municipio_nome) }}" class="form-control @error('municipio_nome') is-invalid @enderror">
                    @error('municipio_nome')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
            <label class="form-label">Modalidades</label>
            <div class="fx-ufs mb-1">
                @php $marcadas = array_map('intval', (array) old('modalidades', $alvo->modalidades ?? [])); @endphp
                @foreach (config('fornecedores.pncp.modalidades') as $cod => $nome)
                    <input type="checkbox" class="btn-check" id="m-{{ $cod }}" name="modalidades[]" value="{{ $cod }}" @checked(in_array($cod, $marcadas, true))>
                    <label class="fx-uf" for="m-{{ $cod }}">{{ $nome }}</label>
                @endforeach
            </div>
            @error('modalidades')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
            <div class="row g-2 mt-2 mb-3">
                <div class="col-6 col-md-3">
                    <label class="form-label" for="dias">Janela (dias)</label>
                    <input type="number" id="dias" name="dias" min="1" max="7" value="{{ old('dias', $alvo->dias ?? 2) }}" class="form-control @error('dias') is-invalid @enderror">
                </div>
            </div>
            <div class="form-check form-switch mb-3">
                <input class="form-check-input" type="checkbox" role="switch" id="ativo" name="ativo" value="1" @checked(old('ativo', $alvo->ativo))>
                <label class="form-check-label" for="ativo"><strong>Ativo</strong> <span class="small fx-muted">(entra na rodada diária)</span></label>
            </div>
            <button class="btn btn-gold"><i data-lucide="save"></i> Salvar</button>
            <a href="{{ route('forn.recorrentes.index') }}" class="btn btn-ghost">Cancelar</a>
        </form>
    </div>
@endsection
