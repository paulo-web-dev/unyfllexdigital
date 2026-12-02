@extends('layouts.dados')
@section('title', $titulo ?? 'Erro')

@section('content')
    <div class="dg-card">
        <div class="dg-empty">
            <div class="dg-empty__icon"><i data-lucide="shield-alert"></i></div>
            <div class="dg-eyebrow">Erro {{ $codigo ?? 403 }}</div>
            <strong>{{ $titulo ?? 'Acesso restrito' }}</strong>
            <p class="mb-4">{{ $mensagem ?? '' }}</p>
            <a href="{{ route('dg.dashboard') }}" class="btn btn-outline-green"><i data-lucide="arrow-left"></i> Voltar ao dashboard</a>
        </div>
    </div>
@endsection
