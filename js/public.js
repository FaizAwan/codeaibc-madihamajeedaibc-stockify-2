/* Public site: contact form via AJAX, mobile nav, year in footer. */
document.addEventListener('DOMContentLoaded', () => {
  const { api, toast, bindPublicNav } = window.CodeAIBC;
  bindPublicNav();

  const year = document.querySelector('[data-year]');
  if (year) year.textContent = new Date().getFullYear();

  const form = document.getElementById('contactForm');
  if (form) {
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const btn = form.querySelector('button[type="submit"]');
      const status = document.getElementById('contactStatus');
      btn.disabled = true;
      try {
        const body = Object.fromEntries(new FormData(form).entries());
        const r = await api('contact.php', { method: 'POST', body });
        form.reset();
        status.className = 'sx-alert sx-alert-success';
        status.textContent = r.message;
      } catch (err) {
        status.className = 'sx-alert sx-alert-error';
        status.textContent = err.message;
      } finally {
        btn.disabled = false;
      }
    });
  }

  // Login/signup pages call their own handlers (see auth pages).
});