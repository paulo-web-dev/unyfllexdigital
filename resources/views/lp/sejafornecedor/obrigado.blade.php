{{--
  Página de obrigado da pré-inscrição. ÚNICO lugar com fbq('track','Lead'), disparado no carregamento.
  Sem dados pessoais na URL: só o primeiro nome vem do flash da sessão (sem flash = versão genérica).
--}}
@extends('lp.sejafornecedor.layout')
@php($c = config('lp_sejafornecedor'))

@section('title', 'Pré-inscrição recebida · Seja Fornecedor · Unyflex')

@section('meta')
<meta name="robots" content="noindex, nofollow">
@endsection

@push('pixel')
<script>fbq('track','Lead');</script>
@endpush

@section('conteudo')
@include('lp.sejafornecedor._nav')
<main id="topo">
<section class="hero" aria-labelledby="h1">
  <div class="hero-bg" aria-hidden="true"></div>
  <div class="wrap" style="display:block;max-width:560px">
    <div class="form-card">
      <div class="form-ok" role="status" aria-live="polite" style="display:block">
        <div class="big">✓</div>
        @if ($primeiroNome)
          <span class="eyebrow">Obrigado, {{ $primeiroNome }}!</span>
        @endif
        <h3 id="h1" @if ($primeiroNome) style="margin-top:8px" @endif>Pré-inscrição recebida!</h3>
        <p style="color:var(--muted);margin-top:8px">Em breve um consultor da Unyflex chama você no WhatsApp para concluir a inscrição.</p>
        <a class="btn btn-ghost" href="{{ route('lp.sejafornecedor.index') }}" style="margin-top:22px">← Voltar para a página</a>
      </div>
    </div>
  </div>
</section>
</main>
@endsection
