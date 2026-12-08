/* Storekeeper accounts: list, search, add, edit (incl. disable), delete via AJAX. Manager only. */
(function () {
  const { api, esc, toast, openModal, closeModal, confirmBox, requireRole, markActiveNav } = window.CodeAIBC;
  let timer = null;

  async function load(q = '') {
    const r = await api('crud.php?resource=users&action=list&q=' + encodeURIComponent(q));
    const rows = document.getElementById('rows');
    rows.innerHTML = r.users.length ? r.users.map((u) => `<tr>
      <td>${esc(u.full_name)}</td><td>${esc(u.email)}</td>
      <td>${u.is_active == 1 ? '<span class="sx-badge sx-badge-ok">Active</span>' : '<span class="sx-badge sx-badge-danger">Disabled</span>'}
          <span class="sx-hint">${esc(u.role)}</span></td>
      <td><div class="sx-actions">
        <button class="sx-btn sx-btn-outline sx-btn-sm" data-edit='${JSON.stringify(u).replace(/'/g, "&#39;")}'>Edit</button>
        ${u.role === 'storekeeper' ? `<button class="sx-btn sx-btn-danger sx-btn-sm" data-del="${u.id}">Delete</button>` : ''}
      </div></td></tr>`).join('')
      : '<tr><td colspan="4" class="sx-empty">No storekeepers yet.</td></tr>';
  }

  function openForm(u) {
    const isNew = !u;
    const modal = openModal(isNew ? 'Add storekeeper' : 'Edit storekeeper', `
      <form id="userForm" novalidate>
        <input type="hidden" name="id" value="${u ? u.id : ''}">
        <div class="sx-field"><label>Full name</label><input class="sx-input" name="full_name" required value="${u ? esc(u.full_name) : ''}"></div>
        <div class="sx-field"><label>Email (login)</label><input class="sx-input" type="email" name="email" required value="${u ? esc(u.email) : ''}"></div>
        <div class="sx-field"><label>${isNew ? 'Password' : 'New password (leave blank to keep)'}</label>
          <input class="sx-input" type="password" name="password" ${isNew ? 'required minlength="8"' : ''} autocomplete="new-password">
          <div class="sx-hint">At least 8 characters.</div></div>
        ${isNew ? '' : `<div class="sx-field"><label><input type="checkbox" name="is_active" value="1" ${u.is_active == 1 ? 'checked' : ''}> Account active</label></div>`}
        <button class="sx-btn" type="submit">${isNew ? 'Create account' : 'Save changes'}</button>
      </form>`);
    modal.querySelector('#userForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const body = Object.fromEntries(new FormData(e.target).entries());
      if (!body.is_active) body.is_active = '';
      try {
        const r = await api('crud.php?resource=users&action=' + (body.id ? 'update' : 'create'), { method: 'POST', body });
        toast(r.message); closeModal(); load(document.getElementById('search').value);
      } catch (err) { toast(err.message, 'error'); }
    });
  }

  document.addEventListener('click', async (e) => {
    const edit = e.target.closest('[data-edit]');
    const del = e.target.closest('[data-del]');
    if (edit) openForm(JSON.parse(edit.dataset.edit));
    if (del && await confirmBox('Delete this storekeeper account?')) {
      try {
        const r = await api('crud.php?resource=users&action=delete', { method: 'POST', body: { id: del.dataset.del } });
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