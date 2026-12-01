(function(){
  // Nav sólida ao rolar + CTA fixo no celular
  var nav=document.getElementById('nav'), sticky=document.getElementById('sticky'), form=document.getElementById('inscricao');
  function onScroll(){
    nav.classList.toggle('solid', window.scrollY>40);
    var r=form.getBoundingClientRect();
    sticky.classList.toggle('show', window.scrollY>500 && (r.bottom<0 || r.top>window.innerHeight));
  }
  window.addEventListener('scroll',onScroll,{passive:true}); onScroll();

  // Revelar ao entrar na tela
  if('IntersectionObserver' in window){
    var io=new IntersectionObserver(function(es){es.forEach(function(e){if(e.isIntersecting){e.target.classList.add('in');io.unobserve(e.target);}})},{threshold:.12});
    document.querySelectorAll('.rv').forEach(function(el){io.observe(el)});
  } else { document.querySelectorAll('.rv').forEach(function(el){el.classList.add('in')}); }

  // Contagem regressiva até o início da imersão (data-alvo vem de config/lp_sejafornecedor.php)
  var cd=document.querySelector('.countdown');
  var alvo=new Date((cd&&cd.getAttribute('data-alvo'))||'2027-01-20T08:00:00-03:00').getTime();
  function pad(n){return n<10?'0'+n:n}
  function tick(){
    var d=Math.max(0,alvo-Date.now());
    document.getElementById('cd-d').textContent=Math.floor(d/864e5);
    document.getElementById('cd-h').textContent=pad(Math.floor(d%864e5/36e5));
    document.getElementById('cd-m').textContent=pad(Math.floor(d%36e5/6e4));
  }
  tick(); setInterval(tick,30000);

  // Botões de plano já selecionam a opção no formulário
  document.querySelectorAll('[data-plano]').forEach(function(a){
    a.addEventListener('click',function(){document.getElementById('f-plano').value=a.getAttribute('data-plano');});
  });

  // UTMs e fbclid lidos da URL no momento do envio
  var f=document.getElementById('leadForm');
  function fillTracking(){
    var q=new URLSearchParams(window.location.search);
    ['utm_source','utm_medium','utm_campaign','utm_id','utm_term','utm_content','fbclid'].forEach(function(k){
      if(f.elements[k]) f.elements[k].value=q.get(k)||f.elements[k].value||'';
    });
  }

  // Máscaras simples
  var w=document.getElementById('f-whats');
  w.addEventListener('input',function(){
    var v=w.value.replace(/\D/g,'').slice(0,11);
    w.value=v.length>10?v.replace(/(\d{2})(\d{5})(\d{0,4})/,'($1) $2-$3'):v.replace(/(\d{0,2})(\d{0,4})(\d{0,4})/,function(m,a,b,c){return (a?'('+a:'')+(a.length==2?') ':'')+b+(c?'-'+c:'')});
  });
  var c=document.getElementById('f-cnpj');
  c.addEventListener('input',function(){
    var v=c.value.replace(/\D/g,'').slice(0,14);
    c.value=v.replace(/^(\d{2})(\d)/,'$1.$2').replace(/^(\d{2})\.(\d{3})(\d)/,'$1.$2.$3').replace(/\.(\d{3})(\d)/,'.$1/$2').replace(/(\d{4})(\d)/,'$1-$2');
  });

  function cnpjValido(v){
    v=v.replace(/\D/g,''); if(v.length!==14||/^(\d)\1+$/.test(v)) return false;
    function dv(b){var s=0,p=b.length-7;for(var i=0;i<b.length;i++){s+=b[i]*p--;if(p<2)p=9;}var r=s%11;return r<2?0:11-r;}
    var b=v.slice(0,12).split('').map(Number), d1=dv(b); b.push(d1); var d2=dv(b);
    return d1==v[12] && d2==v[13];
  }
  function setErr(id,bad){document.getElementById(id).closest('.field').classList.toggle('err',bad);return bad;}

  f.addEventListener('input',function(e){var fl=e.target.closest('.field'); if(fl) fl.classList.remove('err');});
  f.addEventListener('submit',function(e){
    var erros=0;
    erros+=setErr('f-nome', f.nome.value.trim().length<3);
    erros+=setErr('f-whats', f.whatsapp.value.replace(/\D/g,'').length<10);
    erros+=setErr('f-email', !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(f.email.value.trim()));
    erros+=setErr('f-empresa', f.empresa.value.trim().length<2);
    erros+=setErr('f-cidade', f.cidade.value.trim().length<2);
    erros+=setErr('f-cnpj', f.cnpj.value.trim()!=='' && !cnpjValido(f.cnpj.value));
    if(erros){ e.preventDefault(); var p=f.querySelector('.field.err input, .field.err select'); if(p) p.focus(); return; }
    fillTracking();
    // POST normal: o servidor valida de novo e redireciona para a página de obrigado,
    // a única que dispara o evento de conversão do Pixel.
  });

  // Voltou do servidor com erro: foca o primeiro campo marcado (a âncora #inscricao já rolou a página).
  var errSrv=f.querySelector('.field.err input, .field.err select');
  if(errSrv){ try{ errSrv.focus({preventScroll:true}); }catch(x){ errSrv.focus(); } }
})();
