/* Low-stock alerts: items at or below reorder level, refreshed via AJAX. */
(function () {
  const { api, esc, requireRole, markActiveNav } = window.CodeAIBC;

  async function load() {
    const r = await api('stock.php?action=alerts');
    const rows = document.getElementById('rows');
    rows.innerHTML = r.alerts.length ? r.alerts.map((i) => `<tr>
      <td>${esc(i.sku)}</td><td>${esc(i.name)}</td>
      <td>${i.stock_qty} ${esc(i.unit)}</td><td>${i.reorder_level}</td>
      <td>${Number(i.stock_qty) === 0
        ? '<span class="sx-badge sx-badge-danger">Out of stock</span>'
        : '<span class="sx-badge sx-badge-warn">Low</span>'}</td></tr>`).join('')
      : '<tr><td colspan="5" class="sx-empty">All items are above reorder level.</td></tr>';
  }

  requireRole(['manager', 'storekeeper']).then(() => { markActiveNav(); load(); setInterval(load, 30000); }).catch(() => {});
})();