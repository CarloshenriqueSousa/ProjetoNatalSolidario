/**
 * Natal Solidário — Interações globais (JavaScript puro).
 */
(function () {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const brl = (v) => 'R$ ' + Number(v || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const parseMoneyCents = (v) => {
    const s = String(v || '').replace(/[R$\s]/g, '');
    const match = s.match(/^([+-]?)(?:(\d{1,3}(?:\.\d{3})*|\d+)(?:,(\d{1,2}))?|(\d+)\.(\d{1,2}))$/);
    if (!match) return 0;
    const whole = (match[2] || match[4]).replace(/\./g, '');
    const fraction = match[3] || match[5] || '';
    const cents = Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
    return match[1] === '-' ? -cents : cents;
  };
  const brlCents = (cents) => brl(cents / 100);
  const moneyInputCents = (cents) => `${Math.trunc(cents / 100)},${String(Math.abs(cents % 100)).padStart(2, '0')}`;
  const parseMoney = (v) => parseMoneyCents(v) / 100;
  window.NS = { brl, parseMoney, brlCents, parseMoneyCents };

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
              if (f.type === 'checkbox') f.checked = Array.isArray(v) ? v.map(String).includes(f.value) : !!+v;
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
  $$('dialog.modal').forEach((d) => d.addEventListener('click', (e) => { if (e.target === d) d.close(); }));

  /* ---------- Confirmações ---------- */
  document.addEventListener('submit', (e) => {
    const f = e.target;
    if (f.dataset.confirm && !confirm(f.dataset.confirm)) { e.preventDefault(); return; }
    const btn = f.querySelector('[type=submit]:not([data-no-loading])');
    if (btn && !f.dataset.noLoading) { setTimeout(() => { btn.disabled = true; btn.dataset.label = btn.innerHTML; btn.innerHTML = 'Salvando…'; }, 0); }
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
          const n = th.dataset.sort === 'num' ? parseMoney(raw) : null;
          return n !== null ? n : raw.toLowerCase();
        };
        rows.sort((a, b) => { const x = val(a), y = val(b); return (x > y ? 1 : x < y ? -1 : 0) * (asc ? 1 : -1); });
        $$('tr.group-row', tbody).forEach((g) => g.remove()); // agrupamento não vale para outra ordem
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
  // Todo campo de senha ganha o botão do olho (o login já traz o seu no HTML).
  $$('input[type=password]').forEach((inp) => {
    if (inp.parentNode.querySelector('[data-pw-toggle]')) return;
    const wrap = document.createElement('span');
    wrap.className = 'pw-wrap';
    inp.parentNode.insertBefore(wrap, inp);
    wrap.appendChild(inp);
    wrap.insertAdjacentHTML('beforeend', '<button type="button" class="btn btn-ghost btn-icon btn-xs pw-toggle" data-pw-toggle aria-label="Mostrar senha" title="Mostrar senha"><svg class="icon icon-sm"><use href="#i-eye"/></svg></button>');
  });
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-pw-toggle]');
    if (!b) return;
    const inp = b.parentNode.querySelector('input');
    inp.type = inp.type === 'password' ? 'text' : 'password';
    b.querySelector('use').setAttribute('href', inp.type === 'password' ? '#i-eye' : '#i-eye-off');
    b.setAttribute('aria-label', inp.type === 'password' ? 'Mostrar senha' : 'Ocultar senha');
    b.title = b.getAttribute('aria-label');
  });

  /* ---------- Lotes por kg: o peso estimado acompanha a quantidade até a pessoa digitar o peso ---------- */
  document.addEventListener('input', (e) => {
    const t = e.target;
    if (t.name === 'peso_kg') { t.dataset.manual = '1'; return; }
    if (!t.dataset.kgUnidade) return;
    const peso = t.form && t.form.querySelector('input[name=peso_kg]');
    if (!peso || peso.dataset.manual) return;
    const kg = (parseInt(t.value, 10) || 0) * parseFloat(t.dataset.kgUnidade);
    peso.value = kg > 0 ? kg.toFixed(2).replace('.', ',') : '';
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

  /* ---------- Botões de imprimir (sem onclick inline: a CSP o bloquearia) ---------- */
  document.addEventListener('click', (e) => { if (e.target.closest('[data-print]')) window.print(); });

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
      // Campos desativados (escondidos por outra condição) não decidem o valor.
      fields.forEach((f) => { if (!f.disabled && ((f.type === 'radio' || f.type === 'checkbox') ? f.checked : true)) v = f.type === 'checkbox' ? (f.checked ? '1' : '0') : f.value; });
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
    const add = () => {
      const html = tpl.innerHTML.replace(/__i__/g, idx++);
      list.insertAdjacentHTML('beforeend', html);
      const row = list.lastElementChild;
      evalConditions(row);
      const f = $('input, select', row); if (f) f.focus();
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
    if (!$$('[data-row]', list).length && box.dataset.min) for (let i = 0; i < +box.dataset.min; i++) add();
  });

  /* ---------- Prêmio compartilhado: quanto cada sala recebe ---------- */
  const updatePremio = (m) => {
    if (!m) return;
    const n = $$('[name="turmas[]"]:checked', m).length;
    const cents = parseMoneyCents($('[data-premio-valor]', m).value);
    $('[data-premio-parte]', m).textContent = n && cents > 0
      ? n + ' sala(s) · cerca de ' + brlCents(Math.floor(cents / n)) + ' para cada uma.'
      : 'O valor é dividido em partes iguais entre as salas marcadas.';
  };
  ['input', 'change'].forEach((ev) => document.addEventListener(ev, (e) => updatePremio(e.target.closest('#modal-premio'))));

  /* ---------- Configurações: amostras da cor principal ---------- */
  document.addEventListener('click', (e) => {
    const sw = e.target.closest('[data-cor]');
    const inp = sw && $('[data-cor-preview]');
    if (!inp) return;
    inp.value = sw.dataset.cor;
    inp.dispatchEvent(new Event('input', { bubbles: true }));
  });
  document.addEventListener('input', (e) => {
    if (e.target.matches('[data-cor-preview]')) document.documentElement.style.setProperty('--primary', e.target.value);
  });

  /* ---------- Integrantes: filhos são menino/menina; os demais, masculino/feminino ---------- */
  document.addEventListener('input', (e) => {
    const p = e.target.closest('[data-parentesco]');
    const sel = p && p.closest('[data-row]') && $('[data-sexo]', p.closest('[data-row]'));
    if (!sel) return;
    const filho = /^(filh|entead)/i.test(p.value.trim());
    sel.querySelector('[value="M"]').textContent = filho ? 'Menino' : 'Masculino';
    sel.querySelector('[value="F"]').textContent = filho ? 'Menina' : 'Feminino';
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
  /* ---------- Prestação de contas geral: esperado, resultado por linha e totais das marcadas ---------- */
  // Mesmas regras de Rifa::calcular()/resumoAcerto(); na segunda prestação o total = já recebido + trazido agora.
  const geral = $('[data-acerto-geral]');
  if (geral) {
    const linhas = $$('[data-acerto-row]', geral);
    const contas = (tr) => {
      const q = (k) => +(tr.querySelector(`[data-q="${k}"]`) || {}).value || 0;
      const unitCents = parseMoneyCents(tr.dataset.unit), cobrar = tr.dataset.cobrar === '1', anterior = +tr.dataset.anterior || 0;
      const v = q('v'), d = q('d'), p = q('p');
      const campo = tr.querySelector('[data-q="valor"]');
      const digitado = Math.max(0, parseMoneyCents(campo.value));
      const recebido = campo.name.endsWith('[valor_agora]') ? anterior + digitado : digitado;
      const esperado = (v + (cobrar ? p : 0)) * unitCents;
      return { v, d, p, recebido, esperado, dif: recebido - esperado, pend: (+tr.dataset.qtd) - v - d - p, vazio: campo.value.trim() === '' && !tr.querySelector('[data-q="v"]').value };
    };
    const totais = () => {
      let n = 0, esp = 0, rec = 0, falta = 0, sobra = 0, sala = 0;
      linhas.forEach((tr) => {
        if (!tr.querySelector('[name$="[incluir]"]').checked) return;
        const c = contas(tr);
        n++; esp += c.esperado; rec += c.recebido;
        if (c.dif < 0) falta -= c.dif; else sobra += c.dif;
        sala += Math.floor(c.recebido * (+tr.dataset.pct || 0) / 100);
      });
      const out = (k) => geral.querySelector(`[data-total-${k}]`);
      out('marcadas').textContent = n ? `${n} turma(s) marcada(s)` : 'Nenhuma turma marcada';
      out('recebido').textContent = n ? brlCents(rec) : '—';
      out('esperado').textContent = n ? brlCents(esp) : '—';
      out('resultado').innerHTML = !n ? '—' : falta ? `<b class="neg">Faltam ${brlCents(falta)}</b>` : `<b class="pos">Tudo pago</b>`;
      out('sala').textContent = n ? `Destinado às salas: ${brlCents(sala)}` + (sobra ? ` · sobram ${brlCents(sobra)}` : '') : '';
    };
    const run = (tr) => {
      const c = contas(tr);
      tr.querySelector('[data-esperado]').textContent = brlCents(c.esperado);
      const partes = [];
      if (c.dif < 0) partes.push('Faltam ' + brlCents(-c.dif));
      if (c.dif > 0) partes.push('Sobram ' + brlCents(c.dif));
      if (c.pend > 0) partes.push(c.pend + ' sem destino');
      if (c.pend < 0) partes.push('quantidades acima do lote');
      const cel = tr.querySelector('[data-resultado]');
      cel.textContent = c.vazio ? '—' : partes.length ? '⚠ ' + partes.join(' · ') : '✅ Tudo certo';
      cel.className = 'small ' + (c.vazio ? 'muted' : partes.length ? 'neg' : 'pos');
    };
    linhas.forEach((tr) => {
      const box = tr.querySelector('[name$="[incluir]"]');
      tr.addEventListener('input', (e) => { if (e.target !== box) box.checked = true; run(tr); totais(); });
      box.addEventListener('change', totais);
      run(tr);
    });
    $$('[data-check-rows]', geral).forEach((all) => all.addEventListener('change', () => {
      linhas.forEach((tr) => (tr.querySelector('[name$="[incluir]"]').checked = all.checked));
      totais();
    }));
    $$('[data-completar-devolvidas]', geral).forEach((b) => b.addEventListener('click', () => {
      linhas.forEach((tr) => {
        const vend = tr.querySelector('[data-q="v"]');
        if (vend.value === '') return;
        const c = contas(tr);
        tr.querySelector('[data-q="d"]').value = Math.max(0, (+tr.dataset.qtd) - c.v - c.p);
        tr.querySelector('[name$="[incluir]"]').checked = true;
        run(tr);
      });
      totais();
    }));
    totais();
  }

  const calc = $('[data-rifa-calc]');
  if (calc) {
    const qtd = +calc.dataset.quantidade, unitCents = parseMoneyCents(calc.dataset.unit), cobrar = calc.dataset.cobrarPerdidas === '1';
    // Segunda prestação: o campo é "valor_agora" e o total recebido = já recebido + agora.
    const anterior = +calc.dataset.anterior || 0;
    const f = (n) => calc.querySelector(`[name="${n}"]`);
    const out = (n) => $(`[data-out="${n}"]`);
    const campoValor = f('valor_agora') || f('valor_entregue');
    const run = () => {
      const v = +f('qtd_vendida').value || 0, d = +f('qtd_devolvida').value || 0, p = +f('qtd_perdida').value || 0;
      const agoraCents = parseMoneyCents(campoValor.value);
      const entCents = f('valor_agora') ? anterior + Math.max(0, agoraCents) : agoraCents;
      if (out('agora')) out('agora').textContent = brlCents(Math.max(0, agoraCents));
      if (out('recebido')) out('recebido').textContent = brlCents(entCents);
      const pend = qtd - v - d - p;
      const esperadoCents = (v + (cobrar ? p : 0)) * unitCents;
      const diferencaCents = entCents - esperadoCents;
      out('pendentes').textContent = pend;
      out('pendentes').className = pend === 0 ? 'pos' : 'neg';
      out('esperado').textContent = brlCents(esperadoCents);
      out('diferenca').textContent = (diferencaCents > 0 ? '+' : '') + brlCents(diferencaCents);
      out('diferenca').className = diferencaCents === 0 ? 'pos' : 'neg';
      // Mesma frase de Rifa::resumoAcerto()
      const partes = [];
      if (diferencaCents < 0) partes.push('Faltam ' + brlCents(-diferencaCents));
      if (diferencaCents > 0) partes.push('Sobram ' + brlCents(diferencaCents));
      if (pend > 0) partes.push(pend + ' rifa(s) sem destino');
      if (pend < 0) partes.push('quantidades acima do lote');
      const ok = !partes.length;
      out('resumo').textContent = ok ? '✅ Tudo certo' : '⚠ ' + partes.join(' · ');
      out('resumo').className = 'calc-big mt-2 ' + (ok ? 'pos' : 'neg');
      const salaCents = Math.floor(Math.max(0, entCents) * (+calc.dataset.pct || 0) / 100);
      out('sala').textContent = brlCents(salaCents);
      out('escola').textContent = brlCents(Math.max(0, entCents) - salaCents);
      out('saida').textContent = diferencaCents < 0
        ? `Faltam ${brlCents(-diferencaCents)}: esse valor sai da parte da sala (saldo da sala ${brlCents(salaCents + diferencaCents)}) até a organização registrar o pagamento.` : '';
      // Mesma regra de Rifa::situacao()
      out('status').textContent = pend < 0 ? 'Corrija as quantidades.' : ok ? 'O lote será encerrado.'
        : diferencaCents < 0 ? 'O lote ficará com pendência até o pagamento do valor que falta.'
        : calc.dataset.segunda === '1' ? 'O lote ficará com pendência até a segunda prestação de contas.' : 'O lote será encerrado e a diferença ficará registrada.';
    };
    calc.addEventListener('input', run);
    $$('[data-fill-esperado]', calc).forEach((b) => b.addEventListener('click', (e) => {
      e.preventDefault();
      const v = +f('qtd_vendida').value || 0, p = +f('qtd_perdida').value || 0;
      const esperado = (v + (cobrar ? p : 0)) * unitCents;
      // Primeira: o esperado inteiro; segunda: só o que falta para chegar ao esperado.
      campoValor.value = moneyInputCents(f('valor_agora') ? Math.max(0, esperado - anterior) : esperado);
      run();
    }));
    $$('[data-fill-devolvidas]', calc).forEach((b) => b.addEventListener('click', (e) => {
      e.preventDefault();
      const v = +f('qtd_vendida').value || 0, p = +f('qtd_perdida').value || 0;
      f('qtd_devolvida').value = Math.max(0, qtd - v - p);
      run();
    }));
    run();
  }

  /* ---------- Total de rifas na entrega ---------- */
  const ent = $('[data-rifa-entrega]');
  if (ent) {
    const run = () => {
      const q = +ent.querySelector('[name=quantidade]').value || 0;
      const unitCents = parseMoneyCents(ent.querySelector('[name=valor_unitario]').value);
      $('[data-out=total]').textContent = brlCents(q * unitCents);
    };
    ent.addEventListener('input', run); run();
  }

  /* ---------- Divisão percentual (soma 100%) ---------- */
  $$('[data-perc-pair]').forEach((a) => {
    const b = $(a.dataset.percPair);
    a.addEventListener('input', () => { const v = Math.min(100, Math.max(0, parseFloat(a.value.replace(',', '.')) || 0)); b.value = (100 - v).toString(); });
    b.addEventListener('input', () => { const v = Math.min(100, Math.max(0, parseFloat(b.value.replace(',', '.')) || 0)); a.value = (100 - v).toString(); });
  });

  /* ---------- Máscaras: telefone (todo input[type=tel]), CPF e CNPJ ---------- */
  const masks = {
    phone: (d) => d.slice(0, 11).replace(/^(\d{2})(\d)/, '($1) $2').replace(/(\d)(\d{4})$/, '$1-$2'),
    cpf: (d) => d.slice(0, 11).replace(/^(\d{3})(\d)/, '$1.$2').replace(/^(\d{3}\.\d{3})(\d)/, '$1.$2').replace(/\.(\d{3})(\d)/, '.$1-$2'),
    cnpj: (d) => d.slice(0, 14).replace(/^(\d{2})(\d)/, '$1.$2').replace(/^(\d{2}\.\d{3})(\d)/, '$1.$2').replace(/\.(\d{3})(\d)/, '.$1/$2').replace(/(\d{4})(\d)/, '$1-$2'),
  };
  const maskOf = (i) => (i.type === 'tel' ? 'phone' : i.dataset.mask);
  $$('input[type=tel]').forEach((i) => { i.maxLength = 15; i.inputMode = 'numeric'; if (!i.placeholder) i.placeholder = '(00) 00000-0000'; });
  document.addEventListener('input', (e) => {
    const i = e.target;
    const m = i.matches && i.matches('input[type=tel], input[data-mask]') ? masks[maskOf(i)] : null;
    if (m) i.value = m(i.value.replace(/\D/g, ''));
  });

  /* ---------- Marcar todas as opções de uma coluna (permissões) ---------- */
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-check-all]');
    if (!b) return;
    e.preventDefault();
    $$(`input[type=radio][value="${b.dataset.checkAll}"]`, b.closest('table')).forEach((r) => { r.checked = true; });
  });

  /* ---------- Scripts de página (vieram das views: a CSP não permite script inline) ---------- */
  // Estoque/novo: total de itens e de unidades do lote.
  const sumItems = $('[data-sum-items]'), sumBox = $('[data-rows]');
  if (sumItems && sumBox) {
    const sum = () => {
      let q = 0, n = 0;
      $$('[data-row]', sumBox).forEach((r) => { const v = +(r.querySelector('[name$="[quantidade]"]').value || 0); if (v > 0) { q += v; n++; } });
      sumItems.textContent = n;
      $('[data-sum-qty]').textContent = q.toLocaleString('pt-BR');
    };
    sumBox.addEventListener('input', sum); sumBox.addEventListener('rowschange', sum); sum();
  }
  // Famílias/form: espelha o nome do responsável na linha "Responsável" dos integrantes (criada se não existir). O servidor garante o mesmo ao salvar.
  const respNome = $('[data-responsavel]'), intBox = $('[data-rows="#tpl-int"]');
  if (respNome && intBox) {
    const linha = () => $$('[data-row]', intBox).find((r) => (r.querySelector('[data-parentesco]').value || '').trim().toLowerCase() === 'responsável');
    respNome.addEventListener('input', () => {
      let r = linha();
      if (!r && respNome.value.trim() === '') return;
      if (!r) {
        intBox.querySelector('[data-add-row]').click();
        const rows = $$('[data-row]', intBox);
        r = rows[rows.length - 1];
        r.querySelector('[data-parentesco]').value = 'Responsável';
        respNome.focus(); // a linha nova puxa o foco; quem digita continua no campo do responsável
      }
      r.querySelector('[name$="[nome]"]').value = respNome.value;
    });
  }
  // Rifas/form: sugere o líder da turma escolhida.
  const selTurma = $('#sel-turma'), inpLider = $('#inp-lider');
  if (selTurma && inpLider) {
    selTurma.addEventListener('change', () => {
      const l = selTurma.selectedOptions[0] && selTurma.selectedOptions[0].dataset.lider;
      if (l && !inpLider.value) inpLider.value = l;
    });
  }
  // Usuários/form: mostra só as turmas permitidas para o perfil escolhido (o servidor valida o mesmo).
  const selTurmaUsu = $('select[name="turma_id"]');
  if (selTurmaUsu && $('option[data-terceiro]', selTurmaUsu)) {
    const sync = () => {
      const p = ($('input[name="perfil"]:checked') || {}).value;
      $$('option[data-terceiro]', selTurmaUsu).forEach((o) => {
        const ok = p === 'turma' ? o.dataset.terceiro === '0' : (p === 'coleta' || p === 'organizador') ? o.dataset.terceiro === '1' : true;
        o.hidden = o.disabled = !ok;
        if (!ok && o.selected) selTurmaUsu.value = '';
      });
    };
    $$('input[name="perfil"]').forEach((r) => r.addEventListener('change', sync));
    sync();
  }
})();
