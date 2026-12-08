/* Stock report: date range via AJAX and printable layout. */
(function () {
  const { api, esc, money, requireRole, markActiveNav } = window.CodeAIBC;
  const from = document.getElementById('from');
  const to = document.getElementById('to');

  async function run() {
    const q = `stock.php?action=report&from=${from.value}&to=${to.value}`;
    const r = await api(q);
    document.getElementById('period').textContent = `Period: ${r.from} to ${r.to}   |   Printed: ${new Date().toLocaleString()}`;
    let totalValue = 0;
    const rows = r.rows.map((i) => {
      totalValue += Number(i.value);
      return `<tr><td>${esc(i.sku)}</td><td>${esc(i.name)}</td><td>${esc(i.unit)}</td>
        <td>${i.qty_in}</td><td>${i.qty_out}</td><td>${i.stock_qty}</td>
        <td>${money(i.unit_price)}</td><td>${money(i.value)}</td></tr>`;
    }).join('');
    document.getElementById('rows').innerHTML = rows || '<tr><td colspan="8" class="sx-empty">No items.</td></tr>';
    document.getElementById('totals').innerHTML =
      `<tr><th colspan="7" class="sx-right">Total stock value</th><th>${money(totalValue)}</th></tr>`;
  }

  // Default range: this month.
  const today = new Date();
  to.value = today.toISOString().slice(0, 10);
  from.value = new Date(today.getFullYear(), today.getMonth(), 1).toISOString().slice(0, 10);

  document.getElementById('runBtn').addEventListener('click', run);
  document.getElementById('printBtn').addEventListener('click', () => window.print());

  requireRole(['manager', 'storekeeper']).then(() => { markActiveNav(); run(); }).catch(() => {});
})();