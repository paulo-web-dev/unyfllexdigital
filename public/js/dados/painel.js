/* Dados Gerenciais Unyflex Digital — comportamento do painel (sem dependências além de Bootstrap/Lucide). */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState !== 'loading') fn(); else document.addEventListener('DOMContentLoaded', fn);
  }

  ready(function () {
    if (window.lucide && typeof window.lucide.createIcons === 'function') window.lucide.createIcons();

    // Sidebar mobile
    var shell = document.querySelector('.dg-shell');
    document.querySelectorAll('[data-dg-menu]').forEach(function (btn) {
      btn.addEventListener('click', function () { shell && shell.classList.toggle('is-open'); });
    });
    var backdrop = document.querySelector('.dg-backdrop');
    if (backdrop) backdrop.addEventListener('click', function () { shell.classList.remove('is-open'); });

    // Confirmação simples em botões: <button data-dg-confirm="Texto">
    document.querySelectorAll('form [data-dg-confirm]').forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        if (!window.confirm(btn.getAttribute('data-dg-confirm'))) e.preventDefault();
      });
    });

    // Auto-submit de filtros: <select data-dg-autosubmit>
    document.querySelectorAll('[data-dg-autosubmit]').forEach(function (el) {
      el.addEventListener('change', function () { el.form && el.form.submit(); });
    });

    // Evita duplo envio: <form data-dg-once> desabilita os botões de submit depois do primeiro envio.
    document.querySelectorAll('form[data-dg-once]').forEach(function (form) {
      form.addEventListener('submit', function () {
        setTimeout(function () {
          form.querySelectorAll('button[type="submit"]').forEach(function (b) { b.disabled = true; });
        }, 0);
      });
    });

    // Autocomplete de município: <div class="dg-ac" data-dg-ac="URL"> com input[data-dg-ac-texto],
    // input[type=hidden][data-dg-ac-valor] e ul.dg-ac__list. Dispara "dg:municipio" ao escolher.
    document.querySelectorAll('[data-dg-ac]').forEach(function (box) {
      var url = box.getAttribute('data-dg-ac');
      var texto = box.querySelector('[data-dg-ac-texto]');
      var valor = box.querySelector('[data-dg-ac-valor]');
      var lista = box.querySelector('.dg-ac__list');
      var timer = null;
      var itens = [];
      var ativo = -1;
      if (!texto || !valor || !lista) return;

      function fechar() { lista.hidden = true; ativo = -1; }
      function escolher(m) {
        texto.value = m.nome + ' - ' + m.uf;
        valor.value = m.codigo_ibge;
        fechar();
        box.dispatchEvent(new CustomEvent('dg:municipio', { bubbles: true, detail: m }));
      }
      function render() {
        lista.innerHTML = '';
        if (!itens.length) {
          var vazio = document.createElement('li');
          vazio.className = 'dg-ac__item';
          vazio.textContent = 'Nenhum município encontrado';
          lista.appendChild(vazio);
        }
        itens.forEach(function (m, i) {
          var li = document.createElement('li');
          li.className = 'dg-ac__item' + (i === ativo ? ' is-active' : '');
          var nome = document.createElement('span');
          nome.textContent = m.nome + ' - ' + m.uf;
          var info = document.createElement('small');
          info.textContent = m.cliente ? 'cliente · ' + m.codigo_ibge : m.codigo_ibge;
          li.appendChild(nome); li.appendChild(info);
          li.addEventListener('mousedown', function (e) { e.preventDefault(); escolher(m); });
          lista.appendChild(li);
        });
        lista.hidden = false;
      }
      texto.addEventListener('input', function () {
        valor.value = '';
        clearTimeout(timer);
        var q = texto.value.trim();
        if (q.length < 2) { fechar(); return; }
        timer = setTimeout(function () {
          fetch(url + (url.indexOf('?') >= 0 ? '&' : '?') + 'q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : []; })
            .then(function (dados) { itens = Array.isArray(dados) ? dados : []; ativo = -1; render(); })
            .catch(function () { itens = []; fechar(); });
        }, 220);
      });
      texto.addEventListener('keydown', function (e) {
        if (lista.hidden || !itens.length) return;
        if (e.key === 'ArrowDown') { ativo = Math.min(ativo + 1, itens.length - 1); render(); e.preventDefault(); }
        if (e.key === 'ArrowUp') { ativo = Math.max(ativo - 1, 0); render(); e.preventDefault(); }
        if (e.key === 'Enter' && ativo >= 0) { escolher(itens[ativo]); e.preventDefault(); }
        if (e.key === 'Escape') fechar();
      });
      texto.addEventListener('blur', function () { setTimeout(fechar, 150); });
    });

    // Estimativa da coleta: [data-dg-estimativa] com JSON {completa, rapida} por município é
    // carregado do endpoint de autocomplete (orgaos/orgaos_capacitacao). Atualiza ao trocar modo/município.
    document.querySelectorAll('[data-dg-estimativa-form]').forEach(function (form) {
      var saida = form.querySelector('[data-dg-estimativa]');
      var porMes = parseInt(form.getAttribute('data-dg-segundos-mes') || '35', 10);
      // data-dg-meses = {"2026": 12, "2025": 15, ...}: meses da etapa de contratos por ano (ano corrente vai só até hoje).
      var mesesPorAno = {};
      try { mesesPorAno = JSON.parse(form.getAttribute('data-dg-meses') || '{}'); } catch (e) { mesesPorAno = {}; }
      var atual = null;
      function fmt(seg) {
        if (seg < 60) return 'menos de 1 min';
        var h = Math.floor(seg / 3600), m = Math.round((seg % 3600) / 60);
        if (m === 60) { h++; m = 0; }
        return 'cerca de ' + (h ? h + ' h' + (m ? ' ' + m + ' min' : '') : m + ' min');
      }
      function atualizar() {
        if (!saida) return;
        var modo = (form.querySelector('input[name="modo"]:checked') || {}).value || 'completa';
        var ano = parseInt((form.querySelector('[name="ano"]') || {}).value || '0', 10);
        var meses = parseInt(mesesPorAno[ano] || 15, 10);
        if (!atual) { saida.textContent = 'Escolha o município para ver a estimativa.'; return; }
        var orgaos = modo === 'rapida' ? (atual.orgaos_capacitacao && atual.orgaos_capacitacao[ano]) || 0 : atual.orgaos || 0;
        if (!orgaos) {
          saida.textContent = modo === 'rapida'
            ? 'Etapa de contratos: o número de órgãos com capacitação só é conhecido depois da etapa de contratações (normalmente poucos).'
            : 'Etapa de contratos: órgãos ainda não conhecidos (primeira coleta). Cada órgão leva ' + fmt(meses * porMes) + '.';
          return;
        }
        saida.textContent = 'Etapa de contratos: ' + orgaos + ' órgão(s) × ' + meses + ' meses × ~' + porMes + ' s = ' + fmt(orgaos * meses * porMes) + ' (fora a etapa de contratações).';
      }
      form.addEventListener('dg:municipio', function (e) { atual = e.detail; atualizar(); });
      form.querySelectorAll('input[name="modo"], [name="ano"]').forEach(function (el) { el.addEventListener('change', atualizar); });
      var inicial = form.getAttribute('data-dg-municipio-inicial');
      if (inicial) { try { atual = JSON.parse(inicial); } catch (e) { atual = null; } }
      atualizar();
    });
  });
})();
