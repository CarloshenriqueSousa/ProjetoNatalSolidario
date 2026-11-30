/**
 * Natal Solidário — Gráficos em SVG puro (sem bibliotecas).
 * Uso: <div class="chart" data-chart="bar|line|donut|hbar|spark" data-format="int|money" data-config='{...}'></div>
 */
(function () {
  'use strict';
  const NS = 'http://www.w3.org/2000/svg';
  const css = (v) => getComputedStyle(document.documentElement).getPropertyValue(v).trim();
  const palette = () => [1, 2, 3, 4, 5, 6].map((i) => css('--chart-' + i));

  // Nomes vêm do banco: escapa antes de usar em innerHTML
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
  const pc = (v) => Number(v).toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + '%';
  const fmt = (v, f) => {
    if (f === 'money') return (v < 0 ? '-' : '') + 'R$ ' + Math.abs(Number(v)).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    if (f === 'pct') return Number(v).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + '%';
    return Number(v).toLocaleString('pt-BR', { maximumFractionDigits: 1 });
  };
  const short = (v, f) => {
    const a = Math.abs(v);
    const pre = f === 'money' ? 'R$ ' : '';
    if (a >= 1e6) return pre + (v / 1e6).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + 'M';
    if (a >= 1e3) return pre + (v / 1e3).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + 'k';
    return pre + Math.round(v).toLocaleString('pt-BR');
  };
  const el = (tag, attrs, parent) => {
    const n = document.createElementNS(NS, tag);
    for (const k in attrs) n.setAttribute(k, attrs[k]);
    if (parent) parent.appendChild(n);
    return n;
  };
  const niceMax = (m) => {
    if (m <= 0) return 4;
    const p = Math.pow(10, Math.floor(Math.log10(m)));
    const n = m / p;
    return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 2.5 ? 2.5 : n <= 5 ? 5 : 10) * p;
  };

  const tip = () => document.getElementById('chart-tip');
  const showTip = (e, html) => {
    const t = tip(); if (!t) return;
    t.innerHTML = html; t.style.opacity = 1;
    const x = Math.min(e.clientX + 14, window.innerWidth - t.offsetWidth - 8);
    t.style.left = Math.max(8, x) + 'px'; t.style.top = Math.max(8, e.clientY - t.offsetHeight - 10) + 'px';
  };
  const hideTip = () => { const t = tip(); if (t) t.style.opacity = 0; };

  function axes(svg, W, H, pad, max, f, labels) {
    const steps = 4;
    for (let i = 0; i <= steps; i++) {
      const y = pad.t + (H - pad.t - pad.b) * (1 - i / steps);
      el('line', { x1: pad.l, x2: W - pad.r, y1: y, y2: y, class: 'grid-line' }, svg);
      const t = el('text', { x: pad.l - 8, y: y + 4, 'text-anchor': 'end' }, svg);
      t.textContent = short(max * i / steps, f);
    }
    const n = labels.length;
    const every = Math.ceil(n / Math.max(1, Math.floor((W - pad.l - pad.r) / 56)));
    labels.forEach((lb, i) => {
      if (i % every !== 0) return;
      const x = pad.l + (W - pad.l - pad.r) * (i + 0.5) / n;
      const t = el('text', { x, y: H - pad.b + 18, 'text-anchor': 'middle' }, svg);
      t.textContent = lb.length > 12 ? lb.slice(0, 11) + '…' : lb;
    });
  }

  function bar(node, cfg, f) {
    const W = node.clientWidth || 600, H = +node.dataset.height || 260;
    const pad = { t: 10, r: 8, b: 28, l: 52 };
    const series = cfg.series, labels = cfg.labels, pal = palette();
    const stacked = !!cfg.stacked;
    let max = 0;
    labels.forEach((_, i) => {
      if (stacked) max = Math.max(max, series.reduce((s, se) => s + (+se.values[i] || 0), 0));
      else series.forEach((se) => (max = Math.max(max, +se.values[i] || 0)));
    });
    max = niceMax(max);
    const svg = el('svg', { viewBox: `0 0 ${W} ${H}`, role: 'img' });
    axes(svg, W, H, pad, max, f, labels);
    const cw = (W - pad.l - pad.r) / labels.length;
    const gw = Math.min(cw * 0.7, stacked ? 46 : 22 * series.length + 8);
    const bw = stacked ? gw : gw / series.length;
    const ih = H - pad.t - pad.b;
    labels.forEach((lb, i) => {
      let acc = 0;
      series.forEach((se, s) => {
        const v = +se.values[i] || 0;
        const h = ih * v / max;
        const x = pad.l + cw * i + (cw - gw) / 2 + (stacked ? 0 : bw * s);
        const y = pad.t + ih - h - (stacked ? ih * acc / max : 0);
        const r = el('rect', { x: x + (stacked ? 0 : 1), y, width: Math.max(1, bw - (stacked ? 0 : 2)), height: Math.max(0, h), rx: stacked ? 2 : 4, fill: se.color || pal[s % pal.length], class: 'bar' }, svg);
        r.addEventListener('mousemove', (e) => showTip(e, `<b>${esc(lb)}</b><br>${esc(se.name)}: ${fmt(v, f)}`));
        r.addEventListener('mouseleave', hideTip);
        acc += v;
      });
    });
    node.innerHTML = ''; node.appendChild(svg);
  }

  function line(node, cfg, f) {
    const W = node.clientWidth || 600, H = +node.dataset.height || 260;
    const pad = { t: 10, r: 10, b: 28, l: 52 };
    const series = cfg.series, labels = cfg.labels, pal = palette();
    let max = 0;
    series.forEach((se) => se.values.forEach((v) => (max = Math.max(max, +v || 0))));
    max = niceMax(max);
    const svg = el('svg', { viewBox: `0 0 ${W} ${H}`, role: 'img' });
    axes(svg, W, H, pad, max, f, labels);
    const n = labels.length, ih = H - pad.t - pad.b, iw = W - pad.l - pad.r;
    const X = (i) => pad.l + iw * (i + 0.5) / n;
    const Y = (v) => pad.t + ih * (1 - v / max);
    const defs = el('defs', {}, svg);
    series.forEach((se, s) => {
      const color = se.color || pal[s % pal.length];
      const gid = 'g' + Math.random().toString(36).slice(2);
      const lg = el('linearGradient', { id: gid, x1: 0, x2: 0, y1: 0, y2: 1 }, defs);
      el('stop', { offset: '0%', 'stop-color': color, 'stop-opacity': 0.22 }, lg);
      el('stop', { offset: '100%', 'stop-color': color, 'stop-opacity': 0 }, lg);
      const pts = se.values.map((v, i) => [X(i), Y(+v || 0)]);
      let d = '';
      pts.forEach((p, i) => {
        if (i === 0) d += `M${p[0]},${p[1]}`;
        else { const pr = pts[i - 1]; const cx = (pr[0] + p[0]) / 2; d += ` C${cx},${pr[1]} ${cx},${p[1]} ${p[0]},${p[1]}`; }
      });
      if (cfg.area !== false) el('path', { d: d + ` L${pts[pts.length - 1][0]},${pad.t + ih} L${pts[0][0]},${pad.t + ih} Z`, fill: `url(#${gid})` }, svg);
      el('path', { d, fill: 'none', stroke: color, 'stroke-width': 2.5, 'stroke-linecap': 'round' }, svg);
      pts.forEach((p, i) => {
        const c = el('circle', { cx: p[0], cy: p[1], r: 3.5, fill: css('--surface'), stroke: color, 'stroke-width': 2 }, svg);
        const hit = el('rect', { x: p[0] - iw / n / 2, y: pad.t, width: iw / n, height: ih, fill: 'transparent' }, svg);
        hit.addEventListener('mousemove', (e) => { c.setAttribute('r', 5.5); showTip(e, `<b>${esc(labels[i])}</b><br>` + series.map((ss) => `${esc(ss.name)}: ${fmt(ss.values[i], f)}`).join('<br>')); });
        hit.addEventListener('mouseleave', () => { c.setAttribute('r', 3.5); hideTip(); });
      });
    });
    node.innerHTML = ''; node.appendChild(svg);
  }

  function donut(node, cfg, f) {
    const items = cfg.items.filter((i) => +i.value > 0);
    const total = items.reduce((s, i) => s + +i.value, 0);
    const pal = palette();
    const size = 170, r = 70, sw = 22, C = 2 * Math.PI * r;
    const wrap = document.createElement('div'); wrap.className = 'donut-wrap';
    const svg = el('svg', { viewBox: `0 0 ${size} ${size}`, width: size, height: size });
    el('circle', { cx: size / 2, cy: size / 2, r, fill: 'none', stroke: css('--surface-3'), 'stroke-width': sw }, svg);
    let off = 0;
    items.forEach((it, i) => {
      const len = C * (+it.value / total);
      const c = el('circle', {
        cx: size / 2, cy: size / 2, r, fill: 'none', stroke: it.color || pal[i % pal.length], 'stroke-width': sw,
        'stroke-dasharray': `${Math.max(0, len - 2)} ${C}`, 'stroke-dashoffset': -off, transform: `rotate(-90 ${size / 2} ${size / 2})`, class: 'bar',
      }, svg);
      c.addEventListener('mousemove', (e) => showTip(e, `<b>${esc(it.label)}</b><br>${fmt(it.value, f)} · ${pc(it.value / total * 100)}`));
      c.addEventListener('mouseleave', hideTip);
      off += len;
    });
    const t1 = el('text', { x: size / 2, y: size / 2 + 2, 'text-anchor': 'middle', class: 'donut-center' }, svg);
    t1.textContent = short(total, f);
    const t2 = el('text', { x: size / 2, y: size / 2 + 20, 'text-anchor': 'middle' }, svg);
    t2.textContent = cfg.centerLabel || 'total';
    const lg = document.createElement('div'); lg.className = 'donut-legend';
    cfg.items.forEach((it, i) => {
      const p = pc(total ? +it.value / total * 100 : 0);
      lg.insertAdjacentHTML('beforeend', `<div class="dl-row"><i class="dot" style="background:${it.color || pal[i % pal.length]}"></i><span title="${esc(it.label)}">${esc(it.label)}</span><b>${fmt(it.value, f)}</b><span class="muted xs dl-pct">${p}</span></div>`);
    });
    wrap.appendChild(svg); wrap.appendChild(lg);
    node.innerHTML = '';
    if (!total) { node.innerHTML = '<div class="empty small">Sem dados para exibir ainda.</div>'; return; }
    node.appendChild(wrap);
  }

  function hbar(node, cfg, f) {
    const items = cfg.items, pal = palette();
    const max = Math.max(1, ...items.map((i) => +i.value || 0));
    node.innerHTML = items.length ? items.map((it, i) => `
      <div style="margin-bottom:12px">
        <div class="row-between small"><span class="strong">${esc(it.label)}</span><span class="text-2">${fmt(it.value, f)}${it.extra ? ' <span class="muted">· ' + esc(it.extra) + '</span>' : ''}</span></div>
        <div class="progress mt-1"><span style="width:${(+it.value / max * 100).toFixed(1)}%;background:${it.color || pal[i % pal.length]}"></span></div>
      </div>`).join('') : '<div class="empty small">Sem dados para exibir ainda.</div>';
  }

  function spark(node, cfg) {
    const v = cfg.values, W = 120, H = 42, max = Math.max(1, ...v), n = v.length;
    const color = cfg.color || css('--primary');
    const pts = v.map((x, i) => [i * W / Math.max(1, n - 1), H - 4 - (H - 8) * x / max]);
    const svg = el('svg', { viewBox: `0 0 ${W} ${H}`, preserveAspectRatio: 'none', class: 'kpi-spark' });
    const gid = 's' + Math.random().toString(36).slice(2);
    const lg = el('linearGradient', { id: gid, x1: 0, x2: 0, y1: 0, y2: 1 }, el('defs', {}, svg));
    el('stop', { offset: '0%', 'stop-color': color, 'stop-opacity': 0.25 }, lg);
    el('stop', { offset: '100%', 'stop-color': color, 'stop-opacity': 0 }, lg);
    const d = pts.map((p, i) => (i ? 'L' : 'M') + p[0] + ',' + p[1]).join(' ');
    el('path', { d: d + ` L${W},${H} L0,${H} Z`, fill: `url(#${gid})` }, svg);
    el('path', { d, fill: 'none', stroke: color, 'stroke-width': 2 }, svg);
    node.replaceWith(svg);
  }

  function render(root) {
    (root || document).querySelectorAll('[data-chart]').forEach((node) => {
      let cfg;
      try { cfg = JSON.parse(node.dataset.config); } catch (e) { return; }
      const f = node.dataset.format || 'int';
      ({ bar, line, donut, hbar, spark })[node.dataset.chart]?.(node, cfg, f);
    });
  }

  window.NSCharts = { render };
  document.addEventListener('DOMContentLoaded', () => render());
  let rt;
  window.addEventListener('resize', () => { clearTimeout(rt); rt = setTimeout(() => document.querySelectorAll('[data-chart]:not([data-chart=spark]):not([data-chart=donut]):not([data-chart=hbar])').forEach((n) => render(n.parentNode)), 200); });
  document.addEventListener('themechange', () => render());
})();
