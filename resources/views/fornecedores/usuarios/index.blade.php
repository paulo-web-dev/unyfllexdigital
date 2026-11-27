@extends('layouts.fornecedores')
@section('title', 'Usuários')
@php use App\Services\Fornecedores\Formatador as F; @endphp

@section('content')
    <div class="fx-page-head">
        <div>
            <div class="fx-eyebrow">Administração</div>
            <h1>Usuários</h1>
            <p>Administradores, gestores e vendedores do ambiente Fornecedores.</p>
        </div>
        <div class="fx-actions">
            <a href="{{ route('forn.usuarios.create') }}" class="btn btn-gold"><i data-lucide="user-plus"></i> Novo usuário</a>
        </div>
    </div>

    <div class="fx-card">
        <form method="GET" class="fx-filters">
            <div style="flex:1 1 240px">
                <label class="form-label" for="busca">Buscar</label>
                <input type="search" id="busca" name="busca" value="{{ $busca }}" class="form-control" placeholder="Nome ou e-mail">
            </div>
            <div>
                <label class="form-label" for="papel">Papel</label>
                <select id="papel" name="papel" class="form-select" data-fx-autosubmit>
                    <option value="">Todos</option>
                    @foreach (config('fornecedores.papeis') as $k => $v)
                        <option value="{{ $k }}" @selected($papel === $k)>{{ $v }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="form-label" for="ativo">Situação</label>
                <select id="ativo" name="ativo" class="form-select" data-fx-autosubmit>
                    <option value="">Todos</option>
                    <option value="1" @selected($ativo === '1')>Ativos</option>
                    <option value="0" @selected($ativo === '0')>Inativos</option>
                </select>
            </div>
            <button class="btn btn-ink"><i data-lucide="search"></i> Filtrar</button>
        </form>

        @if ($usuarios->isEmpty())
            <div class="fx-empty">
                <div class="fx-empty__icon"><i data-lucide="users"></i></div>
                <strong>Nenhum usuário encontrado</strong>
                Ajuste os filtros ou cadastre um novo usuário.
            </div>
        @else
            <div class="table-responsive">
                <table class="table fx-table align-middle">
                    <thead>
                    <tr><th>Nome</th><th>Papel</th><th>Contato</th><th class="text-end">Meta/dia</th><th>Último login</th><th>Situação</th><th></th></tr>
                    </thead>
                    <tbody>
                    @foreach ($usuarios as $u)
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="fx-user__avatar" style="width:32px;height:32px;font-size:12px;box-shadow:none">{{ $u->iniciais }}</span>
                                    <div>
                                        <div class="fx-strong">{{ $u->nome }}</div>
                                        <div class="small fx-muted">{{ $u->email }}</div>
                                    </div>
                                </div>
                            </td>
                            <td><span class="fx-badge fx-badge--{{ $u->papel === 'admin' ? 'gold' : ($u->papel === 'gestor' ? 'info' : 'neutral') }} fx-badge--plain">{{ $u->papelLabel() }}</span></td>
                            <td class="small">
                                {{ $u->telefone ?: '—' }}@if ($u->ramal) <span class="fx-muted">· ramal {{ $u->ramal }}</span>@endif
                            </td>
                            <td class="text-end">{{ $u->meta_ligacoes_dia !== null ? F::numero($u->meta_ligacoes_dia) : '—' }}</td>
                            <td class="small fx-muted">{{ F::dataHora($u->ultimo_login_em, 'nunca') }}</td>
                            <td>
                                <span class="fx-badge fx-badge--{{ $u->ativo ? 'success' : 'neutral' }}">{{ $u->ativo ? 'Ativo' : 'Inativo' }}</span>
                            </td>
                            <td class="text-end"><a href="{{ route('forn.usuarios.edit', $u) }}" class="btn btn-sm btn-outline-gold"><i data-lucide="pencil"></i> Editar</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @include('fornecedores._partials.paginacao', ['paginator' => $usuarios])
    </div>
@endsection
