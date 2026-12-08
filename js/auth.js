/* Login and signup pages (AJAX). */
document.addEventListener('DOMContentLoaded', () => {
  const { api, toast, initSession, setCsrf } = window.CodeAIBC;

  // Already signed in? Send to the right area.
  initSession().then((s) => {
    if (s.user) {
      location.href = s.user.role === 'super_admin' ? 'admin/index.html' : 'app/index.html';
    } else {
      setCsrf(s.csrf);
    }
  }).catch(() => {});

  const login = document.getElementById('loginForm');
  if (login) {
    login.addEventListener('submit', async (e) => {
      e.preventDefault();
      const btn = login.querySelector('button[type="submit"]');
      const msg = document.getElementById('loginMsg');
      btn.disabled = true; msg.className = 'sx-hidden';
      try {
        const body = Object.fromEntries(new FormData(login).entries());
        const r = await api('auth.php?action=login', { method: 'POST', body });
        location.href = r.redirect;
      } catch (err) {
        msg.className = 'sx-alert sx-alert-error';
        msg.textContent = err.message;
      } finally { btn.disabled = false; }
    });
  }

  const signup = document.getElementById('signupForm');
  if (signup) {
    signup.addEventListener('submit', async (e) => {
      e.preventDefault();
      const btn = signup.querySelector('button[type="submit"]');
      const msg = document.getElementById('signupMsg');
      btn.disabled = true; msg.className = 'sx-hidden';
      try {
        const body = Object.fromEntries(new FormData(signup).entries());
        const r = await api('auth.php?action=signup', { method: 'POST', body });
        msg.className = 'sx-alert sx-alert-success';
        msg.innerHTML = r.message + ' <br><a href="login.html">Go to login</a>';
        signup.reset();
      } catch (err) {
        msg.className = 'sx-alert sx-alert-error';
        msg.textContent = err.message;
      } finally { btn.disabled = false; }
    });
  }
});