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

    // Auto-submit de filtros: <select data-fx-autosubmit>
    document.querySelectorAll('[data-fx-autosubmit]').forEach(function (el) {
      el.addEventListener('change', function () { el.form && el.form.submit(); });
    });
  });
})();
