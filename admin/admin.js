// ONLY COMP · Admin

// ---- Confirmación antes de acciones destructivas ----
document.querySelectorAll('form[data-confirm]').forEach(form => {
  form.addEventListener('submit', e => {
    if (!confirm(form.dataset.confirm)) e.preventDefault();
  });
});

// ---- Editor de publicación ----
const form = document.getElementById('productForm');
if (form) {
  const maxImages = Number(form.dataset.maxImages) || 10;
  const maxBytes = Number(form.dataset.maxBytes) || 10 * 1024 * 1024;
  const gallery = document.getElementById('gallery');
  const input = document.getElementById('images');
  const drop = document.getElementById('dropzone');
  const preview = document.getElementById('newPreview');
  const countEl = document.getElementById('imgCount');
  const saveBtn = document.getElementById('saveBtn');
  let picked = []; // archivos nuevos seleccionados

  const existing = () => [...gallery.querySelectorAll('.gimg')];
  const kept = () => existing().filter(li => !li.querySelector('.del input').checked);

  function refresh() {
    // Marca visual de portada: la primera imagen que no está marcada para borrar.
    existing().forEach(li => li.classList.remove('is-cover'));
    const first = kept()[0];
    if (first) first.classList.add('is-cover');

    const total = kept().length + picked.length;
    countEl.textContent = `${total} / ${maxImages}`;
    countEl.classList.toggle('warn', total > maxImages);
  }

  // Ordenar existentes: ★ portada, ← →
  gallery.addEventListener('click', e => {
    const btn = e.target.closest('[data-move]');
    if (!btn) return;
    const li = btn.closest('.gimg');
    const move = btn.dataset.move;
    if (move === 'first') gallery.prepend(li);
    else if (move === '-1' && li.previousElementSibling) li.previousElementSibling.before(li);
    else if (move === '1' && li.nextElementSibling) li.nextElementSibling.after(li);
    refresh();
  });
  gallery.addEventListener('change', e => {
    if (e.target.matches('.del input')) {
      e.target.closest('.gimg').classList.toggle('is-deleted', e.target.checked);
      refresh();
    }
  });

  // Nuevas imágenes: vista previa, quitar antes de guardar, drag & drop
  function syncInput() {
    const dt = new DataTransfer();
    picked.forEach(f => dt.items.add(f));
    input.files = dt.files;
  }

  function addFiles(list) {
    const rejected = [];
    for (const f of list) {
      if (!/^image\/(jpeg|png|webp)$/.test(f.type)) { rejected.push(`${f.name}: formato no admitido`); continue; }
      if (f.size > maxBytes) { rejected.push(`${f.name}: pesa más de 10 MB`); continue; }
      picked.push(f);
    }
    syncInput();
    renderPreview();
    if (rejected.length) alert('No se agregaron:\n' + rejected.join('\n'));
  }

  function renderPreview() {
    preview.querySelectorAll('img').forEach(img => URL.revokeObjectURL(img.src));
    preview.innerHTML = '';
    picked.forEach((f, i) => {
      const li = document.createElement('li');
      li.className = 'gimg is-new';
      const img = document.createElement('img');
      img.src = URL.createObjectURL(f);
      img.alt = '';
      const tag = document.createElement('span');
      tag.className = 'new-tag';
      tag.textContent = 'Nueva';
      const rm = document.createElement('button');
      rm.type = 'button';
      rm.className = 'rm';
      rm.textContent = 'Quitar';
      rm.addEventListener('click', () => { picked.splice(i, 1); syncInput(); renderPreview(); });
      li.append(img, tag, rm);
      preview.append(li);
    });
    refresh();
  }

  input.addEventListener('change', () => {
    const files = [...input.files];
    addFiles(files);
  });

  ['dragenter', 'dragover'].forEach(ev => drop.addEventListener(ev, e => {
    e.preventDefault();
    drop.classList.add('is-over');
  }));
  ['dragleave', 'drop'].forEach(ev => drop.addEventListener(ev, e => {
    e.preventDefault();
    drop.classList.remove('is-over');
  }));
  drop.addEventListener('drop', e => addFiles(e.dataTransfer.files));

  form.addEventListener('submit', e => {
    if (kept().length + picked.length > maxImages) {
      e.preventDefault();
      alert(`Máximo ${maxImages} imágenes por publicación.`);
      return;
    }
    saveBtn.disabled = true;
    saveBtn.textContent = picked.length ? 'Subiendo imágenes…' : 'Guardando…';
  });

  refresh();
}

// ---- Margen estimado en el editor ----
const priceIn = document.getElementById('price');
const costIn = document.getElementById('cost');
const marginHint = document.getElementById('marginHint');
if (priceIn && costIn && marginHint) {
  const fmt = n => '$' + Math.round(n).toLocaleString('es-AR');
  const update = () => {
    const price = Number(priceIn.value), cost = Number(costIn.value);
    if (!priceIn.value || !costIn.value || price <= 0) { marginHint.textContent = ''; return; }
    const gain = price - cost;
    marginHint.textContent = gain >= 0
      ? `Ganás ${fmt(gain)} por unidad (${Math.round(gain * 100 / price)}%), antes de la comisión de Mercado Pago.`
      : `Ojo: el precio es ${fmt(-gain)} menor que el costo.`;
    marginHint.classList.toggle('warn', gain < 0);
  };
  priceIn.addEventListener('input', update);
  costIn.addEventListener('input', update);
  update();
}

// ---- Venta manual: precio sugerido y total ----
const msForm = document.getElementById('manualSale');
if (msForm) {
  const prod = msForm.querySelector('#ms_product'), qty = msForm.querySelector('#ms_qty');
  const price = msForm.querySelector('#ms_price'), total = msForm.querySelector('#ms_total');
  const recalc = () => { total.textContent = '$' + ((Number(qty.value) || 0) * (Number(price.value) || 0)).toLocaleString('es-AR'); };
  prod.addEventListener('change', () => {
    const opt = prod.selectedOptions[0];
    if (opt && opt.dataset.price) price.value = opt.dataset.price;
    recalc();
  });
  qty.addEventListener('input', recalc);
  price.addEventListener('input', recalc);
}
