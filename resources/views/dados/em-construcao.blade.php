@extends('layouts.dados')
@section('title', $modulo['titulo'])

@section('content')
    <div class="dg-soon">
        <span class="dg-badge dg-badge--brand"><i data-lucide="hammer"></i> Em construção · Fase {{ $modulo['fase'] }}</span>
        <h2>{{ $modulo['titulo'] }}</h2>
        <p>{{ $modulo['descricao'] }}</p>
        <ul>
            @foreach ($modulo['itens'] as $item)
                <li>{{ $item }}</li>
            @endforeach
        </ul>
        <a href="{{ route('dg.dashboard') }}" class="btn btn-green mt-4"><i data-lucide="arrow-left"></i> Voltar ao dashboard</a>
    </div>
@endsection
