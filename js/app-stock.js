/* Stock In and Stock Out pages: AJAX form submit + recent movements. */
(function () {
  const { api, esc, toast, requireRole, markActiveNav } = window.CodeAIBC;
  const form = document.getElementById('stockForm');
  const type = form.dataset.type; // "in" or "out"

  async function fillLookups() {
    const r = await api('stock.php?action=lookups');
    const itemSel = document.getElementById('item_id');
    const whSel = document.getElementById('warehouse_id');
    itemSel.innerHTML = r.items.map((i) =>
      `<option value="${i.id}">${esc(i.sku)} - ${esc(i.name)} (on hand: ${i.stock_qty} ${esc(i.unit)})</option>`).join('');
    whSel.innerHTML = r.warehouses.map((w) => `<option value="${w.id}">${esc(w.name)}</option>`).join('');
    if (!r.items.length) toast('Add items first (Manager > Items).', 'error');
  }

  async function loadRecent() {
    const r = await api('stock.php?action=list&type=' + type);
    const body = document.getElementById('recent');
    body.innerHTML = r.movements.length ? r.movements.slice(0, 8).map((m) =>
      `<tr><td>${esc(m.created_at)}</td><td>${esc(m.item_name)}</td><td>${m.quantity}</td><td>${esc(m.warehouse_name)}</td><td>${esc(m.note || '')}</td></tr>`
    ).join('') : '<tr><td class="sx-empty">No movements yet.</td></tr>';
  }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = form.querySelector('button[type="submit"]');
    btn.disabled = true;
    try {
      const body = Object.fromEntries(new FormData(form).entries());
      const r = await api('stock.php?action=' + type, { method: 'POST', body });
      toast(r.message);
      form.reset();
      await fillLookups();
      loadRecent();
    } catch (err) {
      toast(err.message, 'error');
    } finally { btn.disabled = false; }
  });

  requireRole(['manager', 'storekeeper']).then(() => {
    markActiveNav();
    fillLookups();
    loadRecent();
  }).catch(() => {});
})();