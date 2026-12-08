/* Dashboard: totals and quick cards via AJAX. Refreshes every 30 seconds without reload. */
(function () {
  const { api, esc, money, requireRole, markActiveNav } = window.CodeAIBC;

  async function load() {
    try {
      const [dash, alerts] = await Promise.all([
        api('stock.php?action=dashboard'),
        api('stock.php?action=alerts'),
      ]);
      const t = dash.totals;
      document.getElementById('stItems').textContent = t.items;
      document.getElementById('stUnits').textContent = Number(t.units).toLocaleString();
      document.getElementById('stValue').textContent = money(t.value);
      document.getElementById('stLow').textContent = t.low;
      document.getElementById('stWh').textContent = t.warehouses;
      document.getElementById('stSup').textContent = t.suppliers;
      document.getElementById('stToday').textContent = `${dash.today.qty_in} / ${dash.today.qty_out}`;
      if (alerts.alerts.length) {
        const box = document.getElementById('pageAlert');
        box.className = 'sx-alert sx-alert-warn';
        box.innerHTML = `${alerts.alerts.length} item(s) are at or below reorder level. <a href="alerts.html">See list</a>`;
      }
    } catch (e) {
      const box = document.getElementById('pageAlert');
      box.className = 'sx-alert sx-alert-error';
      box.textContent = e.message;
    }
  }

  requireRole(['manager', 'storekeeper']).then((user) => {
    if (user.role === 'storekeeper') {
      document.querySelectorAll('[data-manager-only]').forEach((el) => el.classList.add('sx-hidden'));
    }
    markActiveNav();
    load();
    setInterval(load, 30000);
  });
})();