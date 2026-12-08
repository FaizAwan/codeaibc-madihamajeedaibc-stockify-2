/* Items page: list, search, add, edit, delete via AJAX. */
(function () {
  const { api, esc, money, toast, openModal, closeModal, confirmBox, requireRole, markActiveNav } = window.CodeAIBC;
  let suppliers = [];
  let timer = null;

  async function loadSuppliers() {
    const r = await api('crud.php?resource=suppliers&action=list');
    suppliers = r.suppliers;
  }

  async function load(q = '') {
    const r = await api('crud.php?resource=items&action=list&q=' + encodeURIComponent(q));
    const rows = document.getElementById('rows');
    if (!r.items.length) {
      rows.innerHTML = '<tr><td colspan="8" class="sx-empty">No items found. Click "Add item" to start.</td></tr>';
      return;
    }
    rows.innerHTML = r.items.map((i) => {
      const low = Number(i.stock_qty) <= Number(i.reorder_level);
      return `<tr>
        <td>${esc(i.sku)}</td><td>${esc(i.name)}</td><td>${esc(i.unit)}</td>
        <td>${money(i.unit_price)}</td>
        <td>${i.stock_qty} ${low ? '<span class="sx-badge sx-badge-danger">Low</span>' : ''}</td>
        <td>${i.reorder_level}</td><td>${esc(i.supplier_name || '-')}</td>
        <td><div class="sx-actions">
          <button class="sx-btn sx-btn-outline sx-btn-sm" data-edit="${i.id}">Edit</button>
          <button class="sx-btn sx-btn-danger sx-btn-sm" data-del="${i.id}">Delete</button>
        </div></td></tr>`;
    }).join('');
  }

  function formHtml(item = {}) {
    const supOptions = suppliers.map((s) =>
      `<option value="${s.id}" ${Number(item.supplier_id) === Number(s.id) ? 'selected' : ''}>${esc(s.name)}</option>`).join('');
    return `<form id="itemForm" novalidate>
      <input type="hidden" name="id" value="${item.id || ''}">
      <div class="sx-grid sx-grid-2">
        <div class="sx-field"><label>SKU</label><input class="sx-input" name="sku" required value="${esc(item.sku)}"></div>
        <div class="sx-field"><label>Unit</label><input class="sx-input" name="unit" value="${esc(item.unit || 'pcs')}"></div>
      </div>
      <div class="sx-field"><label>Name</label><input class="sx-input" name="name" required value="${esc(item.name)}"></div>
      <div class="sx-grid sx-grid-2">
        <div class="sx-field"><label>Unit price (PKR)</label><input class="sx-input" type="number" step="0.01" min="0" name="unit_price" value="${item.unit_price ?? 0}"></div>
        <div class="sx-field"><label>Reorder level</label><input class="sx-input" type="number" min="0" name="reorder_level" value="${item.reorder_level ?? 10}"></div>
      </div>
      ${item.id ? '' : `<div class="sx-field"><label>Opening stock</label><input class="sx-input" type="number" min="0" name="stock_qty" value="0"><div class="sx-hint">Later changes go through Stock In / Out.</div></div>`}
      <div class="sx-field"><label>Supplier</label><select class="sx-select" name="supplier_id"><option value="">-- none --</option>${supOptions}</select></div>
      <button class="sx-btn" type="submit">${item.id ? 'Save changes' : 'Add item'}</button>
    </form>`;
  }

  function openForm(item) {
    const modal = openModal(item ? 'Edit item' : 'Add item', formHtml(item));
    modal.querySelector('#itemForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const body = Object.fromEntries(new FormData(e.target).entries());
      const action = body.id ? 'update' : 'create';
      try {
        const r = await api('crud.php?resource=items&action=' + action, { method: 'POST', body });
        toast(r.message); closeModal(); load(document.getElementById('search').value);
      } catch (err) { toast(err.message, 'error'); }
    });
  }

  document.addEventListener('click', async (e) => {
    const edit = e.target.closest('[data-edit]');
    const del = e.target.closest('[data-del]');
    if (edit) {
      const r = await api('crud.php?resource=items&action=get&id=' + edit.dataset.edit);
      openForm(r.item);
    }
    if (del && await confirmBox('Delete this item? Its movement history will also be removed.')) {
      try {
        const r = await api('crud.php?resource=items&action=delete', { method: 'POST', body: { id: del.dataset.del } });
        toast(r.message); load(document.getElementById('search').value);
      } catch (err) { toast(err.message, 'error'); }
    }
  });

  document.getElementById('addBtn').addEventListener('click', () => openForm(null));
  document.getElementById('search').addEventListener('input', (e) => {
    clearTimeout(timer);
    timer = setTimeout(() => load(e.target.value.trim()), 300);
  });

  requireRole(['manager']).then(async () => {
    markActiveNav();
    await loadSuppliers();
    load();
  }).catch(() => {});
})();