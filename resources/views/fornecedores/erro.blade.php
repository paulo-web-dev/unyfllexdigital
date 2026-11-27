@extends('layouts.fornecedores')
@section('title', $titulo ?? 'Erro')

@section('content')
    <div class="fx-card">
        <div class="fx-empty">
            <div class="fx-empty__icon"><i data-lucide="shield-alert"></i></div>
            <div class="fx-eyebrow">Erro {{ $codigo ?? 403 }}</div>
            <strong>{{ $titulo ?? 'Acesso restrito' }}</strong>
            <p class="mb-4">{{ $mensagem ?? '' }}</p>
            <a href="{{ route('forn.dashboard') }}" class="btn btn-outline-gold"><i data-lucide="arrow-left"></i> Voltar ao dashboard</a>
        </div>
    </div>
@endsection
