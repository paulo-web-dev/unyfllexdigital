{{--
  Página de pagamento da proposta (009): /proposta/{token}/pagar. Pública, noindex, responsiva, identidade dourada.
  Valores SÓ do snapshot ($o = PagamentoPropostaService::opcoes(), em centavos). Nenhum dado de cartão aqui:
  o cartão é digitado na fatura do Asaas (invoiceUrl), para onde o POST redireciona.
--}}
@php
    use App\Services\Fornecedores\PropostaPrecoService as P;
    use App\Services\Fornecedores\PropostaService as PS;
    $brl = fn (int $c) => P::brl($c);
    $l = $s['lead'] ?? [];
    $c = $s['consultor'] ?? [];
    $n = (int) ($s['participantes'] ?? $p->participantes);
    $fontes = asset('fornecedores/proposta/fonts');
    $parcelaSel = (int) old('parcelas', $o['parcelas_max'] ?? 10);
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Pagamento · Proposta {{ $p->numero }} · Unyflex</title>
<style>
@font-face{font-family:'Sora';font-weight:100 800;font-display:swap;src:url('{{ $fontes }}/sora.woff2') format('woff2')}
@font-face{font-family:'Inter';font-weight:100 900;font-display:swap;src:url('{{ $fontes }}/inter.woff2') format('woff2')}
:root{--ink:#0F0E0C;--ink2:#1A1814;--gold:#C9A227;--gold2:#E6C866;--gold3:#F7EFD2;--goldd:#8A6D12;--cream:#FAF8F2;--text:#2A2620;--muted:#6F675A;--line:#E7E1D3;--ok:#1F7A4D;--erro:#A3261B;
--fh:'Sora',system-ui,sans-serif;--fb:'Inter',system-ui,-apple-system,'Segoe UI',sans-serif}
*{box-sizing:border-box;margin:0;padding:0}
body{background:var(--cream);color:var(--text);font-family:var(--fb);font-size:15px;line-height:1.5;min-height:100vh}
.bar{background:var(--ink);color:#fff;padding:12px 18px;display:flex;align-items:center;gap:12px}
.bar b{font-family:var(--fh);color:var(--gold2);letter-spacing:.05em}
.bar span{color:#bdb5a4;font-size:13px}
.bar a{margin-left:auto;color:var(--gold2);font-size:13px;text-decoration:none}
main{max-width:860px;margin:0 auto;padding:26px 16px 60px}
h1{font-family:var(--fh);font-size:26px;line-height:1.2;color:var(--ink);margin-bottom:6px}
.sub{color:var(--muted);margin-bottom:22px}
.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:20px;margin-bottom:16px}
.resumo{display:grid;grid-template-columns:1fr auto;gap:8px 18px;align-items:end}
.resumo small{display:block;color:var(--muted);font-size:12px;text-transform:uppercase;letter-spacing:.06em}
.resumo .emp{font-family:var(--fh);font-weight:700;font-size:18px;color:var(--ink)}
.resumo .total{text-align:right;font-family:var(--fh);font-weight:800;font-size:24px;color:var(--ink)}
h2{font-family:var(--fh);font-size:16px;color:var(--ink);margin-bottom:4px}
.dica{color:var(--muted);font-size:13px;margin-bottom:14px}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.grid .full{grid-column:1/-1}
label{display:block;font-size:13px;font-weight:600;margin-bottom:4px;color:var(--ink2)}
input,select{width:100%;padding:11px 12px;border:1px solid var(--line);border-radius:10px;font:inherit;background:#fff;color:var(--text)}
input:focus,select:focus{outline:2px solid var(--gold2);border-color:var(--gold)}
.opcoes{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}
.op{border:1px solid var(--line);border-radius:14px;padding:18px;display:flex;flex-direction:column;gap:8px;background:#fff}
.op.hl{border-color:var(--gold);background:linear-gradient(180deg,var(--gold3),#fff 70%)}
.op small{font-size:12px;text-transform:uppercase;letter-spacing:.06em;color:var(--goldd);font-weight:700}
.op .v{font-family:var(--fh);font-weight:800;font-size:22px;color:var(--ink)}
.op .de{color:var(--muted);text-decoration:line-through;font-size:13px}
.op p{color:var(--muted);font-size:13px;flex:1}
.op button{border:0;border-radius:999px;padding:12px 14px;font-family:var(--fh);font-weight:700;font-size:14px;cursor:pointer;background:var(--ink);color:#fff}
.op.hl button{background:linear-gradient(135deg,var(--gold2),var(--gold));color:#1B1503}
.op button:disabled{opacity:.6;cursor:wait}
.msg{border-radius:12px;padding:14px 16px;margin-bottom:16px;font-size:14px}
.msg.erro{background:#FBEAE8;color:var(--erro);border:1px solid #F1C6C1}
.msg.ok{background:#E7F4EC;color:var(--ok);border:1px solid #BFE0CC}
.msg.info{background:var(--gold3);color:var(--ink2);border:1px solid var(--gold2)}
.seg{display:flex;gap:10px;align-items:center;color:var(--muted);font-size:12px;margin-top:6px}
.consultor{color:var(--muted);font-size:13px;margin-top:18px;text-align:center}
@media (max-width:720px){.opcoes{grid-template-columns:1fr}.grid{grid-template-columns:1fr}.resumo{grid-template-columns:1fr}.resumo .total{text-align:left}h1{font-size:22px}}
</style>
</head>
<body>
<div class="bar"><b>UNYFLEX</b><span>Proposta {{ $p->numero }}</span><a href="{{ route('proposta.publica', $token) }}">Ver proposta</a></div>
<main>
    <h1>Pagamento da inscrição</h1>
    <p class="sub">{{ config('imersao_sejafornecedor.nome') }} · {{ $s['imersao']['evento']['datas_curtas'] ?? '' }}{{ ! empty($s['imersao']['evento']['cidade']) ? ' · '.$s['imersao']['evento']['cidade'] : '' }}</p>

    <div class="card resumo">
        <div>
            <small>Empresa</small>
            <div class="emp">{{ $l['razao_social'] ?? ($l['nome'] ?? '') }}</div>
            <div class="dica" style="margin:4px 0 0">{{ $n === 1 ? '1 participante' : $n.' participantes' }}{{ ! empty($l['cnpj']) ? ' · CNPJ '.\App\Services\Fornecedores\Formatador::cnpj($l['cnpj']) : '' }}</div>
        </div>
        <div>
            <small style="text-align:right">Investimento</small>
            <div class="total">{{ P::brl(P::centavos($p->valor_final)) }}</div>
        </div>
    </div>

    @if ($bloqueio)
        <div class="msg {{ $paga ? 'ok' : 'info' }}">{{ $bloqueio }}</div>
    @else
        @if (session('erro'))<div class="msg erro" role="alert">{{ session('erro') }}</div>@endif
        @if ($errors->any())<div class="msg erro" role="alert">{{ $errors->first() }}</div>@endif

        <form method="POST" action="{{ route('proposta.publica.pagar.enviar', $token) }}" id="form-pagar">
            @csrf
            <div class="card">
                <h2>Quem vai pagar</h2>
                <p class="dica">A nota fiscal sai no nome e no documento informados aqui. Confira antes de escolher a forma de pagamento.</p>
                <div class="grid">
                    <div class="full"><label for="nome">Nome ou razão social</label>
                        <input id="nome" name="nome" maxlength="150" required autocomplete="organization" value="{{ old('nome', $pagador['nome']) }}"></div>
                    <div><label for="cpf_cnpj">CPF ou CNPJ</label>
                        <input id="cpf_cnpj" name="cpf_cnpj" maxlength="20" required inputmode="numeric" value="{{ old('cpf_cnpj', $pagador['cpf_cnpj']) }}"></div>
                    <div><label for="telefone">Telefone com DDD</label>
                        <input id="telefone" name="telefone" maxlength="20" required inputmode="tel" autocomplete="tel" value="{{ old('telefone', $pagador['telefone']) }}"></div>
                    <div class="full"><label for="email">E-mail</label>
                        <input id="email" name="email" type="email" maxlength="150" required autocomplete="email" value="{{ old('email', $pagador['email']) }}"></div>
                </div>
            </div>

            <div class="opcoes">
                <div class="op hl">
                    <small>Pix à vista{{ $o['pix_aplicavel'] ? ' · '.PS::pct($o['pix_percentual']).' de desconto' : '' }}</small>
                    @if ($o['pix_aplicavel'])<span class="de">{{ $brl($o['final']) }}</span>@endif
                    <span class="v">{{ $brl($o['pix']) }}</span>
                    <p>QR Code e Pix copia e cola na próxima tela. A vaga é garantida assim que o pagamento cai.</p>
                    <button type="submit" name="forma" value="pix">Pagar com Pix</button>
                </div>
                <div class="op">
                    <small>Cartão de crédito</small>
                    <label for="parcelas" style="margin:0">Parcelas sem juros</label>
                    <select id="parcelas" name="parcelas">
                        @foreach ($o['parcelas'] as $qtd => $pc)
                            <option value="{{ $qtd }}" @selected($qtd === $parcelaSel)>{{ $qtd === 1 ? '1x de '.$brl($pc['parcela']) : $qtd.'x de '.$brl($pc['parcela']).($pc['ultima'] !== $pc['parcela'] ? ' (última '.$brl($pc['ultima']).')' : '') }}</option>
                        @endforeach
                    </select>
                    <p>Total {{ $brl($o['final']) }}. Você digita o cartão na página segura do Asaas.</p>
                    <button type="submit" name="forma" value="cartao">Pagar com cartão</button>
                </div>
                <div class="op">
                    <small>Boleto à vista</small>
                    <span class="v">{{ $brl($o['final']) }}</span>
                    <p>Vence em {{ \Carbon\Carbon::parse($o['boleto_vencimento'])->format('d/m/Y') }}. A vaga é confirmada após a compensação.</p>
                    <button type="submit" name="forma" value="boleto">Gerar boleto</button>
                </div>
            </div>
            <p class="seg">Pagamento processado pelo Asaas. Nenhum dado de cartão passa pela Unyflex.</p>
        </form>
    @endif

    @if (! empty($c['nome_curto']))
        <p class="consultor">Dúvidas? Fale com {{ $c['nome_curto'] }}{{ ! empty($c['telefone']) ? ' · '.$c['telefone'] : '' }}{{ ! empty($c['email']) ? ' · '.$c['email'] : '' }}</p>
    @endif
</main>
<script>
(function () {
  var f = document.getElementById('form-pagar');
  if (!f) { return; }
  // voltou da fatura do Asaas pelo "voltar" do navegador: libera os botões de novo
  window.addEventListener('pageshow', function (e) { if (e.persisted) { window.location.reload(); } });
  f.addEventListener('submit', function (e) {
    var b = e.submitter;
    if (f.dataset.enviando) { e.preventDefault(); return; }
    f.dataset.enviando = '1';
    if (b) {
      // o botão desabilitado não iria no POST: leva a forma num campo escondido
      var h = document.createElement('input'); h.type = 'hidden'; h.name = 'forma'; h.value = b.value; f.appendChild(h);
      setTimeout(function () { f.querySelectorAll('button').forEach(function (x) { x.disabled = true; }); b.textContent = 'Gerando cobrança…'; }, 0);
    }
  });
})();
</script>
</body>
</html>
