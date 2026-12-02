@extends('layouts.dados')
@section('title', 'Usuários')
@php use App\Services\DadosGerenciais\Formatador as F; @endphp

@section('content')
    <div class="dg-page-head">
        <div>
            <div class="dg-eyebrow">Administração</div>
            <h1>Usuários</h1>
            <p>Administradores, gestores e usuários de consulta do ambiente Dados Gerenciais.</p>
        </div>
        <div class="dg-actions">
            <a href="{{ route('dg.usuarios.create') }}" class="btn btn-green"><i data-lucide="user-plus"></i> Novo usuário</a>
        </div>
    </div>

    <div class="dg-card">
        <form method="GET" class="dg-filters">
            <div style="flex:1 1 240px">
                <label class="form-label" for="busca">Buscar</label>
                <input type="search" id="busca" name="busca" value="{{ $busca }}" class="form-control" placeholder="Nome ou e-mail">
            </div>
            <div>
                <label class="form-label" for="papel">Papel</label>
                <select id="papel" name="papel" class="form-select" data-dg-autosubmit>
                    <option value="">Todos</option>
                    @foreach (config('dados_gerenciais.papeis') as $k => $v)
                        <option value="{{ $k }}" @selected($papel === $k)>{{ $v }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="form-label" for="ativo">Situação</label>
                <select id="ativo" name="ativo" class="form-select" data-dg-autosubmit>
                    <option value="">Todos</option>
                    <option value="1" @selected($ativo === '1')>Ativos</option>
                    <option value="0" @selected($ativo === '0')>Inativos</option>
                </select>
            </div>
            <button class="btn btn-ink"><i data-lucide="search"></i> Filtrar</button>
        </form>

        @if ($usuarios->isEmpty())
            <div class="dg-empty">
                <div class="dg-empty__icon"><i data-lucide="users"></i></div>
                <strong>Nenhum usuário encontrado</strong>
                Ajuste os filtros ou cadastre um novo usuário.
            </div>
        @else
            <div class="table-responsive">
                <table class="table dg-table align-middle">
                    <thead>
                    <tr><th>Nome</th><th>Papel</th><th>Último login</th><th>Situação</th><th></th></tr>
                    </thead>
                    <tbody>
                    @foreach ($usuarios as $u)
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="dg-user__avatar" style="width:32px;height:32px;font-size:12px;box-shadow:none">{{ $u->iniciais }}</span>
                                    <div>
                                        <div class="dg-strong">{{ $u->nome }}</div>
                                        <div class="small dg-muted">{{ $u->email }}</div>
                                    </div>
                                </div>
                            </td>
                            <td><span class="dg-badge dg-badge--{{ $u->papel === 'admin' ? 'brand' : ($u->papel === 'gestor' ? 'info' : 'neutral') }}">{{ $u->papelLabel() }}</span></td>
                            <td class="small dg-muted">{{ F::dataHora($u->ultimo_login_em, 'nunca') }}</td>
                            <td>
                                @if ($u->ativo)
                                    <span class="dg-badge dg-badge--success"><i data-lucide="check"></i> Ativo</span>
                                @else
                                    <span class="dg-badge dg-badge--neutral"><i data-lucide="pause"></i> Inativo</span>
                                @endif
                            </td>
                            <td class="text-end"><a href="{{ route('dg.usuarios.edit', $u) }}" class="btn btn-sm btn-outline-green"><i data-lucide="pencil"></i> Editar</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @include('dados._partials.paginacao', ['paginator' => $usuarios])
    </div>
@endsection
