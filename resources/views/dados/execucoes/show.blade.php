@extends('layouts.dados')
@section('title', 'Execução #'.$e->id)
@php
    use App\Services\DadosGerenciais\Formatador as F;
    use App\Models\DadosGerenciais\Execucao;
@endphp

@section('content')
    <div class="dg-page-head">
        <div>
            <div class="dg-eyebrow"><a href="{{ route('dg.execucoes.index') }}">Execuções</a> · #{{ $e->id }}</div>
            <h1>{{ Execucao::TIPOS_ROTULOS[$e->tipo] ?? $e->tipo }} {{ $e->workflow ? '· '.$e->workflow : '' }}</h1>
            <p>@include('dados._partials.status-execucao', ['status' => $e->status])</p>
        </div>
        @if ($u = $e->referenciaUrl())
            <div class="dg-actions"><a href="{{ $u }}" class="btn btn-outline-green"><i data-lucide="arrow-right"></i> Abrir {{ $e->referencia_tipo }} #{{ $e->referencia_id }}</a></div>
        @endif
    </div>

    @if ($e->erro)
        <div class="dg-alert dg-alert--danger"><i data-lucide="x-octagon"></i><div style="white-space: pre-wrap">{{ $e->erro }}</div></div>
    @endif

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="dg-card">
                <div class="dg-card__body">
                    <dl class="dg-dl">
                        <dt>Início</dt><dd>{{ F::dataHora($e->iniciada_em) }}</dd>
                        <dt>Fim</dt><dd>{{ F::dataHora($e->finalizada_em) }}</dd>
                        <dt>Duração</dt><dd>{{ F::duracao($e->duracao_ms) }}</dd>
                        <dt>Referência</dt><dd>{{ $e->referencia_tipo ? $e->referencia_tipo.' #'.$e->referencia_id : '—' }}</dd>
                        <dt>Modelo de IA</dt><dd>{{ $e->modelo_ia ?? '—' }}</dd>
                        <dt>Tokens</dt><dd>{{ $e->tokens_entrada || $e->tokens_saida ? F::numero($e->tokens_entrada).' entrada · '.F::numero($e->tokens_saida).' saída' : '—' }}</dd>
                        <dt>Custo estimado</dt><dd>{{ $e->custo_estimado !== null ? 'US$ '.number_format((float) $e->custo_estimado, 4, ',', '.') : '—' }}</dd>
                    </dl>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="dg-card">
                <div class="dg-card__head"><h2>Resumo</h2></div>
                <div class="dg-card__body"><pre class="dg-code mb-0">{{ $e->resumoArray() ? json_encode($e->resumoArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : ($e->resumo ?: '—') }}</pre></div>
            </div>
        </div>
    </div>
@endsection
