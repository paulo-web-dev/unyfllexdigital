{{-- Cabeçalho da LP fora da página principal (obrigado, limite): mesmos links, apontando para a LP. --}}
@php($lp = route('lp.sejafornecedor.index'))
<header class="nav solid" id="nav">
  <div class="wrap">
    <a class="brand" href="{{ $lp }}" aria-label="Unyflex · Seja Fornecedor">
      <span class="brand-mark">U</span>
      <span><b>Unyflex</b><small>Seja Fornecedor</small></span>
    </a>
    <nav class="nav-links" aria-label="Seções">
      <a href="{{ $lp }}#consultoria">Consultoria 1h</a>
      <a href="{{ $lp }}#programacao">Programação</a>
      <a href="{{ $lp }}#professores">Professores</a>
      <a href="{{ $lp }}#investimento">Investimento</a>
      <a class="btn btn-gold" href="{{ $lp }}#inscricao">Pré-inscrição</a>
    </nav>
  </div>
</header>
