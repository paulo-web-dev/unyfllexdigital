<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') · Fornecedores Unyflex Digital</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="{{ asset('css/fornecedores/tokens.css') }}">
    <link rel="stylesheet" href="{{ asset('css/fornecedores/painel.css') }}">
</head>
<body class="fx-body">
<div class="fx-auth">
    <section class="fx-auth__art">
        <a class="fx-brand p-0 border-0" href="{{ route('forn.login') }}" style="height:auto">
            <span class="fx-brand__mark">U</span>
            <span class="fx-brand__txt"><strong>Unyflex Digital</strong><span>Fornecedores</span></span>
        </a>
        <div>
            <div class="fx-auth__headline">Quem disputa licitação <em>é o seu próximo aluno.</em></div>
            <p class="fx-auth__lead">Coleta no PNCP, base de empresas e operação comercial em um só painel, para levar o treinamento a quem vende para o poder público.</p>
        </div>
        <div class="fx-auth__stats">
            <div><strong>PNCP</strong>contratações públicas</div>
            <div><strong>CRM</strong>funil e rotas de ligação</div>
            <div><strong>IA</strong>leitura de atas</div>
        </div>
    </section>
    <section class="fx-auth__panel">
        <div class="fx-auth__box">
            @yield('content')
        </div>
    </section>
</div>
<script src="https://unpkg.com/lucide@0.383.0/dist/umd/lucide.min.js"></script>
<script>window.lucide && lucide.createIcons();</script>
</body>
</html>
