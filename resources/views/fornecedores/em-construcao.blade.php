@extends('layouts.fornecedores')
@section('title', $modulo['titulo'])

@section('content')
    <div class="fx-soon">
        <span class="fx-badge fx-badge--gold fx-badge--plain"><i data-lucide="hammer" style="width:13px;height:13px"></i> Em construção · Fase {{ $modulo['fase'] }}</span>
        <h2>{{ $modulo['titulo'] }}</h2>
        <p>{{ $modulo['descricao'] }}</p>
        <ul>
            @foreach ($modulo['itens'] as $item)
                <li>{{ $item }}</li>
            @endforeach
        </ul>
        <a href="{{ route('forn.dashboard') }}" class="btn btn-gold mt-4"><i data-lucide="arrow-left"></i> Voltar ao dashboard</a>
    </div>
@endsection
