/* Physical count page: compare counted quantity with system stock and post the difference. */
(function () {
  const { api, esc, toast, requireRole, markActiveNav } = window.CodeAIBC;
  const form = document.getElementById('countForm');
  const select = document.getElementById('item_id');
  const hint = document.getElementById('systemHint');
  let items = [];

  async function fillLookups() {
    const r = await api('stock.php?action=lookups');
    items = r.items;
    select.innerHTML = items.map((i) => `<option value="${i.id}">${esc(i.sku)} - ${esc(i.name)}</option>`).join('');
    showSystem();
  }

  function showSystem() {
    const it = items.find((i) => String(i.id) === select.value);
    hint.textContent = it ? `System stock: ${it.stock_qty} ${it.unit}. Enter what you physically counted.` : '';
  }

  async function loadRecent() {
    const r = await api('stock.php?action=list');
    // Count results are shown from the movement list (adjustments).
    const adj = r.movements.filter((m) => m.type === 'adjustment').slice(0, 8);
    document.getElementById('recent').innerHTML = adj.length ? adj.map((m) =>
      `<tr><td>${esc(m.created_at)}</td><td>${esc(m.item_name)}</td><td>${m.quantity > 0 ? '+' : ''}${m.quantity}</td><td>${esc(m.by_user || '')}</td></tr>`
    ).join('') : '<tr><td class="sx-empty">No count adjustments yet.</td></tr>';
  }

  select.addEventListener('change', showSystem);

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = form.querySelector('button[type="submit"]');
    btn.disabled = true;
    try {
      const body = Object.fromEntries(new FormData(form).entries());
      const r = await api('stock.php?action=count', { method: 'POST', body });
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