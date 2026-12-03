/* Fornecedores Unyflex Digital — comportamento do painel (sem dependências além de Bootstrap/Lucide). */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState !== 'loading') fn(); else document.addEventListener('DOMContentLoaded', fn);
  }

  ready(function () {
    if (window.lucide && typeof window.lucide.createIcons === 'function') window.lucide.createIcons();

    // Sidebar mobile
    var shell = document.querySelector('.fx-shell');
    document.querySelectorAll('[data-fx-menu]').forEach(function (btn) {
      btn.addEventListener('click', function () { shell && shell.classList.toggle('is-open'); });
    });
    var backdrop = document.querySelector('.fx-backdrop');
    if (backdrop) backdrop.addEventListener('click', function () { shell.classList.remove('is-open'); });

    // Confirmação simples em botões perigosos: <button data-fx-confirm="Texto">
    document.querySelectorAll('form [data-fx-confirm]').forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        if (!window.confirm(btn.getAttribute('data-fx-confirm'))) e.preventDefault();
      });
    });

    // Seleção em massa: [data-fx-check-all] marca todos [data-fx-check]; botões [data-fx-bulk-btn]
    // só habilitam com algo marcado; [data-fx-bulk-count] mostra a contagem.
    var checks = Array.prototype.slice.call(document.querySelectorAll('[data-fx-check]'));
    var todos = document.querySelector('[data-fx-check-all]');
    function atualizarBulk() {
      var n = checks.filter(function (c) { return c.checked; }).length;
      document.querySelectorAll('[data-fx-bulk-count]').forEach(function (el) { el.textContent = n; });
      document.querySelectorAll('[data-fx-bulk-btn]').forEach(function (b) { b.disabled = n === 0; });
      document.querySelectorAll('[data-fx-bulk]').forEach(function (b) { b.classList.toggle('is-active', n > 0); });
      if (todos) todos.checked = n > 0 && n === checks.length;
    }
    if (todos) todos.addEventListener('change', function () { checks.forEach(function (c) { c.checked = todos.checked; }); atualizarBulk(); });
    checks.forEach(function (c) { c.addEventListener('change', atualizarBulk); });
    if (checks.length) atualizarBulk();

    // Registro de contato: retorno obrigatório quando o resultado é "retornar"; atalhos de horário.
    document.querySelectorAll('[data-fx-contato]').forEach(function (form) {
      var ret = form.querySelector('[data-fx-retorno]');
      var aviso = form.querySelector('[data-fx-retorno-obrig]');
      form.querySelectorAll('input[name="resultado"]').forEach(function (r) {
        r.addEventListener('change', function () {
          var obrig = r.value === 'retornar' && r.checked;
          if (ret) ret.required = obrig;
          if (aviso) aviso.hidden = !obrig;
        });
      });
      form.querySelectorAll('[data-fx-quando]').forEach(function (b) {
        b.addEventListener('click', function () {
          if (!ret) return;
          var tipo = b.getAttribute('data-fx-quando');
          if (tipo === 'limpar') { ret.value = ''; return; }
          // "agora" vem do servidor em horário de Brasília (Y-m-dTH:i), independente do fuso do aparelho.
          var p = (b.getAttribute('data-fx-agora') || '').match(/(\d+)-(\d+)-(\d+)T(\d+):(\d+)/);
          if (!p) return;
          var d = new Date(+p[1], +p[2] - 1, +p[3], +p[4], +p[5]);
          if (tipo === '+2h') d.setHours(d.getHours() + 2);
          if (tipo === 'amanha9') { d.setDate(d.getDate() + 1); d.setHours(9, 0, 0, 0); }
          var z = function (n) { return (n < 10 ? '0' : '') + n; };
          ret.value = d.getFullYear() + '-' + z(d.getMonth() + 1) + '-' + z(d.getDate()) + 'T' + z(d.getHours()) + ':' + z(d.getMinutes());
        });
      });
      form.addEventListener('submit', function (e) {
        if (!form.querySelector('input[name="resultado"]:checked')) {
          e.preventDefault();
          var g = form.querySelector('.fx-resultados');
          if (g) { g.classList.add('fx-shake'); setTimeout(function () { g.classList.remove('fx-shake'); }, 500); }
        }
      });
    });

    // Etapa "perdido" exige motivo: mostra o seletor de motivo quando necessário.
    document.querySelectorAll('[data-fx-etapa-form]').forEach(function (form) {
      var sel = form.querySelector('select[name="etapa"]');
      var motivo = form.querySelector('[data-fx-motivo]');
      function sync() {
        var perdido = sel && sel.value === 'perdido';
        if (motivo) { motivo.hidden = !perdido; var m = motivo.querySelector('select,input'); if (m) m.required = perdido; }
      }
      if (sel) sel.addEventListener('change', sync);
      sync();
      form.addEventListener('submit', function (e) {
        if (sel && sel.value === 'opt_out' && !window.confirm('Marcar como opt-out? O lead sai de rotas, distribuição e exportação, e só um administrador pode reverter.')) e.preventDefault();
      });
    });

    // Copiar (contatos): <button data-fx-copiar="texto">. Feedback discreto "Copiado" por 1,5 s.
    document.querySelectorAll('[data-fx-copiar]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var texto = btn.getAttribute('data-fx-copiar');
        var aviso = function () {
          var antes = btn.getAttribute('data-fx-rotulo') || btn.innerHTML;
          btn.setAttribute('data-fx-rotulo', antes);
          btn.classList.add('fx-copiado');
          btn.innerHTML = '<span>Copiado</span>';
          setTimeout(function () { btn.innerHTML = antes; btn.classList.remove('fx-copiado'); if (window.lucide) window.lucide.createIcons(); }, 1500);
        };
        if (navigator.clipboard && window.isSecureContext) {
          navigator.clipboard.writeText(texto).then(aviso, function () { window.prompt('Copie:', texto); });
        } else {
          var t = document.createElement('textarea'); t.value = texto; t.setAttribute('readonly', ''); t.style.position = 'fixed'; t.style.opacity = '0';
          document.body.appendChild(t); t.select();
          try { document.execCommand('copy') ? aviso() : window.prompt('Copie:', texto); } catch (e) { window.prompt('Copie:', texto); }
          document.body.removeChild(t);
        }
      });
    });

    // Remover contato: confirmação
    document.querySelectorAll('[data-fx-confirmar]').forEach(function (form) {
      form.addEventListener('submit', function (e) { if (!window.confirm(form.getAttribute('data-fx-confirmar'))) e.preventDefault(); });
    });

    // Auto-submit de filtros: <select data-fx-autosubmit>
    document.querySelectorAll('[data-fx-autosubmit]').forEach(function (el) {
      el.addEventListener('change', function () { el.form && el.form.submit(); });
    });
  });
})();
