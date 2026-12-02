@extends('dados.auth._layout')
@section('title', 'Esqueci minha senha')

@section('content')
    <div class="dg-eyebrow">Recuperar acesso</div>
    <h1>Esqueci minha senha</h1>
    <p class="dg-muted mb-4">Informe seu e-mail. Se ele estiver cadastrado, enviaremos um link para criar uma nova senha.</p>

    @include('dados._partials.flash')

    <form method="POST" action="{{ route('dg.password.email') }}" novalidate>
        @csrf
        <div class="mb-4">
            <label class="form-label" for="email">E-mail</label>
            <input type="email" id="email" name="email" value="{{ old('email') }}" class="form-control" autocomplete="email" required autofocus>
        </div>
        <button type="submit" class="btn btn-green w-100"><i data-lucide="mail"></i> Enviar link</button>
    </form>
    <p class="text-center mt-4 mb-0"><a href="{{ route('dg.login') }}">‹ Voltar para o login</a></p>
@endsection
