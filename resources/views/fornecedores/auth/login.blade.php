@extends('fornecedores.auth._layout')
@section('title', 'Entrar')

@section('content')
    <div class="fx-eyebrow">Acesso restrito</div>
    <h1>Entrar no painel</h1>
    <p class="fx-muted mb-4">Use o e-mail e a senha cadastrados pelo administrador.</p>

    @unless ($instalado)
        @include('fornecedores._partials.nao-instalado', ['arquivo' => '001_fase0.sql'])
    @endunless
    @include('fornecedores._partials.flash')

    <form method="POST" action="{{ route('forn.login.submit') }}" novalidate>
        @csrf
        <div class="mb-3">
            <label class="form-label" for="email">E-mail</label>
            <input type="email" id="email" name="email" value="{{ old('email') }}" class="form-control" autocomplete="username" required autofocus>
        </div>
        <div class="mb-3">
            <div class="d-flex justify-content-between align-items-baseline">
                <label class="form-label" for="password">Senha</label>
                <a href="{{ route('forn.password.request') }}" class="small">Esqueci minha senha</a>
            </div>
            <input type="password" id="password" name="password" class="form-control" autocomplete="current-password" required>
        </div>
        <div class="form-check mb-4">
            <input class="form-check-input" type="checkbox" name="remember" id="remember" value="1" @checked(old('remember'))>
            <label class="form-check-label" for="remember">Manter conectado neste dispositivo</label>
        </div>
        <button type="submit" class="btn btn-gold w-100"><i data-lucide="log-in"></i> Entrar</button>
    </form>
@endsection
