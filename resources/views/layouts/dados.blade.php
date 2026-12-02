@php
    /** @var \App\Models\DadosGerenciais\Usuario $dgUsuario */
    $dgUsuario = $dgUsuario ?? \App\Models\DadosGerenciais\Usuario::atual();

    // Menu completo (CONTEXTO_DADOS_GERENCIAIS.md §4). 'fase' = tela "em construção".
    $menu = [
        'Visão geral' => [
            ['rota' => 'dg.dashboard', 'ativo' => 'dg.dashboard', 'icone' => 'layout-dashboard', 'texto' => 'Dashboard', 'papeis' => null],
        ],
        'Análise' => [
            ['rota' => 'dg.municipios.index', 'ativo' => 'dg.municipios.*', 'icone' => 'map-pinned', 'texto' => 'Municípios', 'papeis' => null],
            ['rota' => 'dg.contratacoes.index', 'ativo' => 'dg.contratacoes.*', 'icone' => 'landmark', 'texto' => 'Contratações', 'papeis' => null],
            ['rota' => 'dg.fornecedores.index', 'ativo' => 'dg.fornecedores.*', 'icone' => 'building-2', 'texto' => 'Fornecedores', 'papeis' => null],
            ['rota' => 'dg.mercado', 'ativo' => 'dg.mercado', 'icone' => 'target', 'texto' => 'Mercado', 'papeis' => null, 'fase' => 2],
        ],
        'Coleta' => [
            ['rota' => 'dg.coletas.index', 'ativo' => 'dg.coletas.*', 'icone' => 'radar', 'texto' => 'Coletas', 'papeis' => ['admin', 'gestor']],
            ['rota' => 'dg.execucoes.index', 'ativo' => 'dg.execucoes.*', 'icone' => 'activity', 'texto' => 'Execuções', 'papeis' => ['admin', 'gestor']],
        ],
        'Administração' => [
            ['rota' => 'dg.integracoes', 'ativo' => 'dg.integracoes*', 'icone' => 'plug-zap', 'texto' => 'Integrações', 'papeis' => ['admin']],
            ['rota' => 'dg.usuarios.index', 'ativo' => 'dg.usuarios.*', 'icone' => 'users', 'texto' => 'Usuários', 'papeis' => ['admin']],
            ['rota' => 'dg.configuracoes', 'ativo' => 'dg.configuracoes*', 'icone' => 'sliders-horizontal', 'texto' => 'Configurações', 'papeis' => ['admin']],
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
    <title>@yield('title', 'Painel') · Dados Gerenciais Unyflex Digital</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=JetBrains+Mono:wght@400;500&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="{{ asset('css/dados/tokens.css') }}">
    <link rel="stylesheet" href="{{ asset('css/dados/painel.css') }}">
    @stack('head')
</head>
<body class="dg-body">
<div class="dg-shell">
    <aside class="dg-sidebar" aria-label="Menu principal">
        <a class="dg-brand" href="{{ route('dg.dashboard') }}">
            <span class="dg-brand__mark"><i data-lucide="bar-chart-3"></i></span>
            <span class="dg-brand__txt"><strong>Unyflex Digital</strong><span>Dados Gerenciais</span></span>
        </a>

        <nav class="dg-nav">
            @foreach ($menu as $secao => $itens)
                @php
                    $visiveis = array_filter($itens, fn ($i) => $i['papeis'] === null || ($dgUsuario && $dgUsuario->temPapel(...$i['papeis'])));
                @endphp
                @if (count($visiveis))
                    <div class="dg-nav__label">{{ $secao }}</div>
                    @foreach ($visiveis as $item)
                        @php $ativo = request()->routeIs($item['ativo']); @endphp
                        <a href="{{ route($item['rota']) }}" class="dg-nav__item {{ $ativo ? 'is-active' : '' }}" @if ($ativo) aria-current="page" @endif>
                            <i data-lucide="{{ $item['icone'] }}"></i>
                            <span>{{ $item['texto'] }}</span>
                            @isset($item['fase'])<span class="dg-nav__tag">Fase {{ $item['fase'] }}</span>@endisset
                        </a>
                    @endforeach
                @endif
            @endforeach
        </nav>

        <div class="dg-sidebar__foot">Valores contratados (PNCP), não valores pagos.</div>
    </aside>
    <div class="dg-backdrop"></div>

    <div class="dg-main">
        <header class="dg-topbar">
            <button type="button" class="dg-burger" data-dg-menu aria-label="Abrir menu"><i data-lucide="menu"></i></button>
            <div class="d-flex flex-column justify-content-center" style="min-width:0">
                <span class="dg-topbar__crumb">Dados Gerenciais</span>
                <span class="dg-topbar__title">@yield('title', 'Painel')</span>
            </div>
            <div class="dg-topbar__spacer"></div>
            @if ($dgUsuario)
                <div class="dg-user">
                    <div class="dg-user__meta">
                        <strong>{{ $dgUsuario->nome }}</strong>
                        <span class="dg-role">{{ $dgUsuario->papelLabel() }}</span>
                    </div>
                    <div class="dg-user__avatar" title="{{ $dgUsuario->email }}">{{ $dgUsuario->iniciais }}</div>
                    <form method="POST" action="{{ route('dg.logout') }}" class="m-0">
                        @csrf
                        <button type="submit" class="dg-logout"><i data-lucide="log-out"></i><span>Sair</span></button>
                    </form>
                </div>
            @endif
        </header>

        <main class="dg-content">
            @include('dados._partials.flash')
            @yield('content')
        </main>

        <footer class="dg-footer">© {{ date('Y') }} Unyflex Digital · Dados Gerenciais. Fonte: Portal Nacional de Contratações Públicas (PNCP). Os valores são <strong>contratados</strong> (homologação, contrato, empenho), não pagos.</footer>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/lucide@0.383.0/dist/umd/lucide.min.js"></script>
<script src="{{ asset('js/dados/painel.js') }}"></script>
@stack('scripts')
</body>
</html>
