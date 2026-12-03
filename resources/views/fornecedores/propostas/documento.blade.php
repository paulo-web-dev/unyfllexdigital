{{--
  Documento da proposta (7 páginas A4). Visual e textos = docs/fornecedores/proposta-prototipo/proposta.html.
  Alimentado SÓ por $s (snapshot congelado na emissão) — nunca pelo config atual.
  $modo: 'pdf' (Gotenberg: assets com nome simples, enviados junto) | 'impressao' (navegador → Salvar como PDF) | 'web' (link público).
  $baixarUrl: destino do botão "Baixar PDF" no modo web.
--}}
@php
    use App\Services\Fornecedores\PropostaPrecoService as P;
    use App\Services\Fornecedores\PropostaService as PS;
    $im = $s['imersao']; $ev = $im['evento']; $v = $s['valores']; $c = $s['consultor']; $l = $s['lead'];
    $img = fn (string $n) => $modo === 'pdf' ? $n : asset('fornecedores/proposta/img/'.$n);
    $brl = fn (int $cent) => P::brl($cent);
    $dt = fn (?string $ymd) => $ymd ? \Carbon\Carbon::parse($ymd)->format('d/m/Y') : '';
    $empresaCurta = PS::empresaCurta((string) $l['nome']);
    $ac = $s['contato_ac'] ?: ($l['contato'] ?? null);
    $primeiroNome = $ac ? (preg_split('/\s+/', trim($ac))[0] ?? '') : '';
    $n = (int) $s['participantes'];
    $pessoas = $n === 1 ? '1 pessoa' : $n.' pessoas';
    $partic = $n === 1 ? '1 participante' : $n.' participantes';
    $num = $s['numero'];
    $pix = $v['pix_aplicavel'];
    $especialistas = [];
    foreach ($im['professores'] as $p) { $especialistas[] = ['foto' => $p['foto'], 'rotulo' => $p['rotulo'], 'nome' => $p['nome'], 'texto' => $p['resumo']]; }
    foreach ($im['mentores'] as $m) { if (! empty($m['proposta'])) { $especialistas[] = ['foto' => $m['foto'], 'rotulo' => $m['area'], 'nome' => $m['nome'], 'texto' => $m['resumo']]; } }
    $css = str_replace('__F__', $modo === 'pdf' ? '' : asset('fornecedores/proposta/fonts').'/', file_get_contents(public_path('fornecedores/proposta/proposta.css')));
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Proposta {{ $num }} · {{ $l['nome'] }} · {{ $im['nome'] }}</title>
<style>{!! $css !!}</style>
</head>
<body class="modo-{{ $modo }}">

@if ($modo === 'web')
<div class="web-bar"><b>UNYFLEX</b><span class="num">Proposta {{ $num }}</span><span class="sp"></span>@if (! empty($pagarUrl))<a href="{{ $pagarUrl }}" class="pagar">Pagar agora</a>@endif<a href="{{ $baixarUrl }}" @if (! empty($pagarUrl)) class="alt" @endif @if (! empty($baixarImprimir)) target="_blank" rel="noopener" @endif>Baixar PDF</a></div>
@endif

<!-- 1 · CAPA -->
<section class="page cover">
  <div class="bg" style="background-image:url('{{ $img('capa.jpg') }}')"></div>
  <div class="in">
    <div style="display:flex;align-items:flex-start">
      <div class="brand"><span class="mark">U</span><span><b>Unyflex</b><small>Faculdade Unypública</small></span></div>
      <div class="num">Proposta comercial<b>{{ $num }}</b>Emitida em {{ $dt($s['emitida_em']) }}</div>
    </div>
    <div class="title">
      <span class="chip">Imersão presencial · {{ $ev['datas_curtas'] }} · {{ $ev['cidade'] }}</span>
      <h1>Seja Fornecedor para o <em>Poder Público</em></h1>
      <p class="sub">Dois dias de imersão prática para transformar prefeituras, câmaras e órgãos públicos em clientes, com quem ensina os municípios a montar a licitação.</p>
      <div class="for">
        <div><small>Preparada para</small><b>{{ $l['nome'] }}</b><span>{{ implode(' · ', array_filter([$ac ? 'A/C '.$ac : null, $l['cidade'] ?? null])) }}</span></div>
        <div><small>Participantes</small><b>{{ $pessoas }}</b><span>Consultoria de 1h para a empresa</span></div>
        <div><small>Válida até</small><b>{{ $dt($s['validade']) }}</b><span>Consultor: {{ $c['nome_curto'] }}</span></div>
      </div>
    </div>
  </div>
</section>

<!-- 2 · CARTA -->
<section class="page">
  <div class="pad">
    <span class="eyebrow">Uma proposta para a {{ $empresaCurta }}</span>
    <h2 style="margin-top:3mm">Quem ensina o Governo a comprar <em>agora ensina sua empresa a vender.</em></h2>
    <div class="letter">
      <div>
        <p>Olá{{ $primeiroNome ? ', '.$primeiroNome : '' }}.</p>
        <p>Toda prefeitura, câmara e órgão público do país compra o ano inteiro, por obrigação legal, com contrato assinado e pagamento previsto em orçamento. E compra de quem sabe participar.</p>
        <p>A Unyflex e a Faculdade Unypública são referência em capacitar municípios a fazer suas licitações: agentes de contratação, pregoeiros, fiscais e procuradores passaram pelas nossas salas para aprender a comprar dentro da lei. Na Imersão Seja Fornecedor, esse conhecimento vira do avesso e é entregue à sua empresa.</p>
        <p>Em dois dias, sua equipe vai entender como a necessidade nasce dentro do órgão, como o edital é montado, o que elimina um fornecedor antes da disputa e como participar de um pregão eletrônico. Depois, uma hora de consultoria individual olha para a sua empresa: o que vocês vendem, quem compra, o que falta na documentação e por onde começar.</p>
        <p class="sig">{{ $c['nome_curto'] }}<span>Consultor comercial · Unyflex</span></p>
      </div>
      <div class="ph" style="height:96mm"><img src="{{ $img('evento-aula.jpg') }}" alt=""></div>
    </div>
    <div class="stats">
      <div class="stat"><b>{{ $im['prova']['servidores'] }}</b><span>{{ $im['prova']['servidores_texto'] }}</span></div>
      <div class="stat"><b>{{ $im['prova']['municipios'] }}</b><span>{{ $im['prova']['municipios_texto'] }}</span></div>
      <div class="stat"><b>MEC</b><span>{{ $im['prova']['mec'] }}</span></div>
      <div class="stat"><b>{{ $ev['carga_horaria'] }}h</b><span>de extensão universitária certificada</span></div>
    </div>
    <p class="quote">"Quem conhece o processo por dentro participa em vantagem."</p>
  </div>
  <div class="foot"><span><b>UNYFLEX</b> · Proposta {{ $num }}</span><span>2</span></div>
</section>

<!-- 3 · A IMERSÃO -->
<section class="page">
  <div class="pad">
    <span class="eyebrow">A imersão</span>
    <h2 style="margin-top:3mm">Dois dias, presencial, <em>com quem decide do outro lado.</em></h2>
    <div class="facts">
      <div class="fact"><small>Datas</small><b>{{ $ev['datas_extenso'] }}</b><span>{{ $ev['dias_semana'] }}</span></div>
      <div class="fact"><small>Horário</small><b>{{ $ev['horario'] }}</b><span>{{ $ev['almoco_intervalo'] }}</span></div>
      <div class="fact"><small>Local</small><b>{{ $ev['local_nome'] }}</b><span>{{ $ev['endereco'] }}</span></div>
    </div>
    <h3 style="margin-top:9mm;font-size:13pt">O que está incluso</h3>
    <ul class="incl">
      @foreach ($im['incluso'] as $i)
      <li><span class="chk">✓</span><span><strong>{{ $i['titulo'] }}</strong> {{ $i['texto'] }}</span></li>
      @endforeach
    </ul>
    <div class="gallery">
      <div class="ph"><img src="{{ $img('evento-cheio.jpg') }}" alt=""></div>
      <div class="ph"><img src="{{ $img('evento-coffee.jpg') }}" alt=""></div>
      <div class="ph"><img src="{{ $img('evento-networking.jpg') }}" alt=""></div>
      <div class="ph"><img src="{{ $img('evento-professor.jpg') }}" alt=""></div>
      <div class="ph"><img src="{{ $img('evento-alunos.jpg') }}" alt=""></div>
    </div>
  </div>
  <div class="foot"><span><b>UNYFLEX</b> · Proposta {{ $num }}</span><span>3</span></div>
</section>

<!-- 4 · PROGRAMAÇÃO -->
<section class="page">
  <div class="pad">
    <span class="eyebrow">Programação · 6 módulos</span>
    <h2 style="margin-top:3mm">Do zero <em>ao primeiro pregão.</em></h2>
    <div class="days">
      @foreach (['dia1', 'dia2'] as $d)
      <div class="day">
        <div class="dh"><small>{{ $ev[$d]['curto'] }}</small><b>{{ $ev[$d]['data'] }}</b><em>{{ $ev[$d]['tema'] }}</em></div>
        <div class="db">
          @foreach ($im['programacao'][$d] as $slot)
          <div class="slot{{ $slot['tipo'] === 'intervalo' ? ' brk' : ($slot['tipo'] === 'coquetel' ? ' cq' : '') }}"><span class="t">{{ $slot['hora'] }}</span><div><h4>{{ $slot['titulo'] }}</h4>@if (! empty($slot['texto']))<p>{{ $slot['texto'] }}</p>@endif</div></div>
          @endforeach
        </div>
      </div>
      @endforeach
    </div>
    <p class="note">{{ $im['programacao']['nota'] }}</p>
  </div>
  <div class="foot"><span><b>UNYFLEX</b> · Proposta {{ $num }}</span><span>4</span></div>
</section>

<!-- 5 · CONSULTORIA -->
<section class="page dark">
  <div class="pad">
    <div class="consult-top">
      <div>
        <span class="badge">★ O diferencial</span>
        <h2>1 hora de consultoria com <em>quem ensina os municípios a montar a licitação.</em></h2>
        <p style="margin-top:4mm;font-size:10.5pt;color:#C8C0B0">Quem ensina a montar o edital sabe exatamente o que ele vai cobrar de quem quer vender. Nessa hora o assunto não é a lei. É a sua empresa.</p>
      </div>
      <div class="cbox">
        <h4>O que vocês analisam juntos</h4>
        <ul>
          @foreach ($im['consultoria']['analise'] as $a)
          <li><span class="chk">✓</span>{{ $a }}</li>
          @endforeach
        </ul>
      </div>
    </div>
    <div class="howto">
      @foreach ($im['consultoria']['como'] as $h)
      <div><b>{{ $h['titulo'] }}</b><span>{{ $h['texto'] }}</span></div>
      @endforeach
    </div>
    <h3 style="margin-top:8mm;font-size:12pt">Especialistas disponíveis</h3>
    <div class="mentors">
      @foreach ($especialistas as $e)
      <div class="mentor"><img src="{{ $img('pessoa-'.$e['foto'].'.jpg') }}" alt=""><div><small>{{ $e['rotulo'] }}</small><b>{{ $e['nome'] }}</b><span>{{ $e['texto'] }}</span></div></div>
      @endforeach
    </div>
    <p class="quote" style="color:#fff;border-color:var(--gold2);margin-top:9mm">Sua empresa não sai com uma apostila. <span style="color:var(--gold2)">Sai com um plano.</span></p>
  </div>
  <div class="foot"><span><b>UNYFLEX</b> · Proposta {{ $num }}</span><span>5</span></div>
</section>

<!-- 6 · PROFESSORES -->
<section class="page">
  <div class="pad">
    <span class="eyebrow">Corpo docente</span>
    <h2 style="margin-top:3mm">Professores que escrevem as regras <em>do outro lado da mesa.</em></h2>
    <div class="profs">
      @foreach ($im['professores'] as $p)
      <div class="prof"><img src="{{ $img('pessoa-'.$p['foto'].'.jpg') }}" alt=""><div class="b">
        <h3>{{ $p['nome'] }}</h3>
        <div class="role">{{ $p['cargo'] }}</div>
        <p>{{ $p['cv'] }}</p>
        <div class="tags">@foreach ($p['tags'] as $t)<span>{{ $t }}</span>@endforeach</div>
      </div></div>
      @endforeach
    </div>
  </div>
  <div class="foot"><span><b>UNYFLEX</b> · Proposta {{ $num }}</span><span>6</span></div>
</section>

<!-- 7 · INVESTIMENTO -->
<section class="page">
  <div class="pad">
    <span class="eyebrow">Investimento</span>
    <h2 style="margin-top:3mm">A proposta da <em>{{ $empresaCurta }}.</em></h2>
    <div class="inv">
      <div class="table">
        <div class="hd"><b>{{ $im['nome'] }}</b><span>{{ $partic }}</span></div>
        <div class="row"><span class="l">Valor de tabela para {{ $partic }}</span><span class="v">{{ $brl($v['tabela']) }}</span></div>
        @if ($v['desconto'] > 0)
        <div class="row disc"><span class="l">Condição especial ({{ PS::pct($v['desconto_percentual']) }})</span><span class="v">− {{ $brl($v['desconto']) }}</span></div>
        @endif
        <div class="row"><span class="l">Valor por participante</span><span class="v">{{ $brl($v['por_pessoa']) }}</span></div>
        <div class="row"><span class="l">Consultoria individual de 1 hora</span><span class="v">inclusa</span></div>
        <div class="total"><div><small>Investimento total</small><b>{{ $brl($v['final']) }}</b></div><span>em até {{ $v['parcelas'] }}x<br>de {{ $brl($v['parcela']) }}</span></div>
      </div>
      <div class="pay">
        @if ($pix)
        <div class="payc hl"><small>Pix · {{ PS::pct($v['pix_percentual']) }} de desconto</small><b>{{ $brl($v['pix']) }}</b><span>à vista, com a vaga garantida na hora</span></div>
        @else
        <div class="payc hl"><small>Pix</small><b>{{ $brl($v['final']) }}</b><span>à vista, com a vaga garantida na hora</span></div>
        @endif
        <div class="payc"><small>Cartão de crédito</small><b>{{ $v['parcelas'] }}x de {{ $brl($v['parcela']) }}</b><span>por link de pagamento</span></div>
        <div class="payc"><small>Boleto ou depósito</small><b>{{ $brl($v['final']) }}</b><span>nota fiscal emitida no CNPJ da empresa</span></div>
      </div>
    </div>
    @if ($modo === 'web' && ! empty($pagarUrl))
    <a class="pagar-cta" href="{{ $pagarUrl }}"><span><b>Pagar agora</b>Pix com {{ $pix ? PS::pct($v['pix_percentual']).' de desconto' : 'à vista' }}, cartão em até {{ $v['parcelas'] }}x sem juros ou boleto</span><i>›</i></a>
    @endif
    @if ($s['observacao'] || ! empty($s['participantes_nomes']))
    <div class="obs">
      @if ($s['observacao'])<b>Condição especial</b>{{ $s['observacao'] }}@endif
      @if (! empty($s['participantes_nomes']))<b @if ($s['observacao']) style="margin-top:2mm" @endif>Participantes</b>{{ implode(' · ', array_slice($s['participantes_nomes'], 0, 12)) }}{{ count($s['participantes_nomes']) > 12 ? ' e mais '.(count($s['participantes_nomes']) - 12) : '' }} @endif
    </div>
    @endif
    <h3 style="margin-top:{{ ($s['observacao'] || ! empty($s['participantes_nomes'])) ? '5mm' : '8mm' }};font-size:12pt">Próximos passos</h3>
    <div class="steps">
      <div class="step"><span class="n">1</span><b>Aceite da proposta</b><span>Responda ao seu consultor confirmando os participantes.</span></div>
      <div class="step"><span class="n">2</span><b>Contrato e pagamento</b><span>Enviamos o contrato e o link de pagamento na forma escolhida.</span></div>
      <div class="step"><span class="n">3</span><b>Vaga garantida</b><span>A secretaria envia confirmação, lembretes e a localização.</span></div>
    </div>
    <div class="rules">
      <div><b>Cancelamento</b>{{ $im['regras']['cancelamento'] }}</div>
      <div><b>Transferência</b>{{ $im['regras']['transferencia'] }}</div>
      <div><b>Ausência</b>{{ $im['regras']['ausencia'] }}</div>
    </div>
    <div class="seller">
      <span class="av">{{ $c['iniciais'] }}</span>
      <div><b>{{ $c['nome_curto'] }}</b><span>Consultor comercial · Unyflex</span></div>
      <div class="cta">@if ($c['telefone'])<b>{{ $c['telefone'] }}</b>@endif<span>{{ $c['email'] }}</span></div>
    </div>
    <p class="valid">Proposta válida até {{ $dt($s['validade']) }}. {{ $im['regras']['vaga_garantida'] }}</p>
  </div>
  <div class="foot"><span><b>UNYFLEX</b> · Proposta {{ $num }}</span><span>7</span></div>
</section>

@if ($modo === 'impressao' && ($autoImprimir ?? true))
<script>(document.fonts ? document.fonts.ready : Promise.resolve()).then(function(){ setTimeout(function(){ window.print(); }, 300); });</script>
@endif
</body>
</html>
