/* Suppliers page: list, search, add, edit, delete via AJAX. */
(function () {
  const { api, esc, toast, openModal, closeModal, confirmBox, requireRole, markActiveNav } = window.CodeAIBC;
  let timer = null;

  async function load(q = '') {
    const r = await api('crud.php?resource=suppliers&action=list&q=' + encodeURIComponent(q));
    const rows = document.getElementById('rows');
    rows.innerHTML = r.suppliers.length ? r.suppliers.map((s) => `<tr>
      <td>${esc(s.name)}</td><td>${esc(s.phone || '-')}</td><td>${esc(s.email || '-')}</td><td>${esc(s.address || '-')}</td>
      <td><div class="sx-actions">
        <button class="sx-btn sx-btn-outline sx-btn-sm" data-edit='${JSON.stringify(s).replace(/'/g, "&#39;")}'>Edit</button>
        <button class="sx-btn sx-btn-danger sx-btn-sm" data-del="${s.id}">Delete</button>
      </div></td></tr>`).join('')
      : '<tr><td colspan="5" class="sx-empty">No suppliers yet.</td></tr>';
  }

  function openForm(s) {
    const modal = openModal(s ? 'Edit supplier' : 'Add supplier', `
      <form id="supForm" novalidate>
        <input type="hidden" name="id" value="${s ? s.id : ''}">
        <div class="sx-field"><label>Name</label><input class="sx-input" name="name" required value="${s ? esc(s.name) : ''}"></div>
        <div class="sx-grid sx-grid-2">
          <div class="sx-field"><label>Phone</label><input class="sx-input" name="phone" value="${s ? esc(s.phone) : ''}"></div>
          <div class="sx-field"><label>Email</label><input class="sx-input" type="email" name="email" value="${s ? esc(s.email) : ''}"></div>
        </div>
        <div class="sx-field"><label>Address</label><input class="sx-input" name="address" value="${s ? esc(s.address) : ''}"></div>
        <button class="sx-btn" type="submit">${s ? 'Save changes' : 'Add supplier'}</button>
      </form>`);
    modal.querySelector('#supForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const body = Object.fromEntries(new FormData(e.target).entries());
      try {
        const r = await api('crud.php?resource=suppliers&action=' + (body.id ? 'update' : 'create'), { method: 'POST', body });
        toast(r.message); closeModal(); load(document.getElementById('search').value);
      } catch (err) { toast(err.message, 'error'); }
    });
  }

  document.addEventListener('click', async (e) => {
    const edit = e.target.closest('[data-edit]');
    const del = e.target.closest('[data-del]');
    if (edit) openForm(JSON.parse(edit.dataset.edit));
    if (del && await confirmBox('Delete this supplier? Items will keep but lose the supplier link.')) {
      try {
        const r = await api('crud.php?resource=suppliers&action=delete', { method: 'POST', body: { id: del.dataset.del } });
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