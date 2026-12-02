{{-- Página neutra do link público: token inválido, rascunho, aguardando aprovação, cancelada (404) ou expirada (aviso sem valores). Não mostra nada da proposta. --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>{{ $tipo === 'expirada' ? 'Proposta expirada' : 'Proposta indisponível' }} · Unyflex</title>
<style>
:root{--ink:#0F0E0C;--gold:#C9A227;--gold2:#E6C866;--cream:#FAF8F2;--muted:#6F675A}
*{box-sizing:border-box;margin:0;padding:0}
body{min-height:100vh;display:grid;place-items:center;background:var(--cream);color:var(--ink);font-family:system-ui,-apple-system,'Segoe UI',sans-serif;padding:24px 16px}
.box{max-width:440px;text-align:center}
.mark{width:52px;height:52px;border-radius:14px;margin:0 auto 18px;background:linear-gradient(135deg,var(--gold2),var(--gold));display:grid;place-items:center;font-weight:800;font-size:22px;color:#1B1503}
h1{font-size:22px;margin-bottom:10px}
p{color:var(--muted);line-height:1.5}
.c{margin-top:16px;font-weight:600;color:var(--ink)}
</style>
</head>
<body>
<div class="box">
    <div class="mark">U</div>
    @if ($tipo === 'expirada')
        <h1>Esta proposta expirou</h1>
        <p>O prazo de validade terminou. Fale com o seu consultor para receber uma proposta atualizada.</p>
        @if (! empty($consultor['nome_curto']))
            <p class="c">{{ $consultor['nome_curto'] }}@if (! empty($consultor['telefone'])) · {{ $consultor['telefone'] }}@endif</p>
        @endif
    @else
        <h1>Proposta indisponível</h1>
        <p>Este link não está disponível. Se você recebeu uma proposta da Unyflex, peça um novo link ao seu consultor.</p>
    @endif
</div>
</body>
</html>
