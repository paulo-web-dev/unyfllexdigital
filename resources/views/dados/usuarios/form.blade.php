@extends('layouts.dados')
@php $editando = $usuario->exists; @endphp
@section('title', $editando ? 'Editar usuário' : 'Novo usuário')

@section('content')
    <div class="dg-page-head">
        <div>
            <div class="dg-eyebrow"><a href="{{ route('dg.usuarios.index') }}">Usuários</a></div>
            <h1>{{ $editando ? $usuario->nome : 'Novo usuário' }}</h1>
            <p>{{ $editando ? 'Atualize os dados, o papel ou a situação do usuário.' : 'Cadastre um administrador, gestor ou usuário de consulta.' }}</p>
        </div>
    </div>

    <form method="POST" action="{{ $editando ? route('dg.usuarios.update', $usuario) : route('dg.usuarios.store') }}" novalidate data-dg-once>
        @csrf
        @if ($editando) @method('PUT') @endif

        <div class="row g-3">
            <div class="col-lg-8">
                <div class="dg-card">
                    <div class="dg-card__head"><h2>Dados de acesso</h2></div>
                    <div class="dg-card__body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="nome">Nome</label>
                                <input type="text" id="nome" name="nome" value="{{ old('nome', $usuario->nome) }}" class="form-control @error('nome') is-invalid @enderror" maxlength="120" required>
                                @error('nome')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="email">E-mail</label>
                                <input type="email" id="email" name="email" value="{{ old('email', $usuario->email) }}" class="form-control @error('email') is-invalid @enderror" maxlength="190" required>
                                @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="password">{{ $editando ? 'Nova senha' : 'Senha inicial' }}</label>
                                <input type="password" id="password" name="password" class="form-control @error('password') is-invalid @enderror" autocomplete="new-password" minlength="8" {{ $editando ? '' : 'required' }}>
                                @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                <div class="form-text">{{ $editando ? 'Deixe em branco para manter a senha atual.' : 'Mínimo de 8 caracteres. O usuário pode trocar depois em "Esqueci minha senha".' }}</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="password_confirmation">Confirme a senha</label>
                                <input type="password" id="password_confirmation" name="password_confirmation" class="form-control" autocomplete="new-password" minlength="8">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="dg-card">
                    <div class="dg-card__head"><h2>Papel</h2></div>
                    <div class="dg-card__body">
                        @php
                            $descricoes = [
                                'admin' => 'Tudo, incluindo usuários, integrações e configurações.',
                                'gestor' => 'Consulta tudo, cria coletas, reclassifica e edita campos internos. Sem usuários e configurações.',
                                'consulta' => 'Só leitura em todas as telas.',
                            ];
                            $papelAtual = old('papel', $usuario->papel);
                        @endphp
                        @foreach (config('dados_gerenciais.papeis') as $k => $v)
                            <div class="form-check mb-3">
                                <input class="form-check-input" type="radio" name="papel" id="papel_{{ $k }}" value="{{ $k }}" @checked($papelAtual === $k)>
                                <label class="form-check-label" for="papel_{{ $k }}">
                                    <strong>{{ $v }}</strong><br><span class="small dg-muted">{{ $descricoes[$k] }}</span>
                                </label>
                            </div>
                        @endforeach
                        @error('papel')<div class="text-danger small">{{ $message }}</div>@enderror
                        <hr>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" name="ativo" id="ativo" value="1" @checked(old('ativo', $usuario->ativo))>
                            <label class="form-check-label" for="ativo"><strong>Usuário ativo</strong><br><span class="small dg-muted">Inativo não consegue entrar. O histórico é mantido.</span></label>
                        </div>
                    </div>
                </div>

                <div class="d-grid gap-2 mt-3">
                    <button type="submit" class="btn btn-green"><i data-lucide="save"></i> {{ $editando ? 'Salvar alterações' : 'Criar usuário' }}</button>
                    <a href="{{ route('dg.usuarios.index') }}" class="btn btn-ghost">Cancelar</a>
                </div>
            </div>
        </div>
    </form>
@endsection
