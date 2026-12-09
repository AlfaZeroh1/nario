/* Nario Labs CMS: invoice editor (BOQ rows, live totals, client autofill). */
(function () {
  'use strict';
  const form = document.getElementById('invEditor');
  if (!form) return;
  const rowsEl = document.getElementById('boqRows');
  const $ = id => document.getElementById(id);
  const decimalsByCur = JSON.parse(form.dataset.currencies || '{}');
  const clients = JSON.parse(form.dataset.clients || '{}');
  const numbers = JSON.parse(form.dataset.numbers || '{}');

  const dp = () => decimalsByCur[$('currency').value] ?? 2;
  const round = (n, d) => { const f = Math.pow(10, d); return Math.round((n + Number.EPSILON) * f) / f; };
  const fmt = n => n.toLocaleString('en-US', { minimumFractionDigits: dp(), maximumFractionDigits: dp() });
  const num = v => { const n = parseFloat(String(v).replace(/,/g, '')); return isFinite(n) ? n : 0; };
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

  /* ---------- Rows ---------- */
  function rowHtml(r) {
    if (r.kind === 'section') {
      return `<div class="boq-row sec" data-kind="section" draggable="true">
        <span class="grip" title="Drag to reorder">⋮⋮</span>
        <div class="boq-desc span4"><input class="f-desc" placeholder="Section heading, e.g. Phase 1: Design" value="${esc(r.description)}" maxlength="255"></div>
        <span class="boq-amt r" data-sec-total></span>
        <button type="button" class="x" title="Remove">×</button></div>`;
    }
    return `<div class="boq-row" data-kind="item" draggable="true">
      <span class="grip" title="Drag to reorder">⋮⋮</span>
      <div class="boq-desc">
        <input class="f-desc" placeholder="Item or service" value="${esc(r.description)}" maxlength="255">
        <textarea class="f-details" rows="1" placeholder="Details (optional)">${esc(r.details)}</textarea>
      </div>
      <input class="f-unit" placeholder="pcs, hrs…" value="${esc(r.unit)}" maxlength="30" list="unitList">
      <input class="f-qty" type="number" step="any" value="${esc(r.qty ?? 1)}">
      <input class="f-rate" type="number" step="any" value="${esc(r.rate ?? 0)}">
      <span class="boq-amt r">0.00</span>
      <button type="button" class="x" title="Remove">×</button></div>`;
  }
  function addRow(r, after) {
    const tpl = document.createElement('template');
    tpl.innerHTML = rowHtml(r).trim();
    const el = tpl.content.firstChild;
    after ? after.after(el) : rowsEl.appendChild(el);
    autosize(el.querySelector('.f-details'));
    return el;
  }
  function autosize(t) { if (!t) return; t.style.height = 'auto'; t.style.height = t.scrollHeight + 'px'; }

  const initial = JSON.parse($('boqData').textContent || '[]');
  (initial.length ? initial : [{ kind: 'item', qty: 1, rate: 0 }]).forEach(r => addRow(r));
  if (!document.getElementById('unitList')) {
    const dl = document.createElement('datalist'); dl.id = 'unitList';
    ['pcs', 'hrs', 'days', 'months', 'lot', 'pages', 'users', 'licence', 'sessions'].forEach(u => { const o = document.createElement('option'); o.value = u; dl.appendChild(o); });
    form.appendChild(dl);
  }

  form.querySelectorAll('[data-add]').forEach(b => b.addEventListener('click', () => {
    const el = addRow({ kind: b.dataset.add, qty: 1, rate: 0 });
    el.querySelector('.f-desc').focus();
    recalc();
  }));
  rowsEl.addEventListener('click', e => {
    const x = e.target.closest('.x');
    if (!x) return;
    x.closest('.boq-row').remove();
    if (!rowsEl.querySelector('.boq-row[data-kind=item]')) addRow({ kind: 'item', qty: 1, rate: 0 });
    recalc();
  });
  rowsEl.addEventListener('input', e => { if (e.target.matches('.f-details')) autosize(e.target); recalc(); });
  /* Enter in the last rate field adds a new line. */
  rowsEl.addEventListener('keydown', e => {
    if (e.key !== 'Enter' || !e.target.matches('.f-rate, .f-qty, .f-unit, .f-desc')) return;
    e.preventDefault();
    const row = e.target.closest('.boq-row');
    const el = addRow({ kind: 'item', qty: 1, rate: 0 }, row);
    el.querySelector('.f-desc').focus();
    recalc();
  });

  /* Drag to reorder (only from the grip, so text can still be selected). */
  let dragging = null, armed = false;
  rowsEl.addEventListener('pointerdown', e => { armed = !!e.target.closest('.grip'); });
  rowsEl.addEventListener('dragstart', e => {
    if (!armed) { e.preventDefault(); return; }
    dragging = e.target.closest('.boq-row'); dragging.classList.add('dragging');
    e.dataTransfer.effectAllowed = 'move';
  });
  rowsEl.addEventListener('dragend', () => { dragging?.classList.remove('dragging'); dragging = null; armed = false; recalc(); });
  rowsEl.addEventListener('dragover', e => {
    if (!dragging) return;
    e.preventDefault();
    const row = e.target.closest('.boq-row');
    if (!row || row === dragging) return;
    const r = row.getBoundingClientRect();
    rowsEl.insertBefore(dragging, e.clientY > r.top + r.height / 2 ? row.nextSibling : row);
  });

  /* ---------- Totals (the server recomputes on save) ---------- */
  function collect() {
    return [...rowsEl.querySelectorAll('.boq-row')].map(el => el.dataset.kind === 'section'
      ? { kind: 'section', description: el.querySelector('.f-desc').value.trim(), details: '' }
      : {
          kind: 'item',
          description: el.querySelector('.f-desc').value.trim(),
          details: el.querySelector('.f-details').value.trim(),
          unit: el.querySelector('.f-unit').value.trim(),
          qty: num(el.querySelector('.f-qty').value),
          rate: num(el.querySelector('.f-rate').value),
        });
  }
  function recalc() {
    const d = dp();
    let sub = 0, secEl = null, secSum = 0;
    const closeSec = () => { if (secEl) secEl.textContent = secSum ? fmt(secSum) : ''; };
    rowsEl.querySelectorAll('.boq-row').forEach(el => {
      if (el.dataset.kind === 'section') { closeSec(); secEl = el.querySelector('[data-sec-total]'); secSum = 0; return; }
      const amt = round(num(el.querySelector('.f-qty').value) * num(el.querySelector('.f-rate').value), d);
      el.querySelector('.boq-amt').textContent = fmt(amt);
      sub += amt; secSum += amt;
    });
    closeSec();
    sub = round(sub, d);
    const type = $('discType').value, dv = Math.max(0, num($('discValue').value));
    const disc = type === 'percent' ? round(sub * Math.min(dv, 100) / 100, d) : type === 'amount' ? round(Math.min(dv, sub), d) : 0;
    const rate = Math.max(0, num($('taxRate').value));
    const tax = round((sub - disc) * rate / 100, d);
    const total = round(sub - disc + tax, d);
    const paid = Math.max(0, num($('amountPaid').value));
    const cur = $('currency').value + ' ';
    $('sSub').textContent = fmt(sub);
    $('sDisc').textContent = '−' + fmt(disc);
    $('sDiscRow').hidden = !disc;
    $('sTax').textContent = fmt(tax);
    $('sTaxRow').hidden = !rate;
    $('sTaxRow').querySelector('dt').textContent = (form.tax_label.value || 'Tax') + ' (' + rate + '%)';
    $('sTotal').textContent = cur + fmt(total);
    $('sBal').textContent = cur + fmt(round(total - paid, d));
    $('sBalRow').hidden = !paid;
    $('discValue').disabled = type === 'none';
  }
  ['discType', 'discValue', 'taxRate', 'amountPaid', 'currency'].forEach(id => $(id).addEventListener('input', recalc));
  form.tax_label.addEventListener('input', recalc);

  /* ---------- Document type: label + auto number for new invoices ---------- */
  const numberEl = $('invNumber');
  const typeEl = $('docType');
  let lastAuto = numberEl.value;
  function typeChanged() {
    $('dueLabel').textContent = typeEl.value === 'quotation' ? 'Valid until' : 'Due date';
    const next = numbers[typeEl.value];
    if (next && numberEl.value === lastAuto) { numberEl.value = next; lastAuto = next; }
  }
  typeEl.addEventListener('change', typeChanged);
  typeChanged();

  /* ---------- Client autofill ---------- */
  $('clientCompany').addEventListener('change', e => {
    const c = clients[e.target.value];
    if (!c) return;
    ['client_name', 'client_email', 'client_phone', 'client_address', 'client_tax_id'].forEach(k => {
      if (c[k] && !form[k].value.trim()) form[k].value = c[k];
    });
    if (c.client_company) form.client_company.value = c.client_company;
  });

  /* ---------- Submit ---------- */
  let dirty = false;
  form.addEventListener('input', () => { dirty = true; });
  window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
  form.addEventListener('submit', e => {
    const rows = collect().filter(r => r.description || r.details);
    if (!rows.some(r => r.kind === 'item')) {
      e.preventDefault();
      alert('Add at least one line item to the bill of quantities.');
      return;
    }
    const missing = rows.find(r => !r.description);
    if (missing) {
      e.preventDefault();
      alert('Every line needs a description.');
      return;
    }
    $('itemsJson').value = JSON.stringify(rows);
    dirty = false;
  });

  recalc();
})();
