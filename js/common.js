/* Shared helpers used by every page: fetch wrapper (JSON), toasts, modal, escaping, CSRF. */
(function () {
  const API = (path) => './api/' + path;
  let csrf = '';

  // Fetch JSON from the API. Adds CSRF header on write requests.
  async function api(path, { method = 'GET', body = null } = {}) {
    const opts = { method, headers: { 'Accept': 'application/json' }, credentials: 'same-origin' };
    if (body) {
      opts.headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(body);
    }
    if (method !== 'GET') opts.headers['X-CSRF-Token'] = csrf;
    const res = await fetch(API(path), opts);
    let json;
    try { json = await res.json(); } catch (e) { json = { ok: false, error: 'Server error. Please try again.' }; }
    if (json.csrf) csrf = json.csrf;
    if (!res.ok || json.ok === false) {
      if (res.status === 401 && !location.pathname.endsWith('login.html')) {
        location.href = '../login.html';
      }
      throw new Error(json.error || 'Something went wrong.');
    }
    return json;
  }

  // Fetch the CSRF token (called once by session-aware pages).
  async function initSession() {
    const r = await api('auth.php?action=session');
    return r;
  }

  function setCsrf(token) { csrf = token || csrf; }

  // Escape user text before putting it into HTML.
  function esc(value) {
    return String(value ?? '').replace(/[&<>"']/g, (c) => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[c]));
  }

  function money(n) {
    return 'PKR ' + Number(n || 0).toLocaleString('en-PK', { maximumFractionDigits: 0 });
  }

  function toast(message, type = 'success') {
    let box = document.getElementById('sx-toasts');
    if (!box) {
      box = document.createElement('div');
      box.id = 'sx-toasts';
      box.style.cssText = 'position:fixed;top:18px;right:18px;z-index:2000;display:flex;flex-direction:column;gap:10px;max-width:340px';
      document.body.appendChild(box);
    }
    const el = document.createElement('div');
    el.className = 'sx-alert sx-alert-' + (type === 'error' ? 'error' : 'success');
    el.style.boxShadow = '0 8px 24px rgba(0,0,0,.12)';
    el.textContent = message;
    box.appendChild(el);
    setTimeout(() => el.remove(), 3800);
  }

  // Simple modal: open with HTML body, returns the modal element.
  function openModal(title, bodyHtml) {
    closeModal();
    const wrap = document.createElement('div');
    wrap.className = 'sx-modal-backdrop is-open';
    wrap.id = 'sx-modal';
    wrap.innerHTML = `
      <div class="sx-modal" role="dialog" aria-modal="true">
        <div class="sx-modal-head">
          <h3 class="sx-mb-0">${esc(title)}</h3>
          <button class="sx-modal-close" type="button" aria-label="Close" data-close>&times;</button>
        </div>
        <div class="sx-modal-body">${bodyHtml}</div>
      </div>`;
    wrap.addEventListener('click', (e) => {
      if (e.target === wrap || e.target.hasAttribute('data-close')) closeModal();
    });
    document.body.appendChild(wrap);
    return wrap;
  }

  function closeModal() {
    const m = document.getElementById('sx-modal');
    if (m) m.remove();
  }

  // Confirm dialog returns a Promise<boolean>.
  function confirmBox(message) {
    return Promise.resolve(window.confirm(message));
  }

  // Sidebar toggle for mobile menu buttons.
  function bindSidebarToggle() {
    const btn = document.querySelector('[data-menu-toggle]');
    const side = document.querySelector('.sx-sidebar');
    if (btn && side) btn.addEventListener('click', () => side.classList.toggle('is-open'));
  }

  // Shows the signed-in name in the top bar and wires logout buttons.
  function bindLogout() {
    document.querySelectorAll('[data-logout]').forEach((el) => {
      el.addEventListener('click', async (e) => {
        e.preventDefault();
        try { await api('auth.php?action=logout', { method: 'POST' }); } catch (_) {}
        location.href = '../login.html';
      });
    });
  }

  // Guard for app/admin pages: returns session user or redirects to login.
  async function requireRole(roles) {
    const s = await initSession();
    if (!s.user) { location.href = '../login.html'; throw new Error('Not logged in'); }
    if (roles && !roles.includes(s.user.role)) {
      location.href = s.user.role === 'super_admin' ? '../admin/index.html' : '../app/index.html';
      throw new Error('Wrong role');
    }
    document.querySelectorAll('[data-user-name]').forEach((el) => el.textContent = s.user.name);
    document.querySelectorAll('[data-user-role]').forEach((el) => el.textContent = s.user.role.replace('_', ' '));
    bindSidebarToggle();
    bindLogout();
    return s.user;
  }

  // Mark the active sidebar link based on the current page.
  function markActiveNav() {
    const here = location.pathname.split('/').pop();
    document.querySelectorAll('.sx-nav a').forEach((a) => {
      if (a.getAttribute('href') === here) a.classList.add('is-active');
    });
  }

  // Public navbar mobile toggle.
  function bindPublicNav() {
    const btn = document.querySelector('[data-nav-toggle]');
    const links = document.querySelector('.sx-navlinks');
    if (btn && links) btn.addEventListener('click', () => links.classList.toggle('is-open'));
  }

  window.CodeAIBC = {
    api, initSession, setCsrf, esc, money, toast, openModal, closeModal,
    confirmBox, requireRole, markActiveNav, bindPublicNav, bindSidebarToggle, bindLogout,
  };
})();