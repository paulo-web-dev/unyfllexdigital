{{-- LP "Seja Fornecedor para o Poder Público". Textos/visual = docs/fornecedores/lp-sejafornecedor/index.html;
     preços, datas e pagamento = config/lp_sejafornecedor.php. --}}
@extends('lp.sejafornecedor.layout')
@php($c = config('lp_sejafornecedor'))

@section('title', 'Seja Fornecedor para o Poder Público · Imersão '.$c['evento']['datas'].' · Unyflex')

@section('meta')
<meta name="description" content="Imersão presencial de dois dias em {{ $c['evento']['cidade'] }} para ensinar sua empresa a vender para prefeituras, câmaras e órgãos públicos. Com consultoria individual de 1 hora com quem ensina os municípios a montar a licitação.">
<meta property="og:title" content="Seja Fornecedor para o Poder Público · Imersão Unyflex">
<meta property="og:description" content="Dois dias de imersão em {{ $c['evento']['cidade'] }}, {{ $c['evento']['datas'] }}. Consultoria individual de 1 hora inclusa.">
<meta property="og:image" content="{{ asset('lp/sejafornecedor/img/hero-1920.jpg') }}">
<link rel="canonical" href="{{ route('lp.sejafornecedor.index') }}">
@endsection

@section('conteudo')
<!-- NAV -->
<header class="nav" id="nav">
  <div class="wrap">
    <a class="brand" href="#topo" aria-label="Unyflex · Seja Fornecedor">
      <span class="brand-mark">U</span>
      <span><b>Unyflex</b><small>Seja Fornecedor</small></span>
    </a>
    <nav class="nav-links" aria-label="Seções">
      <a href="#consultoria">Consultoria 1h</a>
      <a href="#programacao">Programação</a>
      <a href="#professores">Professores</a>
      <a href="#investimento">Investimento</a>
      <a class="btn btn-gold" href="#inscricao">Pré-inscrição</a>
    </nav>
  </div>
</header>

<main id="topo">

<!-- HERO -->
<section class="hero" aria-labelledby="h1">
  <div class="hero-bg" aria-hidden="true"></div>
  <div class="wrap">
    <div>
      <span class="date-chip"><span class="dot"></span>Imersão presencial · {{ $c['evento']['datas'] }} · {{ $c['evento']['cidade'] }}</span>
      <h1 id="h1">Já ensinamos mais de 40 mil servidores a comprar. <span class="serif">Agora vamos ensinar sua empresa a vender.</span></h1>
      <p class="sub">Dois dias completos de imersão prática para transformar prefeituras, câmaras e órgãos públicos em clientes do seu negócio, com quem ensina os municípios a montar a licitação.</p>
      <ul class="hero-points">
        <li><span class="chk">✓</span><span><strong>Consultoria individual de 1 hora</strong> com o especialista que você escolher</span></li>
        <li><span class="chk">✓</span><span>16 horas presenciais, {{ $c['evento']['dias_semana'] }}</span></li>
        <li><span class="chk">✓</span><span>Coffee breaks e coquetel de networking no encerramento</span></li>
        <li><span class="chk">✓</span><span>Certificado de extensão pela Faculdade Unypública (MEC)</span></li>
      </ul>
    </div>

    <!-- FORM -->
    <div class="form-card" id="inscricao">
      <div id="formArea">
        <span class="eyebrow">Pré-inscrição · vagas limitadas</span>
        <h3 style="margin-top:8px">Garanta seu lugar na {{ $c['evento']['turma'] }}</h3>
        <div class="price-line"><strong>{{ $c['pagamento']['parcelado'] }}</strong><span>ou {{ $c['pagamento']['pix'] }} no Pix</span></div>
        <div class="countdown" aria-label="Contagem regressiva para a imersão" data-alvo="{{ $c['evento']['inicio'] }}">
          <div><b id="cd-d">--</b><small>dias</small></div>
          <div><b id="cd-h">--</b><small>horas</small></div>
          <div><b id="cd-m">--</b><small>min</small></div>
        </div>
        <form id="leadForm" method="POST" action="{{ route('lp.sejafornecedor.enviar') }}" novalidate data-form-id="{{ $c['form_id'] }}">
          @csrf
          <input type="hidden" name="form_id" value="{{ $c['form_id'] }}">
          <input type="hidden" name="utm_source" value="{{ old('utm_source') }}"><input type="hidden" name="utm_medium" value="{{ old('utm_medium') }}"><input type="hidden" name="utm_campaign" value="{{ old('utm_campaign') }}">
          <input type="hidden" name="utm_id" value="{{ old('utm_id') }}"><input type="hidden" name="utm_term" value="{{ old('utm_term') }}"><input type="hidden" name="utm_content" value="{{ old('utm_content') }}">
          <input type="hidden" name="fbclid" value="{{ old('fbclid') }}">
          <div class="hp" aria-hidden="true"><label>Não preencha<input type="text" name="site" tabindex="-1" autocomplete="off"></label></div>

          <div class="field{{ $errors->has('nome') ? ' err' : '' }}"><label for="f-nome">Nome completo</label><input id="f-nome" name="nome" autocomplete="name" required value="{{ old('nome') }}"><div class="msg">Informe seu nome.</div></div>
          <div class="grid2">
            <div class="field{{ $errors->has('whatsapp') ? ' err' : '' }}"><label for="f-whats">WhatsApp</label><input id="f-whats" name="whatsapp" inputmode="tel" autocomplete="tel" placeholder="(41) 99999-9999" required value="{{ old('whatsapp') }}"><div class="msg">Informe um WhatsApp com DDD.</div></div>
            <div class="field{{ $errors->has('email') ? ' err' : '' }}"><label for="f-email">E-mail</label><input id="f-email" name="email" type="email" autocomplete="email" required value="{{ old('email') }}"><div class="msg">Informe um e-mail válido.</div></div>
          </div>
          <div class="grid2">
            <div class="field{{ $errors->has('empresa') ? ' err' : '' }}"><label for="f-empresa">Empresa</label><input id="f-empresa" name="empresa" autocomplete="organization" required value="{{ old('empresa') }}"><div class="msg">Informe a empresa.</div></div>
            <div class="field{{ $errors->has('cidade') ? ' err' : '' }}"><label for="f-cidade">Cidade</label><input id="f-cidade" name="cidade" autocomplete="address-level2" required value="{{ old('cidade') }}"><div class="msg">Informe a cidade.</div></div>
          </div>
          <div class="grid2">
            <div class="field{{ $errors->has('cnpj') ? ' err' : '' }}"><label for="f-cnpj">CNPJ <em>(opcional)</em></label><input id="f-cnpj" name="cnpj" inputmode="numeric" placeholder="00.000.000/0000-00" value="{{ old('cnpj') }}"><div class="msg">CNPJ inválido.</div></div>
            <div class="field{{ $errors->has('plano') ? ' err' : '' }}"><label for="f-plano">Participação</label>
              <select id="f-plano" name="plano" required>
                @foreach ($c['planos'] as $chave => $plano)
                <option value="{{ $chave }}" @selected(old('plano') === $chave)>{{ $plano['opcao'] }}</option>
                @endforeach
              </select><div class="msg">Escolha uma opção.</div></div>
          </div>
          <div class="field"><label for="f-seg">O que sua empresa vende? <em>(opcional)</em></label><input id="f-seg" name="segmento" placeholder="Ex.: uniformes, manutenção predial, software" value="{{ old('segmento') }}"></div>
          <button class="btn btn-gold" type="submit">Quero minha vaga <span class="arrow">→</span></button>
          <p class="legal">{{ $c['consentimento'] }}</p>
        </form>
      </div>
      <div class="form-ok" id="formOk" role="status" aria-live="polite">
        <div class="big">✓</div>
        <h3>Pré-inscrição recebida!</h3>
        <p style="color:var(--muted);margin-top:8px">Em breve um consultor da Unyflex chama você no WhatsApp para concluir a inscrição.</p>
      </div>
    </div>
  </div>
</section>

<!-- PROOF -->
<div class="proof">
  <div class="wrap">
    <div><b><span>+</span>40 mil</b>servidores públicos capacitados pela Unyflex</div>
    <div><b>Referência</b>em capacitar municípios a fazer suas licitações</div>
    <div><b>MEC</b>Faculdade Unypública, instituição credenciada</div>
    <div><b>Procuradores</b>que atuam em licitações e contratos no dia a dia</div>
  </div>
</div>

<!-- PROBLEMA -->
<section class="problem">
  <div class="wrap">
    <div class="split">
      <div class="rv">
        <span class="eyebrow">O cliente que você ainda não atende</span>
        <h2 style="margin-top:14px">Toda prefeitura do país compra. <span class="serif">O ano inteiro.</span></h2>
        <p class="lead">Material de escritório, uniforme, alimentação, manutenção, software, obra, limpeza, consultoria, equipamento, gráfica, transporte. Por obrigação legal, com contrato assinado e pagamento previsto em orçamento. E compra de quem sabe participar.</p>
        <p style="margin-top:22px">A maioria dos pequenos empresários nunca vendeu para o Poder Público por um destes motivos:</p>
        <div class="reasons">
          <div class="reason"><span class="n">1</span><span>Acha que licitação é coisa de empresa grande.</span></div>
          <div class="reason"><span class="n">2</span><span>Não sabe onde procurar os editais.</span></div>
          <div class="reason"><span class="n">3</span><span>Tentou uma vez, errou um documento e desistiu.</span></div>
        </div>
        <p class="punch">Nenhum dos três é problema de tamanho de empresa. Todos são problemas de método.</p>
      </div>
      <div class="photo-stack rv" aria-hidden="true">
        <img src="{{ asset('lp/sejafornecedor/img/eventos/IMG_6862-800.webp') }}" alt="" loading="lazy">
        <img src="{{ asset('lp/sejafornecedor/img/eventos/aluno-em-aula-800.webp') }}" alt="" loading="lazy">
      </div>
    </div>

    <div class="myth rv">
      <div>
        <span class="tag">Mito</span>
        <q>Licitação é só para empresa grande.</q>
      </div>
      <div>
        <p><strong>É o contrário.</strong> A legislação criou tratamento diferenciado justamente para micro e pequenas empresas: prioridade em itens de menor valor, prazo estendido para regularizar documentação e preferência em caso de empate. O pequeno tem vantagens que o grande não tem.</p>
        <p>O que falta não é porte. É saber onde procurar, como se cadastrar e como não ser eliminado por detalhe de documentação. <strong>É exatamente isso que você aprende em dois dias.</strong></p>
      </div>
    </div>
  </div>
</section>

<!-- AUTORIDADE -->
<section class="authority dark">
  <div class="glow" aria-hidden="true"></div>
  <div class="wrap split">
    <div class="rv">
      <span class="eyebrow">Do outro lado da mesa</span>
      <h2 style="margin-top:14px">Aprenda a vender para o Governo com <span class="serif">quem ensina o Governo a comprar.</span></h2>
      <p class="lead" style="margin-top:20px">A Unyflex e a Faculdade Unypública são referência em capacitar municípios a fazer suas licitações: agentes de contratação, pregoeiros, fiscais de contrato e procuradores passaram pelas nossas salas para aprender a comprar dentro da lei.</p>
      <div class="inside">
        <p>Agora esse conhecimento vira do avesso e é entregue a você, empresário.</p>
        <p>Você vai entender como a necessidade nasce dentro do órgão, como o edital é montado, quais critérios pesam na decisão e o que faz uma proposta ser desclassificada.</p>
      </div>
      <div class="cta-row"><a class="btn btn-gold" href="#inscricao">Quero minha vaga <span class="arrow">→</span></a><span class="cta-note">Quem conhece o processo por dentro participa em vantagem.</span></div>
    </div>
    <div class="auth-stats rv">
      <div class="stat"><b>+40 mil</b><span>servidores públicos capacitados para comprar</span></div>
      <div class="stat"><b>2 dias</b><span>de imersão completa, 16 horas presenciais</span></div>
      <div class="stat"><b>1 hora</b><span>de consultoria individual sobre a sua empresa</span></div>
      <div class="stat"><b>6</b><span>módulos práticos, com simulação de pregão ao vivo</span></div>
      <img src="{{ asset('lp/sejafornecedor/img/eventos/IMG_6740-800.webp') }}" alt="Professor durante aula da Unyflex" loading="lazy" style="grid-column:span 2;border-radius:18px;aspect-ratio:16/9;object-fit:cover;width:100%">
    </div>
  </div>
</section>

<!-- CONSULTORIA -->
<section class="consult" id="consultoria">
  <div class="wrap">
    <div class="consult-head">
      <div class="rv">
        <span class="badge">★ Incluso na sua inscrição</span>
        <h2>1 hora de consultoria individual com <span class="serif">quem ensina os municípios a montar a licitação.</span></h2>
        <p class="lead" style="margin-top:18px">Quem ensina a montar o edital sabe exatamente o que ele vai cobrar de quem quer vender. Depois da imersão, você escolhe um dos nossos especialistas e marca uma hora só sua. Nessa hora o assunto não é a lei. <strong style="color:var(--ink)">É a sua empresa.</strong></p>
      </div>
      <div class="consult-box rv">
        <h3>O que vocês analisam juntos</h3>
        <ul>
          <li><span class="chk">✓</span>O que sua empresa vende e quais órgãos compram isso</li>
          <li><span class="chk">✓</span>Em quais portais e modalidades procurar primeiro</li>
          <li><span class="chk">✓</span>O que falta na sua documentação para ser habilitado</li>
          <li><span class="chk">✓</span>Por qual oportunidade faz sentido começar</li>
        </ul>
      </div>
    </div>

    <h3 class="rv" style="margin-bottom:18px">Escolha com quem você quer conversar</h3>
    <div class="mentors">
      <article class="mentor rv">
        <img src="{{ asset('lp/sejafornecedor/img/pessoas/mentor-vicente.webp') }}" alt="Vicente Natalino Silva" loading="lazy">
        <div class="body"><span class="area">Licitações e compliance</span><h3>Vicente Natalino Silva</h3><p>Advogado especialista em licitações e contratos administrativos, com mais de 20 anos de experiência em órgãos públicos e empresas privadas. Docente da Unyflex e da pós-graduação da Faculdade Unypública.</p></div>
      </article>
      <article class="mentor rv">
        <img src="{{ asset('lp/sejafornecedor/img/pessoas/mentor-fernanda.webp') }}" alt="Fernanda Sibeli Sotelo Teixeira Cersósimo" loading="lazy">
        <div class="body"><span class="area">Regulamentos e processos</span><h3>Fernanda Cersósimo</h3><p>Advogada, mestranda em Administração Pública pela UFGD e especialista em licitações e contratos. Autora de regulamentos da Nova Lei de Licitações e credenciada no Sebrae/MS para consultoria em compras.</p></div>
      </article>
      <article class="mentor rv">
        <img src="{{ asset('lp/sejafornecedor/img/pessoas/mentor-gabriela.webp') }}" alt="Gabriela Lira" loading="lazy">
        <div class="body"><span class="area">Licitações e contratos</span><h3>Gabriela Lira</h3><p>Consultora jurídica e parecerista. Mestre em Governança e Planejamento Público (UTFPR), com experiência em licitações e contratos e atuação como Procuradora do Estado do Acre.</p></div>
      </article>
      <article class="mentor rv">
        <img src="{{ asset('lp/sejafornecedor/img/pessoas/mentor-giovani.webp') }}" alt="Giovani Piovan" loading="lazy">
        <div class="body"><span class="area">Pregão e Compras.gov.br</span><h3>Giovani Piovan</h3><p>Agente de Contratação e Pregoeiro da Prefeitura de Formosa do Oeste (PR). MBA em Licitações e Contratos (Lei 14.133/2021), com prática diária de pregão eletrônico no Compras.gov.br.</p></div>
      </article>
    </div>

    <div class="consult-foot rv">
      <p>Você não sai com uma apostila. <span class="serif">Sai com um plano para a sua empresa.</span></p>
      <a class="btn btn-gold" href="#inscricao">Garantir minha consultoria <span class="arrow">→</span></a>
    </div>
    <p class="cta-note" style="margin-top:12px;text-align:center">Consultoria individual de 1 hora, agendada por você em até 30 dias depois da imersão.</p>
  </div>
</section>

<!-- PROGRAMAÇÃO -->
<section id="programacao">
  <div class="wrap">
    <div class="rv">
      <span class="eyebrow">Programação completa · 6 módulos</span>
      <h2 style="margin-top:14px">Dois dias para sair do zero <span class="serif">ao primeiro pregão.</span></h2>
      <p class="lead" style="margin-top:16px">Aula prática, demonstração de tela, simulação de pregão eletrônico ao vivo e análise de casos reais, na nossa sede em Curitiba.</p>
    </div>
    <div class="days">
      <article class="day rv">
        <div class="day-head"><div class="when"><small>{{ $c['evento']['dia1']['rotulo'] }}</small><b>{{ $c['evento']['dia1']['data'] }}</b></div><div class="theme">Entrando no mercado governamental</div></div>
        <div class="day-body">
          <div class="mod"><span class="num">01</span><div><h4>Como o Governo compra</h4><p>A lógica da Lei nº 14.133/2021, quem compra dentro dos órgãos, as principais modalidades, as oportunidades reservadas a micro e pequenas empresas e como identificar os mercados compatíveis com a sua atividade.</p></div></div>
          <div class="mod"><span class="num">02</span><div><h4>Encontrando oportunidades</h4><p>Onde procurar editais, como ler e interpretar os requisitos, identificar riscos e avaliar a viabilidade antes de decidir participar.</p></div></div>
          <span class="pill">☕ Coffee break</span>
          <div class="mod"><span class="num">03</span><div><h4>Credenciamento e sistemas oficiais</h4><p>Oficina prática no Compras.gov.br: credenciamento, cadastro da empresa e documentação, passo a passo com demonstração de tela.</p></div></div>
          <span class="pill">☕ Coffee break</span>
        </div>
      </article>
      <article class="day rv">
        <div class="day-head"><div class="when"><small>{{ $c['evento']['dia2']['rotulo'] }}</small><b>{{ $c['evento']['dia2']['data'] }}</b></div><div class="theme">Como participar e vencer</div></div>
        <div class="day-body">
          <div class="mod"><span class="num">04</span><div><h4>Construção da proposta</h4><p>Composição da proposta, documentação exigida, formação de preço, competitividade e os erros que eliminam fornecedores antes mesmo da disputa.</p></div></div>
          <div class="mod"><span class="num">05</span><div><h4>Pregão e dispensa eletrônica</h4><p>Como funciona a disputa, envio de propostas, fase de lances e estratégia no certame, com simulação prática de um pregão eletrônico ao vivo.</p></div></div>
          <span class="pill">☕ Coffee break</span>
          <div class="mod"><span class="num">06</span><div><h4>Habilitação e contrato</h4><p>Certidões, regularidade fiscal, habilitação, assinatura, execução contratual, obrigações do fornecedor e relacionamento com o órgão contratante.</p></div></div>
          <div class="closing"><span class="ic">🥂</span><div><b>Coquetel de encerramento e networking</b><span>Para fechar a imersão, um coquetel com professores, especialistas e empresários da região.</span></div></div>
        </div>
      </article>
    </div>
    <div class="cta-row" style="justify-content:center"><a class="btn btn-gold" href="#inscricao">Quero participar dos dois dias <span class="arrow">→</span></a></div>
  </div>
</section>

<!-- PROFESSORES -->
<section class="dark" id="professores">
  <div class="wrap">
    <div class="rv">
      <span class="eyebrow">Quem vai ensinar</span>
      <h2 style="margin-top:14px">Professores que escrevem as regras <span class="serif">do outro lado da mesa.</span></h2>
    </div>
    <div class="teachers">
      <article class="teacher rv">
        <div class="ph"><img src="{{ asset('lp/sejafornecedor/img/pessoas/prof-rafael.webp') }}" alt="Rafael Costa" loading="lazy"></div>
        <div class="body">
          <h3>Rafael Costa</h3>
          <div class="role">Procurador-Chefe da Procuradoria Consultiva de Obras e Serviços de Engenharia, PGE/PR</div>
          <p>Há mais de oito anos na PGE/PR. Doutorando e Mestre em Direito pela UFPR. Presidiu os grupos que elaboraram o regulamento paranaense da Lei nº 14.133/2021 para obras, serviços de engenharia e convênios, e é membro da comissão de padronização de minutas de editais da PGE/PR. Autor pela Editora Fórum.</p>
        </div>
      </article>
      <article class="teacher rv">
        <div class="ph"><img src="{{ asset('lp/sejafornecedor/img/pessoas/prof-jose-augusto.webp') }}" alt="José Augusto" loading="lazy"></div>
        <div class="body">
          <h3>José Augusto</h3>
          <div class="role">Procurador da Câmara Municipal de Curitiba</div>
          <p>Atua na área de licitações e contratos administrativos. Pós-graduado em Direito Público, Direito do Trabalho e Direito Previdenciário pela Universidade Anhanguera-Uniderp, com graduação em Direito pela Universidade de Cuiabá.</p>
        </div>
      </article>
      <article class="teacher rv">
        <div class="ph"><img src="{{ asset('lp/sejafornecedor/img/pessoas/prof-gabriela.webp') }}" alt="Gabriela Lira" loading="lazy"></div>
        <div class="body">
          <h3>Gabriela Lira</h3>
          <div class="role">Consultora Jurídica e Parecerista</div>
          <p>Mestre em Governança e Planejamento Público (UTFPR), especialista em Direito Constitucional e Tributário, com experiência em licitações, contratos e atuação como Procuradora do Estado do Acre.</p>
        </div>
      </article>
    </div>
  </div>
</section>

<!-- EXPERIÊNCIA -->
<section>
  <div class="wrap">
    <div class="rv">
      <span class="eyebrow">Experiência presencial</span>
      <h2 style="margin-top:14px">Não é aula gravada. <span class="serif">Muita coisa acontece no intervalo do café.</span></h2>
      <p class="lead" style="margin-top:16px">Dois dias na nossa sede, no centro de Curitiba, com sala equipada, material impresso e uma sala cheia de empresários da região no mesmo momento de decisão que o seu.</p>
    </div>
    <div class="exp-grid">
      <figure class="g1 rv"><img src="{{ asset('lp/sejafornecedor/img/eventos/evento-cheio-1600.webp') }}" alt="Plateia em evento da Unyflex em Curitiba" loading="lazy"><figcaption>Eventos Unyflex em Curitiba</figcaption></figure>
      <figure class="g2 rv"><img src="{{ asset('lp/sejafornecedor/img/eventos/networking-800.webp') }}" alt="Participantes conversando no networking" loading="lazy"><figcaption>Networking</figcaption></figure>
      <figure class="rv"><img src="{{ asset('lp/sejafornecedor/img/eventos/coffee-break-800.webp') }}" alt="Mesa de coffee break" loading="lazy"><figcaption>Coffee break</figcaption></figure>
      <figure class="rv"><img src="{{ asset('lp/sejafornecedor/img/eventos/palestrante-no-palco-800.webp') }}" alt="Professora em palco" loading="lazy"></figure>
      <figure class="g5 rv"><img src="{{ asset('lp/sejafornecedor/img/eventos/IMG_5994-800.webp') }}" alt="Professor em sala de aula" loading="lazy"><figcaption>Aula prática</figcaption></figure>
      <figure class="rv"><img src="{{ asset('lp/sejafornecedor/img/eventos/IMG_6804-800.webp') }}" alt="Participantes atentos em aula" loading="lazy"></figure>
      <figure class="rv"><img src="{{ asset('lp/sejafornecedor/img/eventos/alunos-em-aula-800.webp') }}" alt="Alunos em aula" loading="lazy"></figure>
    </div>
    <div class="exp-points">
      <div class="rv"><b>Coffee breaks nos intervalos</b><span>Pausas para recarregar e conversar com quem está na mesma jornada.</span></div>
      <div class="rv"><b>Coquetel de encerramento</b><span>Quinta-feira termina com coquetel e networking com professores e empresários.</span></div>
      <div class="rv"><b>Certificado de extensão</b><span>Emitido pela Faculdade Unypública, instituição credenciada pelo MEC.</span></div>
    </div>
  </div>
</section>

<!-- INVESTIMENTO -->
<section class="pricing dark" id="investimento">
  <div class="wrap">
    <div class="rv" style="text-align:center">
      <span class="eyebrow">Investimento</span>
      <h2 style="margin-top:14px">Um canal de vendas novo <span class="serif">pelo preço de um curso.</span></h2>
    </div>
    <div class="plans">
      <article class="plan rv">
        <h3>Individual</h3><div class="who">Para o empresário ou o responsável comercial</div>
        <div class="price"><small>R$</small><b>{{ $c['planos']['individual']['preco'] }}</b></div>
        <div class="cond">{{ $c['planos']['individual']['cond'] }}</div>
        <div class="per">{{ $c['planos']['individual']['per'] }}</div>
        <ul>
          <li>2 dias de imersão presencial (16h)</li>
          <li>Consultoria individual de 1 hora</li>
          <li>Coffee breaks e coquetel de networking</li>
          <li>Material didático</li>
          <li>Certificado de extensão (MEC)</li>
        </ul>
        <a class="btn btn-ghost" href="#inscricao" data-plano="individual">Quero participar</a>
      </article>
      <article class="plan feat rv">
        <span class="flag">Traga seu sócio</span>
        <h3>2 participantes</h3><div class="who">Você e quem vai cuidar das licitações</div>
        <div class="price"><small>R$</small><b>{{ $c['planos']['dupla']['preco'] }}</b></div>
        <div class="cond">{{ $c['planos']['dupla']['cond'] }}</div>
        <div class="per">{{ $c['planos']['dupla']['per'] }}</div>
        <ul>
          <li>Tudo do plano individual, para 2 pessoas</li>
          <li>Consultoria de 1 hora para a empresa</li>
          <li>Os dois saem com o mesmo plano de ação</li>
        </ul>
        <a class="btn btn-gold" href="#inscricao" data-plano="dupla">Garantir 2 vagas <span class="arrow">→</span></a>
      </article>
      <article class="plan rv">
        <span class="flag">Melhor custo por pessoa</span>
        <h3>Equipe completa</h3><div class="who">5 participantes da mesma empresa</div>
        <div class="price"><small>R$</small><b>{{ $c['planos']['equipe5']['preco'] }}</b></div>
        <div class="cond">{{ $c['planos']['equipe5']['cond'] }}</div>
        <div class="per">{{ $c['planos']['equipe5']['per'] }}</div>
        <ul>
          <li>Tudo do plano individual, para 5 pessoas</li>
          <li>Comercial, financeiro e jurídico alinhados</li>
          <li>Ideal para estruturar a área de licitações</li>
        </ul>
        <a class="btn btn-ghost" href="#inscricao" data-plano="equipe5">Inscrever minha equipe</a>
      </article>
    </div>
    <p class="pay-note">{{ $c['pagamento']['nota'] }}</p>
  </div>
</section>

<!-- PARA QUEM -->
<section>
  <div class="wrap">
    <div class="rv" style="text-align:center">
      <span class="eyebrow">Para quem é</span>
      <h2 style="margin-top:14px">Esta imersão é para você se…</h2>
    </div>
    <div class="fit">
      <div class="yes rv"><h3>É para você</h3><ul>
        <li>sua empresa já vende produto ou serviço e está formalizada;</li>
        <li>você nunca vendeu para órgão público, ou tentou e travou no caminho;</li>
        <li>você quer reduzir a dependência do mercado privado;</li>
        <li>você quer abrir uma carteira nova de clientes sem contratar vendedor.</li>
      </ul></div>
      <div class="no rv"><h3>Não é para você</h3><ul>
        <li>se procura um curso jurídico teórico sobre a Lei de Licitações;</li>
        <li>se a sua empresa ainda não está formalizada.</li>
      </ul></div>
    </div>
  </div>
</section>

<!-- FAQ -->
<section style="padding-top:0">
  <div class="wrap">
    <div class="rv" style="text-align:center"><span class="eyebrow">Perguntas frequentes</span><h2 style="margin-top:14px">Ainda com dúvida?</h2></div>
    <div class="faq">
      <details><summary>Preciso ter experiência com licitação?</summary><p>Não. A imersão foi construída justamente para quem nunca participou.</p></details>
      <details><summary>Minha empresa é muito pequena. Vale a pena?</summary><p>Micro e pequenas empresas têm tratamento diferenciado nas contratações públicas. É o perfil principal da imersão.</p></details>
      <details><summary>O Governo compra o que eu vendo?</summary><p>Provavelmente sim: a Administração compra praticamente tudo. Na consultoria individual você analisa exatamente isso com um especialista, olhando o seu produto e o seu mercado.</p></details>
      <details><summary>Como funciona a consultoria de 1 hora?</summary><p>Depois da imersão, você escolhe um dos especialistas e agenda uma hora individual em até 30 dias. O foco é a sua empresa: o que você vende, quem compra, o que falta na documentação e por onde começar.</p></details>
      <details><summary>Quais são os dias da imersão?</summary><p>{{ $c['evento']['faq_dias'] }}, dois dias completos na sede da Unyflex, no centro de Curitiba. A quinta termina com coquetel e networking.</p></details>
      <details><summary>O certificado é reconhecido?</summary><p>Sim. Certificado de extensão universitária emitido pela Faculdade Unypública, instituição credenciada pelo MEC.</p></details>
      <details><summary>Posso pagar pelo CNPJ da empresa?</summary><p>Sim, com nota fiscal emitida para a empresa.</p></details>
    </div>
  </div>
</section>

<!-- FINAL -->
<section class="final dark">
  <div class="final-bg" aria-hidden="true"></div>
  <div class="wrap rv">
    <span class="eyebrow">{{ $c['evento']['datas'] }} · {{ $c['evento']['cidade'] }} · vagas limitadas</span>
    <h2 style="margin-top:16px">Dois dias agora podem abrir um canal de vendas que a sua empresa vai usar <span class="serif">pelos próximos dez anos.</span></h2>
    <p class="lead">Imersão completa, consultoria individual de 1 hora e um coquetel para fechar com quem decide.</p>
    <div class="cta-row"><a class="btn btn-gold" href="#inscricao">Fazer minha pré-inscrição <span class="arrow">→</span></a><span class="cta-note">{{ $c['pagamento']['parcelado'] }} ou {{ $c['pagamento']['pix'] }} no Pix</span></div>
  </div>
</section>

</main>

<footer>
  <div class="wrap">
    <span>© Unyflex · Faculdade Unypública. Imersão Seja Fornecedor para o Poder Público.</span>
    <span>Curitiba, PR</span>
  </div>
</footer>

<!-- STICKY MOBILE -->
<div class="sticky" id="sticky">
  <div><b>{{ $c['evento']['datas'] }}</b>{{ $c['pagamento']['parcelado'] }} · vagas limitadas</div>
  <a class="btn btn-gold" href="#inscricao">Quero minha vaga</a>
</div>
@endsection

@push('scripts')
<script src="{{ asset('lp/sejafornecedor/js/lp.js') }}?v={{ @filemtime(public_path('lp/sejafornecedor/js/lp.js')) }}"></script>
@endpush
