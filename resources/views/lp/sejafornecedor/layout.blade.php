{{--
  Layout próprio da LP "Seja Fornecedor" (não usa layouts.site: CSS e cabeçalho próprios).
  Meta Pixel BASE (init + PageView) em todas as páginas. O evento Lead fica SÓ em obrigado.blade.php.
--}}
@php($c = config('lp_sejafornecedor'))
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title')</title>
@yield('meta')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;500;600;700;800&family=Instrument+Serif:ital@0;1&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<!-- Meta Pixel (base) — o evento Lead dispara só na página de obrigado -->
<script>
!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');
fbq('init','{{ $c['pixel_id'] }}');fbq('track','PageView');
</script>
@stack('pixel')
<link rel="stylesheet" href="{{ asset('lp/sejafornecedor/css/lp.css') }}?v={{ @filemtime(public_path('lp/sejafornecedor/css/lp.css')) }}">
</head>
<body>
@yield('conteudo')
@stack('scripts')
</body>
</html>
