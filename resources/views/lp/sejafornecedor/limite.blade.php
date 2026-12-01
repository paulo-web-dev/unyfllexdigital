{{-- 429: limite de envios da pré-inscrição por IP (RouteServiceProvider: lp-sejafornecedor). --}}
@extends('lp.sejafornecedor.layout')

@section('title', 'Muitas tentativas · Seja Fornecedor · Unyflex')

@section('meta')
<meta name="robots" content="noindex, nofollow">
@endsection

@section('conteudo')
@include('lp.sejafornecedor._nav')
<main id="topo">
<section class="hero">
  <div class="hero-bg" aria-hidden="true"></div>
  <div class="wrap" style="display:block;max-width:560px">
    <div class="form-card" style="text-align:center">
      <h3>Recebemos muitos envios em sequência.</h3>
      <p style="color:var(--muted);margin-top:8px">Aguarde um minuto e tente de novo. Se você já enviou sua pré-inscrição, não precisa repetir: um consultor vai chamar você no WhatsApp.</p>
      <a class="btn btn-gold" href="{{ route('lp.sejafornecedor.index') }}#inscricao" style="margin-top:22px">Voltar ao formulário</a>
    </div>
  </div>
</section>
</main>
@endsection
