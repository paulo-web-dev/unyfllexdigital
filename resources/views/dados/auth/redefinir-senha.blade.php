@extends('dados.auth._layout')
@section('title', 'Nova senha')

@section('content')
    <div class="dg-eyebrow">Recuperar acesso</div>
    <h1>Criar nova senha</h1>
    <p class="dg-muted mb-4">A senha precisa ter pelo menos 8 caracteres.</p>

    @include('dados._partials.flash')

    <form method="POST" action="{{ route('dg.password.update') }}" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div class="mb-3">
            <label class="form-label" for="email">E-mail</label>
            <input type="email" id="email" name="email" value="{{ old('email', $email) }}" class="form-control" autocomplete="username" required>
        </div>
        <div class="mb-3">
            <label class="form-label" for="password">Nova senha</label>
            <input type="password" id="password" name="password" class="form-control" autocomplete="new-password" minlength="8" required autofocus>
        </div>
        <div class="mb-4">
            <label class="form-label" for="password_confirmation">Confirme a nova senha</label>
            <input type="password" id="password_confirmation" name="password_confirmation" class="form-control" autocomplete="new-password" minlength="8" required>
        </div>
        <button type="submit" class="btn btn-green w-100"><i data-lucide="key-round"></i> Salvar nova senha</button>
    </form>
    <p class="text-center mt-4 mb-0"><a href="{{ route('dg.login') }}">‹ Voltar para o login</a></p>
@endsection
