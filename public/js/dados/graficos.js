/*
 * Dados Gerenciais — gráficos (Chart.js 4.4.1, carregado pela página).
 * Cada <canvas data-dg-grafico="tipo" data-dg-fonte="id-do-json"> lê um <script type="application/json" id="...">.
 * Série Unyflex sempre em --dg-green-500; concorrentes em tons neutros (CONTEXTO §3).
 */
(function () {
  'use strict';
  if (!window.Chart) return;

  var css = getComputedStyle(document.documentElement);
  var cor = function (nome, padrao) { return (css.getPropertyValue(nome) || '').trim() || padrao; };
  var C = {
    unyflex: cor('--dg-chart-unyflex', '#12915A'),
    neutros: [cor('--dg-chart-1', '#3E4C45'), cor('--dg-chart-2', '#6F7D75'), cor('--dg-chart-3', '#9AA69F'), cor('--dg-chart-4', '#C4CDC8')],
    pf: cor('--dg-chart-pf', '#D9B26F'),
    texto: cor('--dg-muted', '#647369'),
    grade: cor('--dg-border', '#E2EAE5'),
  };

  var moeda = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
  function curta(v) {
    var a = Math.abs(v);
    if (a >= 1e9) return 'R$ ' + (v / 1e9).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + ' bi';
    if (a >= 1e6) return 'R$ ' + (v / 1e6).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + ' mi';
    if (a >= 1e3) return 'R$ ' + (v / 1e3).toLocaleString('pt-BR', { maximumFractionDigits: 0 }) + ' mil';
    return moeda.format(v);
  }

  Chart.defaults.font.family = "'Manrope', system-ui, sans-serif";
  Chart.defaults.font.size = 12;
  Chart.defaults.color = C.texto;
  Chart.defaults.plugins.tooltip.callbacks.label = function (ctx) {
    var v = ctx.parsed && typeof ctx.parsed === 'object' ? (ctx.chart.options.indexAxis === 'y' ? ctx.parsed.x : ctx.parsed.y) : ctx.parsed;
    return (ctx.dataset.label ? ctx.dataset.label + ': ' : '') + moeda.format(v || 0);
  };

  function dados(canvas) {
    var el = document.getElementById(canvas.getAttribute('data-dg-fonte'));
    if (!el) return null;
    try { return JSON.parse(el.textContent); } catch (e) { return null; }
  }

  var construtores = {
    // [{nome, valor, tipo: unyflex|pj|outro}] → barras horizontais
    fornecedores: function (canvas, d) {
      var neutro = 0;
      var cores = d.map(function (i) {
        if (i.tipo === 'unyflex') return C.unyflex;
        if (i.nome.indexOf('Pessoa física') === 0) return C.pf;
        if (i.tipo === 'outro') return C.neutros[3];
        return C.neutros[Math.min(neutro++, 2)];
      });
      return new Chart(canvas, {
        type: 'bar',
        data: { labels: d.map(function (i) { return i.nome.length > 42 ? i.nome.slice(0, 40) + '…' : i.nome; }),
                datasets: [{ label: 'Valor contratado', data: d.map(function (i) { return i.valor; }), backgroundColor: cores, borderRadius: 6, maxBarThickness: 26 }] },
        options: {
          indexAxis: 'y', maintainAspectRatio: false,
          plugins: { legend: { display: false } },
          scales: { x: { ticks: { callback: curta }, grid: { color: C.grade } }, y: { grid: { display: false } } },
        },
      });
    },
    // {anos:[], capacitacao:[], unyflex:[], total:[]} → barras agrupadas por ano
    anos: function (canvas, d) {
      return new Chart(canvas, {
        type: 'bar',
        data: {
          labels: d.anos,
          datasets: [
            { label: 'Capacitação', data: d.capacitacao, backgroundColor: C.neutros[2], borderRadius: 6, maxBarThickness: 38 },
            { label: 'Unyflex (capacitação)', data: d.unyflex, backgroundColor: C.unyflex, borderRadius: 6, maxBarThickness: 38 },
          ],
        },
        options: {
          maintainAspectRatio: false,
          plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8 } } },
          scales: { y: { ticks: { callback: curta }, grid: { color: C.grade } }, x: { grid: { display: false } } },
        },
      });
    },
  };

  function iniciar() {
    document.querySelectorAll('canvas[data-dg-grafico]').forEach(function (canvas) {
      var tipo = canvas.getAttribute('data-dg-grafico');
      var d = dados(canvas);
      if (d && construtores[tipo]) construtores[tipo](canvas, d);
    });
  }
  if (document.readyState !== 'loading') iniciar(); else document.addEventListener('DOMContentLoaded', iniciar);
})();
