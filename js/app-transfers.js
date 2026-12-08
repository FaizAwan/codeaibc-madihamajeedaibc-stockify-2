/* Transfers page: move stock between two warehouses via AJAX. */
(function () {
  const { api, esc, toast, requireRole, markActiveNav } = window.CodeAIBC;
  const form = document.getElementById('transferForm');

  async function fillLookups() {
    const r = await api('stock.php?action=lookups');
    document.getElementById('item_id').innerHTML = r.items.map((i) =>
      `<option value="${i.id}">${esc(i.sku)} - ${esc(i.name)} (total: ${i.stock_qty})</option>`).join('');
    const opts = r.warehouses.map((w) => `<option value="${w.id}">${esc(w.name)}</option>`).join('');
    document.getElementById('from_warehouse_id').innerHTML = opts;
    document.getElementById('to_warehouse_id').innerHTML = opts;
    if (r.warehouses.length > 1) document.getElementById('to_warehouse_id').selectedIndex = 1;
  }

  async function loadRecent() {
    const r = await api('stock.php?action=list&type=transfer');
    document.getElementById('recent').innerHTML = r.movements.length ? r.movements.slice(0, 8).map((m) =>
      `<tr><td>${esc(m.created_at)}</td><td>${esc(m.item_name)}</td><td>${m.quantity}</td><td>${esc(m.warehouse_name)} &rarr; ${esc(m.to_warehouse_name || '')}</td></tr>`
    ).join('') : '<tr><td class="sx-empty">No transfers yet.</td></tr>';
  }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = form.querySelector('button[type="submit"]');
    btn.disabled = true;
    try {
      const body = Object.fromEntries(new FormData(form).entries());
      const r = await api('stock.php?action=transfer', { method: 'POST', body });
      toast(r.message);
      form.reset();
      await fillLookups();
      loadRecent();
    } catch (err) { toast(err.message, 'error'); }
    finally { btn.disabled = false; }
  });

  requireRole(['manager', 'storekeeper']).then(() => {
    markActiveNav();
    fillLookups();
    loadRecent();
  }).catch(() => {});
})();