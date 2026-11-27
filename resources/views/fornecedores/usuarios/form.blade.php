@extends('layouts.fornecedores')
@php $editando = $usuario->exists; @endphp
@section('title', $editando ? 'Editar usuário' : 'Novo usuário')

@section('content')
    <div class="fx-page-head">
        <div>
            <div class="fx-eyebrow"><a href="{{ route('forn.usuarios.index') }}" class="text-decoration-none">Usuários</a></div>
            <h1>{{ $editando ? $usuario->nome : 'Novo usuário' }}</h1>
            <p>{{ $editando ? 'Atualize os dados, o papel ou a meta do usuário.' : 'Cadastre um administrador, gestor ou vendedor.' }}</p>
        </div>
    </div>

    <form method="POST" action="{{ $editando ? route('forn.usuarios.update', $usuario) : route('forn.usuarios.store') }}" novalidate>
        @csrf
        @if ($editando) @method('PUT') @endif

        <div class="row g-3">
            <div class="col-lg-8">
                <div class="fx-card">
                    <div class="fx-card__head"><h2>Dados de acesso</h2></div>
                    <div class="fx-card__body">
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

                <div class="fx-card mt-3">
                    <div class="fx-card__head"><h2>Contato e meta</h2></div>
                    <div class="fx-card__body">
                        <div class="row g-3">
                            <div class="col-md-5">
                                <label class="form-label" for="telefone">Telefone</label>
                                <input type="text" id="telefone" name="telefone" value="{{ old('telefone', $usuario->telefone) }}" class="form-control @error('telefone') is-invalid @enderror" maxlength="20" placeholder="(41) 99999-0000">
                                @error('telefone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="ramal">Ramal</label>
                                <input type="text" id="ramal" name="ramal" value="{{ old('ramal', $usuario->ramal) }}" class="form-control @error('ramal') is-invalid @enderror" maxlength="10">
                                @error('ramal')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="meta_ligacoes_dia">Meta de ligações/dia</label>
                                <input type="number" id="meta_ligacoes_dia" name="meta_ligacoes_dia" value="{{ old('meta_ligacoes_dia', $usuario->meta_ligacoes_dia) }}" class="form-control @error('meta_ligacoes_dia') is-invalid @enderror" min="0" max="1000">
                                @error('meta_ligacoes_dia')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                <div class="form-text">Usada nas rotas de ligação (Fase 2).</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="fx-card">
                    <div class="fx-card__head"><h2>Papel</h2></div>
                    <div class="fx-card__body">
                        @php
                            $descricoes = [
                                'admin' => 'Tudo, incluindo usuários, integrações e configurações.',
                                'gestor' => 'CRM de todos, buscas, execuções e relatórios. Sem configurações.',
                                'vendedor' => 'Só os próprios leads e rotas. Empresas em modo leitura.',
                            ];
                            $papelAtual = old('papel', $usuario->papel);
                        @endphp
                        @foreach (config('fornecedores.papeis') as $k => $v)
                            <div class="form-check mb-3">
                                <input class="form-check-input" type="radio" name="papel" id="papel_{{ $k }}" value="{{ $k }}" @checked($papelAtual === $k)>
                                <label class="form-check-label" for="papel_{{ $k }}">
                                    <strong>{{ $v }}</strong><br><span class="small fx-muted">{{ $descricoes[$k] }}</span>
                                </label>
                            </div>
                        @endforeach
                        @error('papel')<div class="text-danger small">{{ $message }}</div>@enderror
                        <hr>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" name="ativo" id="ativo" value="1" @checked(old('ativo', $usuario->ativo))>
                            <label class="form-check-label" for="ativo"><strong>Usuário ativo</strong><br><span class="small fx-muted">Inativo não consegue entrar. O histórico é mantido.</span></label>
                        </div>
                    </div>
                </div>

                <div class="d-grid gap-2 mt-3">
                    <button type="submit" class="btn btn-gold"><i data-lucide="save"></i> {{ $editando ? 'Salvar alterações' : 'Criar usuário' }}</button>
                    <a href="{{ route('forn.usuarios.index') }}" class="btn btn-ghost">Cancelar</a>
                </div>
            </div>
        </div>
    </form>
@endsection
