// ONLY COMP · Admin · Gráficos del resumen (sin librerías)
(() => {
  const SVG = 'http://www.w3.org/2000/svg';
  const money = n => (n < 0 ? '−$' : '$') + Math.round(Math.abs(n)).toLocaleString('es-AR');
  const compact = new Intl.NumberFormat('es-AR', { notation: 'compact', maximumFractionDigits: 1 });
  const moneyShort = n => '$' + compact.format(n);
  const readJSON = id => { const el = document.getElementById(id); return el ? JSON.parse(el.textContent) : null; };
  const el = (tag, attrs = {}, ns) => {
    const n = ns ? document.createElementNS(SVG, tag) : document.createElement(tag);
    for (const [k, v] of Object.entries(attrs)) n.setAttribute(k, v);
    return n;
  };
  const text = (tag, str, attrs) => { const n = el(tag, attrs); n.textContent = str; return n; };

  // ---------- Tooltip compartido ----------
  const tip = document.getElementById('vizTip');
  function showTip(rows, title, anchor) {
    tip.replaceChildren();
    tip.append(text('div', title, { class: 'tip-title' }));
    for (const r of rows) {
      const row = el('div', { class: 'tip-row' + (r.strong ? ' strong' : '') });
      const key = el('i', { class: 'tip-key' + (r.slot ? ' s' + r.slot : ' none') });
      row.append(key, text('span', r.value, { class: 'tip-v' }), text('span', r.label, { class: 'tip-l' }));
      tip.append(row);
    }
    tip.hidden = false;
    const a = anchor.getBoundingClientRect();
    const t = tip.getBoundingClientRect();
    let x = a.left + a.width / 2 - t.width / 2;
    x = Math.max(8, Math.min(x, window.innerWidth - t.width - 8));
    let y = a.top - t.height - 10;
    if (y < 8) y = a.bottom + 10;
    tip.style.left = x + window.scrollX + 'px';
    tip.style.top = y + window.scrollY + 'px';
  }
  const hideTip = () => { tip.hidden = true; };

  // ---------- Barras horizontales ordenadas (categorías) ----------
  function ranked(container, data) {
    const max = Math.max(...data.map(d => d.value), 1);
    const total = data.reduce((s, d) => s + d.value, 0);
    container.replaceChildren();
    for (const d of data) {
      const row = el('div', { class: 'rk-row' });
      const track = el('div', { class: 'rk-track' });
      const bar = el('div', { class: 'rk-bar' });
      bar.style.width = Math.max(1, (d.value / max) * 100) + '%';
      track.append(bar);
      row.append(
        text('span', d.name, { class: 'rk-name' }),
        track,
        text('span', money(d.value) + ' · ' + Math.round(d.value * 100 / total) + '%', { class: 'rk-val' })
      );
      container.append(row);
    }
  }

  // ---------- Barra segmentada fina + lista (medios de pago) ----------
  const METHOD_SLOT = { tarjeta: 1, cuenta: 2, efectivo: 3, otros: 4 }; // el color sigue al medio, no al orden
  function split(container, data) {
    const total = data.reduce((s, d) => s + d.value, 0);
    container.replaceChildren();
    const bar = el('div', { class: 'seg', role: 'img', 'aria-label': data.map(d => `${d.name}: ${Math.round(d.value * 100 / total)}%`).join(', ') });
    const list = el('ul', { class: 'seg-list' });
    for (const d of data) {
      const share = d.value / total;
      const part = el('div', { class: 'seg-part s' + METHOD_SLOT[d.key] });
      part.style.flexGrow = share;
      bar.append(part);
      const li = el('li');
      li.append(el('i', { class: 'sw s' + METHOD_SLOT[d.key] }), text('span', d.name, { class: 'seg-name' }),
        text('span', money(d.value), { class: 'seg-v' }), text('span', Math.round(share * 100) + '%', { class: 'seg-p' }));
      list.append(li);
    }
    container.append(bar, list);
  }

  // ---------- Columnas apiladas por mes ----------
  // Abajo la ganancia (lo importante, apoyada en la base); arriba costo y comisiones. Altura total = lo vendido.
  const SERIES = [
    { key: 'profit', label: 'Ganancia', slot: 1 },
    { key: 'cost', label: 'Costo de mercadería', slot: 2 },
    { key: 'fees', label: 'Comisiones MP', slot: 3 },
  ];
  function niceStep(raw) {
    const p = Math.pow(10, Math.floor(Math.log10(raw)));
    for (const m of [1, 2, 2.5, 5, 10]) if (raw <= m * p) return m * p;
    return 10 * p;
  }
  function topRounded(x, y, w, h, r) {
    r = Math.min(r, h, w / 2);
    return `M${x},${y + h}V${y + r}Q${x},${y} ${x + r},${y}H${x + w - r}Q${x + w},${y} ${x + w},${y + r}V${y + h}Z`;
  }
  function columns(container, data) {
    const W = Math.max(320, container.clientWidth);
    const plotH = 220, axisH = 28, padL = 56, padR = 8, padT = 22;
    const H = padT + plotH + axisH;
    const maxV = Math.max(...data.map(d => Math.max(d.revenue, d.profit)), 1);
    const step = niceStep(maxV / 4);
    const top = Math.ceil(maxV / step) * step;
    const y = v => padT + plotH - (v / top) * plotH;
    const band = (W - padL - padR) / data.length;
    const barW = Math.min(24, band * 0.62);

    const svg = el('svg', { viewBox: `0 0 ${W} ${H}`, width: W, height: H, class: 'col-svg' }, true);
    // grilla + eje Y
    for (let v = 0; v <= top + 1e-6; v += step) {
      svg.append(el('line', { x1: padL, x2: W - padR, y1: y(v), y2: y(v), class: v === 0 ? 'axis' : 'grid' }, true));
      const t = el('text', { x: padL - 8, y: y(v) + 4, class: 'tick', 'text-anchor': 'end' }, true);
      t.textContent = v === 0 ? '$0' : moneyShort(v);
      svg.append(t);
    }
    const lastWithSales = data.reduce((acc, d, i) => (d.revenue > 0 ? i : acc), -1);
    const groups = [];
    data.forEach((d, i) => {
      const cx = padL + band * i + band / 2;
      const g = el('g', { class: 'col' }, true);
      // segmentos de abajo hacia arriba, con 2px de aire entre ellos
      const parts = SERIES.map(s => ({ ...s, v: Math.max(0, d[s.key]) })).filter(s => s.v > 0);
      let acc = 0;
      parts.forEach((s, k) => {
        const y0 = y(acc), y1 = y(acc + s.v);
        acc += s.v;
        const isTop = k === parts.length - 1;
        const h = Math.max(0, y0 - y1 - (isTop ? 0 : 2));
        if (h <= 0) return;
        const attrs = { class: 'seg-fill s' + s.slot };
        if (isTop) g.append(el('path', { ...attrs, d: topRounded(cx - barW / 2, y1, barW, h, 4) }, true));
        else g.append(el('rect', { ...attrs, x: cx - barW / 2, y: y1 + 2, width: barW, height: h }, true));
      });
      // etiqueta del mes
      const lbl = el('text', { x: cx, y: padT + plotH + 18, class: 'tick', 'text-anchor': 'middle' }, true);
      lbl.textContent = d.label;
      svg.append(lbl);
      // valor solo en el último mes con ventas (etiquetado selectivo)
      if (i === lastWithSales) {
        const v = el('text', { x: cx, y: y(Math.max(d.revenue, d.profit)) - 7, class: 'cap', 'text-anchor': 'middle' }, true);
        v.textContent = moneyShort(d.revenue);
        g.append(v);
      }
      // área de hover/foco: toda la franja del mes
      const hit = el('rect', { x: padL + band * i, y: padT, width: band, height: plotH, class: 'hit', tabindex: 0,
        'aria-label': `${d.long}: vendiste ${money(d.revenue)}, ganancia ${money(d.profit)}, costo ${money(d.cost)}, comisiones ${money(d.fees)}` }, true);
      const on = () => {
        groups.forEach(o => o.classList.toggle('dim', o !== g));
        showTip([
          { value: money(d.revenue), label: 'Vendiste', strong: true },
          ...SERIES.map(s => ({ value: money(d[s.key]), label: s.label, slot: s.slot })),
        ], d.long, hit);
      };
      const off = () => { groups.forEach(o => o.classList.remove('dim')); hideTip(); };
      hit.addEventListener('pointerenter', on);
      hit.addEventListener('pointerleave', off);
      hit.addEventListener('focus', on);
      hit.addEventListener('blur', off);
      groups.push(g);
      svg.append(g, hit);
    });
    container.replaceChildren(svg);
  }

  // ---------- Montaje ----------
  const cat = readJSON('catData'), method = readJSON('methodData'), month = readJSON('monthData');
  const catEl = document.getElementById('catChart'), methodEl = document.getElementById('methodChart'), monthEl = document.getElementById('monthChart');
  if (cat && catEl) ranked(catEl, cat);
  if (method && methodEl) split(methodEl, method);
  if (month && monthEl) {
    columns(monthEl, month);
    let w = monthEl.clientWidth;
    new ResizeObserver(() => { if (monthEl.clientWidth !== w) { w = monthEl.clientWidth; columns(monthEl, month); } }).observe(monthEl);
  }
  window.addEventListener('scroll', hideTip, { passive: true });
})();

// ---------- Calculadora de precio ----------
(() => {
  const f = document.getElementById('priceCalc');
  if (!f) return;
  const $ = id => document.getElementById(id);
  const money = n => (n < 0 ? '−$' : '$') + Math.round(Math.abs(n)).toLocaleString('es-AR');
  const KEY = 'mv-calc-v2'; // clave nueva: la versión anterior guardaba porcentajes
  try { // recordar lo último que usaste (menos la comisión, que se actualiza con tus ventas reales)
    localStorage.removeItem('mv-calc');
    const s = JSON.parse(localStorage.getItem(KEY) || '{}');
    if (s.cost) $('c_cost').value = s.cost;
    if (s.gain) $('c_gain').value = s.gain;
  } catch (e) {}

  // Botones rápidos: completan la ganancia en pesos como % del costo
  f.querySelectorAll('[data-pct]').forEach(b => b.addEventListener('click', () => {
    const cost = Number($('c_cost').value) || 0;
    $('c_gain').value = Math.round(cost * Number(b.dataset.pct) / 100);
    calc();
  }));

  function calc() {
    const cost = Math.max(0, Number($('c_cost').value) || 0);
    const gain = Math.max(0, Number($('c_gain').value) || 0);
    const rate = (Number($('c_fee').value) || 0) / 100;
    const out = ['c_price', 'c_r_price', 'c_r_fee', 'c_r_cost', 'c_r_gain'];
    if (rate >= 1 || cost <= 0) {
      out.forEach(id => { $(id).textContent = '—'; });
      $('c_gain_hint').textContent = '';
      $('c_note').textContent = cost <= 0 ? 'Ingresá cuánto te costó el producto.' : 'La comisión tiene que ser menor a 100%.';
      return;
    }
    const exact = (cost + gain) / (1 - rate);
    const price = Math.ceil(exact / 100) * 100; // redondeado hacia arriba a la centena
    const fee = price * rate;
    const left = price - fee - cost;
    $('c_price').textContent = money(price);
    $('c_r_price').textContent = money(price);
    $('c_r_fee').textContent = '−' + money(fee);
    $('c_r_cost').textContent = '−' + money(cost);
    $('c_r_gain').textContent = money(left);
    $('c_gain_hint').textContent = gain > 0
      ? `Es el ${Math.round(gain * 100 / cost)}% de lo que te costó.`
      : 'Con $0 de ganancia, el precio solo cubre tu costo y la comisión.';
    $('c_note').textContent = Math.round(left) === Math.round(gain)
      ? ''
      : `El precio se redondea a la centena para arriba, por eso te queda ${money(left)} en vez de ${money(gain)} justos.`;
    try { localStorage.setItem(KEY, JSON.stringify({ cost: $('c_cost').value, gain: $('c_gain').value })); } catch (e) {}
  }
  f.addEventListener('input', calc);
  f.addEventListener('change', calc);
  calc();
})();
