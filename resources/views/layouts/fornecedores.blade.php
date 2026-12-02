@php
    /** @var \App\Models\Fornecedores\Usuario $fornUsuario */
    $fornUsuario = $fornUsuario ?? \App\Models\Fornecedores\Usuario::atual();

    // Menu completo (CONTEXTO_FORNECEDORES.md §4). 'fase' = tela "em construção".
    $menu = [
        'Visão geral' => [
            ['rota' => 'forn.dashboard', 'ativo' => 'forn.dashboard', 'icone' => 'layout-dashboard', 'texto' => 'Dashboard', 'papeis' => null],
        ],
        'Coleta' => [
            ['rota' => 'forn.buscas.index', 'ativo' => 'forn.buscas.*', 'icone' => 'radar', 'texto' => 'Buscas', 'papeis' => ['admin', 'gestor']],
            ['rota' => 'forn.contratacoes.index', 'ativo' => 'forn.contratacoes.*', 'icone' => 'landmark', 'texto' => 'Contratações', 'papeis' => ['admin', 'gestor']],
            ['rota' => 'forn.atas.index', 'ativo' => 'forn.atas.*', 'icone' => 'file-search', 'texto' => 'Atas (IA)', 'papeis' => ['admin', 'gestor']],
            ['rota' => 'forn.empresas.index', 'ativo' => 'forn.empresas.*', 'icone' => 'building-2', 'texto' => 'Empresas', 'papeis' => null],
        ],
        'Comercial' => [
            ['rota' => 'forn.leads.index', 'ativo' => 'forn.leads.*', 'icone' => 'kanban-square', 'texto' => 'Leads (CRM)', 'papeis' => null],
            ['rota' => 'forn.rotas.minha', 'ativo' => 'forn.rotas.minha*', 'icone' => 'phone-call', 'texto' => 'Minha rota', 'papeis' => ['vendedor']],
            ['rota' => 'forn.rotas.index', 'ativo' => ['forn.rotas.index', 'forn.rotas.show'], 'icone' => 'route', 'texto' => 'Rotas de ligação', 'papeis' => ['admin', 'gestor']],
            ['rota' => 'forn.agenda.index', 'ativo' => 'forn.agenda.*', 'icone' => 'calendar-clock', 'texto' => 'Agenda', 'papeis' => null],
            ['rota' => 'forn.propostas.index', 'ativo' => 'forn.propostas.*', 'icone' => 'file-signature', 'texto' => 'Propostas', 'papeis' => null, 'se' => fn () => \App\Services\Fornecedores\Instalacao::propostas()],
        ],
        'Operação' => [
            ['rota' => 'forn.execucoes.index', 'ativo' => 'forn.execucoes.*', 'icone' => 'activity', 'texto' => 'Execuções', 'papeis' => ['admin', 'gestor']],
            ['rota' => 'forn.integracoes.index', 'ativo' => 'forn.integracoes.*', 'icone' => 'plug-zap', 'texto' => 'Integrações', 'papeis' => ['admin']],
        ],
        'Administração' => [
            ['rota' => 'forn.usuarios.index', 'ativo' => 'forn.usuarios.*', 'icone' => 'users', 'texto' => 'Usuários', 'papeis' => ['admin']],
            ['rota' => 'forn.configuracoes.index', 'ativo' => 'forn.configuracoes.*', 'icone' => 'sliders-horizontal', 'texto' => 'Configurações', 'papeis' => ['admin']],
        ],
    ];
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Painel') · Fornecedores Unyflex Digital</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=JetBrains+Mono:wght@400;500&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="{{ asset('css/fornecedores/tokens.css') }}">
    <link rel="stylesheet" href="{{ asset('css/fornecedores/painel.css') }}">
    @stack('head')
</head>
<body class="fx-body">
<div class="fx-shell">
    <aside class="fx-sidebar" aria-label="Menu principal">
        <a class="fx-brand" href="{{ route('forn.dashboard') }}">
            <span class="fx-brand__mark">U</span>
            <span class="fx-brand__txt"><strong>Unyflex Digital</strong><span>Fornecedores</span></span>
        </a>

        <nav class="fx-nav">
            @foreach ($menu as $secao => $itens)
                @php
                    $visiveis = array_filter($itens, fn ($i) => ($i['papeis'] === null || ($fornUsuario && $fornUsuario->temPapel(...$i['papeis']))) && (! isset($i['se']) || ($i['se'])()));
                @endphp
                @if (count($visiveis))
                    <div class="fx-nav__label">{{ $secao }}</div>
                    @foreach ($visiveis as $item)
                        <a href="{{ route($item['rota']) }}"
                           class="fx-nav__item {{ request()->routeIs($item['ativo']) ? 'is-active' : '' }}"
                           @if (request()->routeIs($item['ativo'])) aria-current="page" @endif>
                            <i data-lucide="{{ $item['icone'] }}"></i>
                            <span>{{ $item['texto'] }}</span>
                            @isset($item['fase'])<span class="fx-nav__tag">Fase {{ $item['fase'] }}</span>@endisset
                        </a>
                    @endforeach
                @endif
            @endforeach
        </nav>

        <div class="fx-sidebar__foot">Ambiente Fornecedores · Unyflex Digital</div>
    </aside>
    <div class="fx-backdrop"></div>

    <div class="fx-main">
        <header class="fx-topbar">
            <button type="button" class="fx-burger" data-fx-menu aria-label="Abrir menu"><i data-lucide="menu"></i></button>
            <div class="d-flex flex-column justify-content-center" style="min-width:0">
                <span class="fx-topbar__crumb">Fornecedores</span>
                <span class="fx-topbar__title">@yield('title', 'Painel')</span>
            </div>
            <div class="fx-topbar__spacer"></div>
            @if ($fornUsuario)
                <div class="fx-user">
                    <div class="fx-user__meta">
                        <strong>{{ $fornUsuario->nome }}</strong>
                        <span class="fx-role">{{ $fornUsuario->papelLabel() }}</span>
                    </div>
                    <div class="fx-user__avatar" title="{{ $fornUsuario->email }}">{{ $fornUsuario->iniciais }}</div>
                    <form method="POST" action="{{ route('forn.logout') }}" class="m-0">
                        @csrf
                        <button type="submit" class="fx-logout"><i data-lucide="log-out"></i><span>Sair</span></button>
                    </form>
                </div>
            @endif
        </header>

        <main class="fx-content">
            @include('fornecedores._partials.flash')
            @yield('content')
        </main>

        <footer class="fx-footer">© {{ date('Y') }} Unyflex Digital · Fornecedores. Dados de contratações: Portal Nacional de Contratações Públicas (PNCP).</footer>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/lucide@0.383.0/dist/umd/lucide.min.js"></script>
<script src="{{ asset('js/fornecedores/painel.js') }}"></script>
@stack('scripts')
</body>
</html>
