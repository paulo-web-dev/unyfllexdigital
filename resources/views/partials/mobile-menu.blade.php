<div class="mobile-menu" id="mobileMenu">
  <a href="{{ route('home') }}">Início</a>
  <a href="{{ route('cursos') }}">Minisséries</a>
  <a href="{{ route('sobre') }}">Sobre a Unyflex</a>
  <a href="{{ route('contato') }}">Contato</a>
  <a href="{{ route('login') }}">Entrar na plataforma</a>
  <div style="margin-top:20px;">
    <a href="{{ route('checkout') }}" class="btn-ux btn-ux-primary" style="width:100%; justify-content:center;">
      Garantir minha vaga — R$ {{ number_format(\App\Models\Classes::precoCatalogo(), 0, ',', '.') }}
    </a>
  </div>
</div>
