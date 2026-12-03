/* Propostas (Fornecedores): resumo ao vivo do formulário, busca de lead e "Copiar link".
   O cálculo espelha PropostaPrecoService (centavos inteiros); o servidor recalcula tudo ao salvar. */
(function () {
  'use strict';

  var brl = function (c) {
    return 'R$ ' + (c / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  };
  var pct = function (v) {
    return (Math.round(v * 100) / 100).toLocaleString('pt-BR', { maximumFractionDigits: 2 }) + '%';
  };
  /* "1.234,56" | "1234.56" → 1234.56 (mesma regra de PropostaPrecoService::numero) */
  var numero = function (v) {
    var s = String(v || '').replace(/[^\d,.\-]/g, '');
    if (s.indexOf(',') >= 0) { s = s.replace(/\./g, '').replace(',', '.'); }
    var n = parseFloat(s);
    return isNaN(n) ? 0 : n;
  };

  // ------------------------------------------------------------------ resumo ao vivo
  var form = document.getElementById('form-proposta');
  if (form) {
    var cfg = JSON.parse(form.getAttribute('data-calc'));
    var $ = function (id) { return document.getElementById(id); };
    var tabela = function (n) {
      var max = 0;
      for (var k in cfg.tabela) { if (+k > max) { max = +k; } }
      if (cfg.tabela[n] !== undefined) { return cfg.tabela[n]; }
      return cfg.tabela[max] + cfg.extra * (n - max);
    };
    var atualizar = function () {
      var n = parseInt($('participantes').value, 10);
      var erro = '';
      $('r-alerta').hidden = true;
      if (!n || n < 1) {
        ['r-tabela', 'r-desconto', 'r-final', 'r-pessoa', 'r-pix', 'r-parcela'].forEach(function (id) { $(id).textContent = '—'; });
        $('r-part').textContent = '';
        $('r-erro').hidden = true;
        return;
      }
      var t = tabela(n);
      var tipo = form.querySelector('input[name=desconto_tipo]:checked').value;
      var inf = numero($('desconto').value);
      var desc, descPct;
      if (tipo === 'valor') {
        desc = Math.round(inf * 100);
        descPct = t > 0 ? Math.round(desc / t * 10000) / 100 : 0;
      } else {
        descPct = Math.round(inf * 100) / 100;
        desc = Math.round(t * descPct / 100);
        if (inf >= 100) { erro = 'O desconto precisa ser menor que 100%.'; }
      }
      if (inf < 0) { erro = 'O desconto não pode ser negativo.'; }
      if (!erro && desc >= t) { erro = 'O desconto não pode ser igual ou maior que o valor de tabela.'; }
      var final = t - desc;
      var pixOk = cfg.pixPct > 0 && (cfg.pixAcumula || desc === 0);
      var pix = pixOk ? final - Math.round(final * cfg.pixPct / 100) : final;
      var parcela = Math.round(final / cfg.parcelas);

      $('r-part').textContent = n === 1 ? '1 participante' : n + ' participantes';
      $('r-tabela').textContent = brl(t);
      $('r-desconto').textContent = desc > 0 ? '− ' + brl(desc) + ' (' + pct(descPct) + ')' : 'sem desconto';
      $('r-final').textContent = brl(final);
      $('r-pessoa').textContent = brl(Math.round(final / n));
      $('r-pix').textContent = pixOk ? brl(pix) + ' (' + pct(cfg.pixPct) + ' de desconto)' : brl(final) + ' (sem desconto do Pix)';
      $('r-parcela').textContent = cfg.parcelas + 'x de ' + brl(parcela);
      $('r-erro').hidden = !erro;
      $('r-erro-txt').textContent = erro;
      if (!erro && cfg.limite !== null && desc > Math.round(t * cfg.limite / 100)) {
        $('r-alerta').hidden = false;
        $('r-alerta-txt').textContent = 'O desconto de ' + pct(descPct) + ' passa do seu limite de ' + pct(cfg.limite) +
          '. A proposta vai para a aprovação do administrador; o PDF e o link só são liberados depois da aprovação.';
      }
    };
    ['participantes', 'desconto'].forEach(function (id) { $(id).addEventListener('input', atualizar); });
    form.querySelectorAll('input[name=desconto_tipo]').forEach(function (r) { r.addEventListener('change', atualizar); });
    var obs = $('observacao');
    var contar = function () { $('obs-cont').textContent = obs.value.length; };
    obs.addEventListener('input', contar);
    contar();
    atualizar();

    // ---------------------------------------------------------------- A/C: contato do lead ou "Outro…"
    var acSel = $('contato_id');
    if (acSel) {
      acSel.addEventListener('change', function () {
        var txt = $('contato_ac');
        txt.hidden = acSel.value !== '';
        if (!txt.hidden) { txt.focus(); } else { txt.value = ''; }
      });
    }

    // ---------------------------------------------------------------- busca de lead
    var q = $('lead-q');
    if (q) {
      var lista = $('lead-resultados');
      var timer = null;
      var escolher = function (it) {
        $('lead_id').value = it.id;
        $('lead-nome').textContent = it.nome;
        $('lead-info').textContent = [it.cnpj, it.cidade, it.etapa].filter(Boolean).join(' · ');
        $('lead-escolhido').hidden = false;
        $('lead-busca').hidden = true;
        var ac = $('contato_id');
        if (ac && it.contatos) {
          // 010: A/C = contatos do lead escolhido (principal selecionado) + "Outro…"
          ac.innerHTML = '';
          it.contatos.forEach(function (c) {
            var o = document.createElement('option'); o.value = c.id; o.textContent = c.rotulo + (c.principal ? ' (principal)' : '');
            if (c.principal) { o.selected = true; }
            ac.appendChild(o);
          });
          var outro = document.createElement('option'); outro.value = ''; outro.textContent = 'Outro… (digitar)';
          if (!it.contatos.length) { outro.selected = true; }
          ac.appendChild(outro);
          ac.dispatchEvent(new Event('change'));
        } else if (it.contato && !$('contato_ac').value) { $('contato_ac').value = it.contato; }
        lista.innerHTML = '';
      };
      q.addEventListener('input', function () {
        clearTimeout(timer);
        var termo = q.value.trim();
        if (termo.length < 2) { lista.innerHTML = ''; return; }
        timer = setTimeout(function () {
          fetch(q.getAttribute('data-url') + '?q=' + encodeURIComponent(termo), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
              lista.innerHTML = '';
              if (!d.itens.length) {
                lista.innerHTML = '<div class="list-group-item small fx-muted">Nenhum lead encontrado.</div>';
                return;
              }
              d.itens.forEach(function (it) {
                var b = document.createElement('button');
                b.type = 'button';
                b.className = 'list-group-item list-group-item-action';
                b.disabled = !!it.perdido;
                var t = document.createElement('div'); t.className = 'fw-semibold'; t.textContent = it.nome;
                var s = document.createElement('div'); s.className = 'small fx-muted';
                s.textContent = [it.cnpj, it.contato, it.cidade, it.etapa + (it.perdido ? ' (reabra antes)' : '')].filter(Boolean).join(' · ');
                b.appendChild(t); b.appendChild(s);
                b.addEventListener('click', function () { escolher(it); });
                lista.appendChild(b);
              });
            });
        }, 250);
      });
      var trocar = $('lead-trocar');
      if (trocar) {
        trocar.addEventListener('click', function () {
          $('lead_id').value = '';
          $('lead-escolhido').hidden = true;
          $('lead-busca').hidden = false;
          q.focus();
        });
      }
    }
  }

  // ------------------------------------------------------------------ copiar link (detalhe)
  document.querySelectorAll('[data-copiar-link]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var link = btn.getAttribute('data-link');
      var feito = function () {
        var token = document.querySelector('meta[name=csrf-token]').getAttribute('content');
        fetch(btn.getAttribute('data-url'), { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (d) {
            if (!d.ok) { alert(d.erro || 'Não foi possível marcar como enviada.'); return; }
            btn.innerHTML = 'Link copiado';
            var st = document.querySelector('[data-status-proposta]');
            if (st && d.rotulo) { st.textContent = d.rotulo; }
          });
      };
      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(link).then(feito, function () { window.prompt('Copie o link:', link); feito(); });
      } else {
        window.prompt('Copie o link:', link);
        feito();
      }
    });
  });
})();
