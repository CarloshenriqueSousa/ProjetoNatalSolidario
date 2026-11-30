/**
 * Natal Solidário — Interações globais (JavaScript puro).
 */
(function () {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const brl = (v) => (Number(v) < 0 ? '-' : '') + 'R$ ' + Math.abs(Number(v || 0)).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const parseMoney = (v) => {
    v = String(v || '').replace(/[R$\s]/g, '');
    if (v.includes(',')) v = v.replace(/\./g, '').replace(',', '.');
    return parseFloat(v) || 0;
  };
  window.NS = { brl, parseMoney };

  /* ---------- Tema ---------- */
  const syncThemeIcon = () => {
    const dark = document.documentElement.dataset.theme === 'dark';
    $$('.theme-light').forEach((i) => i.classList.toggle('hide', dark));
    $$('.theme-dark').forEach((i) => i.classList.toggle('hide', !dark));
  };
  document.addEventListener('click', (e) => {
    if (!e.target.closest('[data-theme-toggle]')) return;
    const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
    document.documentElement.dataset.theme = next;
    try { localStorage.setItem('ns-theme', next); } catch (err) {}
    syncThemeIcon();
    document.dispatchEvent(new Event('themechange'));
  });
  syncThemeIcon();

  /* ---------- Navegação mobile ---------- */
  document.addEventListener('click', (e) => {
    if (e.target.closest('[data-toggle-nav]')) document.body.classList.toggle('nav-open');
    if (e.target.closest('[data-close-nav]')) document.body.classList.remove('nav-open');
  });

  /* ---------- Dropdowns ---------- */
  document.addEventListener('click', (e) => {
    const t = e.target.closest('[data-dropdown-toggle]');
    $$('[data-dropdown].open').forEach((d) => { if (!t || !d.contains(t)) d.classList.remove('open'); });
    if (t) t.closest('[data-dropdown]').classList.toggle('open');
    syncDropdowns();
  });
  const syncDropdowns = () => $$('[data-dropdown-toggle]').forEach((b) => b.setAttribute('aria-expanded', b.closest('[data-dropdown]').classList.contains('open')));
  // Esc fecha menus abertos
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    $$('[data-dropdown].open').forEach((d) => d.classList.remove('open'));
    syncDropdowns();
    document.body.classList.remove('nav-open');
  });

  /* ---------- Toasts ---------- */
  const closeToast = (t) => { t.classList.add('hide-anim'); setTimeout(() => t.remove(), 220); };
  $$('.toast[data-autohide]').forEach((t, i) => setTimeout(() => closeToast(t), 5000 + i * 600));
  document.addEventListener('click', (e) => { const c = e.target.closest('.toast .close'); if (c) closeToast(c.closest('.toast')); });
  window.NS.toast = (msg, type = 'success') => {
    const box = $('#toasts'); if (!box) return alert(msg);
    const t = document.createElement('div');
    t.className = 'toast toast-' + type;
    t.innerHTML = `<span class="ti"><svg class="icon icon-sm"><use href="#i-${type === 'error' ? 'alert' : 'check'}"/></svg></span><div></div><button class="close"><svg class="icon icon-sm"><use href="#i-x"/></svg></button>`;
    t.querySelector('div').textContent = msg;
    box.appendChild(t); setTimeout(() => closeToast(t), 4000);
  };

  /* ---------- Modais (<dialog>) ---------- */
  document.addEventListener('click', (e) => {
    const o = e.target.closest('[data-open]');
    if (o) {
      e.preventDefault();
      const d = $(o.dataset.open);
      if (!d) return;
      // Preenche campos do modal a partir de data-fill='{"campo":"valor"}'
      if (o.dataset.fill) {
        try {
          const data = JSON.parse(o.dataset.fill);
          Object.entries(data).forEach(([k, v]) => {
            $$(`[name="${k}"]`, d).forEach((f) => {
              if (f.type === 'checkbox') f.checked = !!+v;
              else if (f.type === 'radio') f.checked = f.value == v;
              else f.value = v ?? '';
              f.dispatchEvent(new Event('change', { bubbles: true }));
            });
            $$(`[data-text="${k}"]`, d).forEach((n) => (n.textContent = v ?? ''));
          });
        } catch (err) {}
      }
      d.showModal();
      const first = $('input:not([type=hidden]):not([readonly]), select, textarea', d);
      if (first) setTimeout(() => first.focus(), 50);
    }
    const c = e.target.closest('[data-close]');
    if (c) { e.preventDefault(); c.closest('dialog').close(); }
  });
  // Fecha ao clicar fora, mas não quando o usuário arrasta (ex.: selecionando texto) de dentro para fora
  $$('dialog.modal').forEach((d) => {
    let fora = false;
    d.addEventListener('mousedown', (e) => { fora = e.target === d; });
    d.addEventListener('click', (e) => { if (fora && e.target === d) d.close(); fora = false; });
  });

  /* ---------- Confirmações ---------- */
  document.addEventListener('submit', (e) => {
    const f = e.target;
    if (e.defaultPrevented) return;
    if (f.dataset.confirm && !confirm(f.dataset.confirm)) { e.preventDefault(); return; }
    if (f.getAttribute('method')?.toLowerCase() !== 'post' || f.hasAttribute('data-no-loading')) return;
    if (f.dataset.sending) { e.preventDefault(); return; } // evita envio duplicado
    f.dataset.sending = '1';
    const btn = e.submitter || f.querySelector('button:not([type=button])');
    if (!btn) return;
    setTimeout(() => {
      btn.disabled = true;
      if (btn.classList.contains('btn-icon') || btn.hasAttribute('data-no-loading')) return;
      btn.dataset.label = btn.innerHTML;
      btn.textContent = btn.dataset.loading || 'Salvando…';
    }, 0);
  });
  // Ao voltar pelo navegador, libera os botões que ficaram em "Salvando…"
  window.addEventListener('pageshow', (e) => {
    if (!e.persisted) return;
    $$('form[data-sending]').forEach((f) => {
      delete f.dataset.sending;
      $$('button[disabled]', f).forEach((b) => { b.disabled = false; if (b.dataset.label) { b.innerHTML = b.dataset.label; delete b.dataset.label; } });
    });
  });
  document.addEventListener('click', (e) => {
    const a = e.target.closest('a[data-confirm]');
    if (a && !confirm(a.dataset.confirm)) e.preventDefault();
  });

  /* ---------- Busca e ordenação em tabelas ---------- */
  $$('[data-table-search]').forEach((inp) => {
    const table = $(inp.dataset.tableSearch);
    if (!table) return;
    const counter = inp.dataset.counter ? $(inp.dataset.counter) : null;
    const run = () => {
      const q = inp.value.trim().toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
      let n = 0;
      $$('tbody tr', table).forEach((tr) => {
        if (tr.dataset.empty !== undefined) return;
        const txt = tr.textContent.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
        const show = !q || txt.includes(q);
        tr.style.display = show ? '' : 'none';
        if (show) n++;
      });
      if (counter) counter.textContent = n;
      let vazio = $('tr[data-no-match]', table);
      if (!vazio && q && !n) {
        vazio = document.createElement('tr');
        vazio.dataset.noMatch = ''; vazio.dataset.empty = '';
        vazio.innerHTML = `<td colspan="${$$('thead th', table).length || 1}" class="muted center">Nenhum resultado para a busca.</td>`;
        $('tbody', table).appendChild(vazio);
      }
      if (vazio) vazio.style.display = q && !n && !$('tr[data-empty]:not([data-no-match])', table) ? '' : 'none';
    };
    inp.addEventListener('input', run);
  });
  $$('table[data-sortable]').forEach((table) => {
    $$('th[data-sort]', table).forEach((th, idx) => {
      th.addEventListener('click', () => {
        const col = Array.from(th.parentNode.children).indexOf(th);
        const asc = !th.classList.contains('sorted-asc');
        $$('th', table).forEach((h) => h.classList.remove('sorted-asc', 'sorted-desc'));
        th.classList.add(asc ? 'sorted-asc' : 'sorted-desc');
        const tbody = $('tbody', table);
        const rows = $$('tr', tbody).filter((r) => r.dataset.empty === undefined);
        const val = (r) => {
          const c = r.children[col]; if (!c) return '';
          const raw = c.dataset.value ?? c.textContent.trim();
          if (th.dataset.sort !== 'num') return raw;
          // data-value vem do banco (ponto decimal); texto da tela está em pt-BR ("1.234,56")
          if (c.dataset.value !== undefined) return parseFloat(raw) || 0;
          return parseFloat(raw.replace(/[^\d,\-−]/g, '').replace('−', '-').replace(',', '.')) || 0;
        };
        rows.sort((a, b) => { const x = val(a), y = val(b); const c = typeof x === 'number' && typeof y === 'number' ? x - y : String(x).localeCompare(String(y), 'pt-BR', { numeric: true, sensitivity: 'base' }); return c * (asc ? 1 : -1); });
        rows.forEach((r) => tbody.appendChild(r));
      });
    });
  });

  /* ---------- Tabs ---------- */
  $$('[data-tabs]').forEach((tabs) => {
    const btns = $$('[data-tab]', tabs);
    const activate = (id) => {
      btns.forEach((b) => b.classList.toggle('active', b.dataset.tab === id));
      $$('.tab-panel', tabs.parentNode).forEach((p) => p.classList.toggle('active', p.id === id));
      try { history.replaceState(null, '', '#' + id); } catch (e) {}
      if (window.NSCharts) window.NSCharts.render($('#' + id));
    };
    btns.forEach((b) => b.addEventListener('click', (e) => { e.preventDefault(); activate(b.dataset.tab); }));
    const h = location.hash.slice(1);
    if (h && btns.some((b) => b.dataset.tab === h)) activate(h);
  });

  /* ---------- Mostrar/ocultar senha ---------- */
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-pw-toggle]');
    if (!b) return;
    const inp = b.parentNode.querySelector('input');
    inp.type = inp.type === 'password' ? 'text' : 'password';
    b.querySelector('use').setAttribute('href', inp.type === 'password' ? '#i-eye' : '#i-eye-off');
  });

  /* ---------- Foco inicial sem rolar a página (nem abrir teclado no celular) ---------- */
  if (matchMedia('(pointer: fine)').matches) $('[data-autofocus]')?.focus({ preventScroll: true });

  /* ---------- Stepper: no celular, mostra a etapa atual ---------- */
  $$('.stepper').forEach((s) => {
    const c = $('.step.current, .step.is-alert', s) || $$('.step.done', s).pop();
    if (c) s.scrollLeft = c.offsetLeft - s.offsetLeft - (s.clientWidth - c.offsetWidth) / 2;
  });

  /* ---------- Copiar ---------- */
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-copy]');
    if (!b) return;
    const text = b.dataset.copy;
    (navigator.clipboard ? navigator.clipboard.writeText(text) : Promise.reject()).then(
      () => window.NS.toast('Copiado para a área de transferência.'),
      () => { prompt('Copie o texto:', text); }
    );
  });

  /* ---------- Auto-submit de filtros ---------- */
  $$('[data-autosubmit]').forEach((f) => {
    $$('select, input[type=date], input[type=checkbox]', f).forEach((i) => i.addEventListener('change', () => f.submit()));
  });

  /* ---------- Campos condicionais: data-show-when="campo=valor1|valor2" ---------- */
  const evalConditions = (root) => {
    $$('[data-show-when]', root).forEach((n) => {
      const [name, vals] = n.dataset.showWhen.split('=');
      const scope = n.closest('[data-scope]') || n.closest('form') || document;
      const fields = $$(`[name="${name}"], [data-name="${name}"]`, scope);
      let v = '';
      fields.forEach((f) => { if ((f.type === 'radio' || f.type === 'checkbox') ? f.checked : true) v = f.type === 'checkbox' ? (f.checked ? '1' : '0') : f.value; });
      const show = vals.split('|').includes(v);
      n.classList.toggle('hide', !show);
      $$('input, select, textarea', n).forEach((i) => (i.disabled = !show));
    });
  };
  document.addEventListener('change', (e) => evalConditions(e.target.closest('[data-scope]') || document));
  evalConditions(document);
  window.NS.evalConditions = evalConditions;

  /* ---------- Linhas dinâmicas (cadastro de lote, integrantes) ---------- */
  $$('[data-rows]').forEach((box) => {
    const tpl = $(box.dataset.rows);
    const list = $('[data-rows-list]', box);
    let idx = $$('[data-row]', list).length;
    const add = (focar = true) => {
      const html = tpl.innerHTML.replace(/__i__/g, idx++);
      list.insertAdjacentHTML('beforeend', html);
      const row = list.lastElementChild;
      evalConditions(row);
      const f = $('input, select', row); if (f && focar) f.focus();
      box.dispatchEvent(new Event('rowschange'));
    };
    $$('[data-add-row]', box).forEach((b) => b.addEventListener('click', (e) => { e.preventDefault(); add(); }));
    box.addEventListener('click', (e) => {
      const r = e.target.closest('[data-remove-row]');
      if (!r) return;
      e.preventDefault();
      if ($$('[data-row]', list).length <= (+box.dataset.min || 0)) return;
      r.closest('[data-row]').remove();
      box.dispatchEvent(new Event('rowschange'));
    });
    if (!$$('[data-row]', list).length && box.dataset.min) for (let i = 0; i < +box.dataset.min; i++) add(false);
  });

  /* ---------- Tamanhos de roupa conforme faixa etária ---------- */
  document.addEventListener('change', (e) => {
    const s = e.target.closest('[data-sizes-for]');
    if (!s) return;
    const row = s.closest('[data-row]') || s.closest('form');
    const target = $(s.dataset.sizesFor, row);
    if (!target) return;
    const opt = s.selectedOptions[0];
    const sizes = (opt && opt.dataset.sizes ? opt.dataset.sizes.split(',') : []);
    const cur = target.value;
    target.innerHTML = '<option value="">—</option>' + sizes.map((z) => `<option ${z === cur ? 'selected' : ''}>${z}</option>`).join('');
  });
  $$('[data-sizes-for]').forEach((s) => s.dispatchEvent(new Event('change', { bubbles: true })));

  /* ---------- Cálculo automático da prestação de contas de rifas ---------- */
  const calc = $('[data-rifa-calc]');
  if (calc) {
    const qtd = +calc.dataset.quantidade, unit = +calc.dataset.unit, cobrar = calc.dataset.cobrarPerdidas === '1';
    const f = (n) => calc.querySelector(`[name="${n}"]`);
    const out = (n) => $(`[data-out="${n}"]`);
    const run = () => {
      const v = +f('qtd_vendida').value || 0, d = +f('qtd_devolvida').value || 0, p = +f('qtd_perdida').value || 0;
      const ent = parseMoney(f('valor_entregue').value);
      const pend = qtd - v - d - p;
      const esp = (v + (cobrar ? p : 0)) * unit;
      const dif = ent - esp;
      out('pendentes').textContent = pend;
      out('pendentes').className = pend === 0 ? 'pos' : 'neg';
      out('esperado').textContent = brl(esp);
      out('diferenca').textContent = (dif > 0 ? '+' : '') + brl(dif);
      out('diferenca').className = Math.abs(dif) < 0.01 ? 'pos' : 'neg';
      out('percentual').textContent = (qtd ? (v / qtd * 100) : 0).toFixed(1).replace('.', ',') + '%';
      const ok = pend === 0 && Math.abs(dif) < 0.01;
      const st = out('status');
      st.className = 'badge badge-' + (pend < 0 ? 'danger' : ok ? 'teal' : 'danger');
      st.textContent = pend < 0 ? 'Quantidades excedem o lote' : ok ? 'Prestação realizada' : 'Com divergência';
    };
    calc.addEventListener('input', run);
    $$('[data-fill-esperado]', calc).forEach((b) => b.addEventListener('click', (e) => {
      e.preventDefault();
      const v = +f('qtd_vendida').value || 0, p = +f('qtd_perdida').value || 0;
      f('valor_entregue').value = ((v + (cobrar ? p : 0)) * unit).toFixed(2).replace('.', ',');
      run();
    }));
    run();
  }

  /* ---------- Total de rifas na entrega ---------- */
  const ent = $('[data-rifa-entrega]');
  if (ent) {
    const run = () => {
      const q = +ent.querySelector('[name=quantidade]').value || 0;
      const u = parseMoney(ent.querySelector('[name=valor_unitario]').value);
      $('[data-out=total]').textContent = brl(q * u);
    };
    ent.addEventListener('input', run); run();
  }

  /* ---------- Divisão percentual (soma 100%) ---------- */
  $$('[data-perc-pair]').forEach((a) => {
    const b = $(a.dataset.percPair);
    a.addEventListener('input', () => { const v = Math.min(100, Math.max(0, parseFloat(a.value.replace(',', '.')) || 0)); b.value = (100 - v).toString(); });
    b.addEventListener('input', () => { const v = Math.min(100, Math.max(0, parseFloat(b.value.replace(',', '.')) || 0)); a.value = (100 - v).toString(); });
  });

  /* ---------- Contas de demonstração no login ---------- */
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-demo]');
    if (!b) return;
    const [em, pw] = b.dataset.demo.split('|');
    $('#email').value = em; $('#senha').value = pw;
    $('#senha').closest('form').requestSubmit();
  });
})();
