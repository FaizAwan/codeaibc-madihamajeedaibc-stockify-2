/* Warehouses page: list, search, add, edit, delete via AJAX. */
(function () {
  const { api, esc, toast, openModal, closeModal, confirmBox, requireRole, markActiveNav } = window.CodeAIBC;
  let timer = null;

  async function load(q = '') {
    const r = await api('crud.php?resource=warehouses&action=list&q=' + encodeURIComponent(q));
    const rows = document.getElementById('rows');
    rows.innerHTML = r.warehouses.length ? r.warehouses.map((w) => `<tr>
      <td>${esc(w.name)}</td><td>${esc(w.location || '-')}</td>
      <td><div class="sx-actions">
        <button class="sx-btn sx-btn-outline sx-btn-sm" data-edit='${JSON.stringify(w).replace(/'/g, "&#39;")}'>Edit</button>
        <button class="sx-btn sx-btn-danger sx-btn-sm" data-del="${w.id}">Delete</button>
      </div></td></tr>`).join('')
      : '<tr><td colspan="3" class="sx-empty">No warehouses yet.</td></tr>';
  }

  function openForm(w) {
    const modal = openModal(w ? 'Edit warehouse' : 'Add warehouse', `
      <form id="whForm" novalidate>
        <input type="hidden" name="id" value="${w ? w.id : ''}">
        <div class="sx-field"><label>Name</label><input class="sx-input" name="name" required value="${w ? esc(w.name) : ''}"></div>
        <div class="sx-field"><label>Location</label><input class="sx-input" name="location" value="${w ? esc(w.location) : ''}"></div>
        <button class="sx-btn" type="submit">${w ? 'Save changes' : 'Add warehouse'}</button>
      </form>`);
    modal.querySelector('#whForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const body = Object.fromEntries(new FormData(e.target).entries());
      try {
        const r = await api('crud.php?resource=warehouses&action=' + (body.id ? 'update' : 'create'), { method: 'POST', body });
        toast(r.message); closeModal(); load(document.getElementById('search').value);
      } catch (err) { toast(err.message, 'error'); }
    });
  }

  document.addEventListener('click', async (e) => {
    const edit = e.target.closest('[data-edit]');
    const del = e.target.closest('[data-del]');
    if (edit) openForm(JSON.parse(edit.dataset.edit));
    if (del && await confirmBox('Delete this warehouse?')) {
      try {
        const r = await api('crud.php?resource=warehouses&action=delete', { method: 'POST', body: { id: del.dataset.del } });
        toast(r.message); load(document.getElementById('search').value);
      } catch (err) { toast(err.message, 'error'); }
    }
  });

  document.getElementById('addBtn').addEventListener('click', () => openForm(null));
  document.getElementById('search').addEventListener('input', (e) => {
    clearTimeout(timer);
    timer = setTimeout(() => load(e.target.value.trim()), 300);
  });

  requireRole(['manager']).then(() => { markActiveNav(); load(); }).catch(() => {});
})();