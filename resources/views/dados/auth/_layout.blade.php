<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') · Dados Gerenciais Unyflex Digital</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="{{ asset('css/dados/tokens.css') }}">
    <link rel="stylesheet" href="{{ asset('css/dados/painel.css') }}">
</head>
<body class="dg-body">
<div class="dg-auth">
    <section class="dg-auth__art">
        <a class="dg-brand p-0 border-0" href="{{ route('dg.login') }}" style="height:auto">
            <span class="dg-brand__mark"><i data-lucide="bar-chart-3"></i></span>
            <span class="dg-brand__txt"><strong>Unyflex Digital</strong><span>Dados Gerenciais</span></span>
        </a>
        <div>
            <div class="dg-auth__headline">Quanto cada município investe em capacitação <em>e quanto passa pela Unyflex.</em></div>
            <p class="dg-auth__lead">Contratações públicas do PNCP organizadas por município e por ano: total contratado, capacitação, participação da Unyflex e concorrentes.</p>
        </div>
        <div class="dg-auth__stats">
            <div><strong>PNCP</strong>contratações e contratos</div>
            <div><strong>PR · SC</strong>municípios por ano</div>
            <div><strong>%</strong>participação Unyflex</div>
        </div>
    </section>
    <section class="dg-auth__panel">
        <div class="dg-auth__box">
            @yield('content')
        </div>
    </section>
</div>
<script src="https://unpkg.com/lucide@0.383.0/dist/umd/lucide.min.js"></script>
<script>window.lucide && lucide.createIcons();</script>
</body>
</html>
