/* Kanban do CRM — arrastar e soltar (SortableJS 1.15.2). Muda a etapa via POST JSON. */
(function () {
  'use strict';
  var raiz = document.querySelector('[data-fx-kanban]');
  if (!raiz || !window.Sortable) return;

  var url = raiz.getAttribute('data-url');
  var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content;
  var gestao = raiz.getAttribute('data-gestao') === '1';
  var admin = raiz.getAttribute('data-admin') === '1';
  var toast = document.querySelector('[data-fx-toast]');

  function avisar(msg, erro) {
    if (!toast) return;
    toast.textContent = msg;
    toast.classList.toggle('is-erro', !!erro);
    toast.hidden = false;
    clearTimeout(avisar.t);
    avisar.t = setTimeout(function () { toast.hidden = true; }, 3500);
  }

  function contar(etapa, delta) {
    var el = raiz.querySelector('[data-fx-count="' + etapa + '"]');
    if (!el) return;
    var n = parseInt(el.textContent.replace(/\D/g, ''), 10) || 0;
    el.textContent = (n + delta).toLocaleString('pt-BR');
  }

  function desfazer(ev) {
    var origem = ev.from;
    var ref = origem.children[ev.oldIndex] || null;
    origem.insertBefore(ev.item, ref);
  }

  function enviar(ev, etapa, motivo) {
    var card = ev.item;
    var id = card.getAttribute('data-id');
    var de = card.getAttribute('data-etapa');
    card.classList.add('is-salvando');
    fetch(url.replace('__ID__', id), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify({ etapa: etapa, motivo: motivo || null }),
      credentials: 'same-origin'
    }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (res) {
        card.classList.remove('is-salvando');
        if (!res.ok || !res.j.ok) { desfazer(ev); avisar(res.j.erro || (res.j.message || 'Não foi possível mover.'), true); return; }
        card.setAttribute('data-etapa', etapa);
        contar(de, -1); contar(etapa, +1);
        avisar('Movido para ' + res.j.rotulo + '.');
      })
      .catch(function () { card.classList.remove('is-salvando'); desfazer(ev); avisar('Falha de conexão. Tente de novo.', true); });
  }

  function modal(id, aoConfirmar, aoCancelar) {
    var el = document.getElementById(id);
    if (!el || !window.bootstrap) { aoCancelar(); return; }
    var m = bootstrap.Modal.getOrCreateInstance(el);
    var confirmado = false;
    var btn = el.querySelector('[data-fx-confirmar]');
    var clique = function () { confirmado = true; m.hide(); aoConfirmar(el); };
    btn.addEventListener('click', clique, { once: true });
    el.addEventListener('hidden.bs.modal', function fim() {
      el.removeEventListener('hidden.bs.modal', fim);
      btn.removeEventListener('click', clique);
      if (!confirmado) aoCancelar();
    });
    m.show();
  }

  raiz.querySelectorAll('[data-fx-coluna]').forEach(function (col) {
    new Sortable(col, {
      group: 'funil', animation: 150, ghostClass: 'is-fantasma', dragClass: 'is-arrastando',
      draggable: '.fx-kcard', filter: 'a', preventOnFilter: false, delay: 120, delayOnTouchOnly: true,
      onEnd: function (ev) {
        if (ev.from === ev.to) return;
        var para = ev.to.getAttribute('data-fx-coluna');
        var de = ev.item.getAttribute('data-etapa');
        if (de === 'opt_out' && !admin) { desfazer(ev); avisar('Só um administrador tira um lead de opt-out.', true); return; }
        if (de === 'perdido' && !gestao) { desfazer(ev); avisar('Só gestor ou administrador reabre um lead perdido.', true); return; }
        if (para === 'perdido') {
          modal('fx-modal-perdido', function (el) {
            var motivo = el.querySelector('#fx-mp-motivo').value;
            var extra = el.querySelector('#fx-mp-outro').value.trim();
            enviar(ev, para, extra ? motivo + ': ' + extra : motivo);
          }, function () { desfazer(ev); });
          return;
        }
        if (para === 'opt_out') {
          modal('fx-modal-optout', function () { enviar(ev, para); }, function () { desfazer(ev); });
          return;
        }
        enviar(ev, para);
      }
    });
  });
})();
