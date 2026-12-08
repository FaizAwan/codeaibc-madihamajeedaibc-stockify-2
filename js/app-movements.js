/* Movement history: search and type filter via AJAX. */
(function () {
  const { api, esc, requireRole, markActiveNav } = window.CodeAIBC;
  let timer = null;

  async function load() {
    const q = document.getElementById('search').value.trim();
    const type = document.getElementById('typeFilter').value;
    const r = await api(`stock.php?action=list&q=${encodeURIComponent(q)}&type=${encodeURIComponent(type)}`);
    const rows = document.getElementById('rows');
    rows.innerHTML = r.movements.length ? r.movements.map((m) => `<tr>
      <td>${esc(m.created_at)}</td>
      <td><span class="sx-badge sx-badge-info">${esc(m.type)}</span></td>
      <td>${esc(m.sku)}</td><td>${esc(m.item_name)}</td><td>${m.quantity}</td>
      <td>${esc(m.warehouse_name)}${m.to_warehouse_name ? ' &rarr; ' + esc(m.to_warehouse_name) : ''}</td>
      <td>${esc(m.by_user || '-')}</td><td>${esc(m.note || '')}</td></tr>`).join('')
      : '<tr><td colspan="8" class="sx-empty">No movements match.</td></tr>';
  }

  document.getElementById('search').addEventListener('input', () => {
    clearTimeout(timer);
    timer = setTimeout(load, 300);
  });
  document.getElementById('typeFilter').addEventListener('change', load);

  requireRole(['manager', 'storekeeper']).then(() => { markActiveNav(); load(); }).catch(() => {});
})();