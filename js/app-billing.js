// Billing page: shows the current subscription and lets the manager submit a payment.
(async function () {
  const user = await requireRole(["manager"]);
  if (!user) return;

  const statusBox = document.getElementById("subStatus");
  const form = document.getElementById("payForm");
  const msg = document.getElementById("payMsg");

  async function load() {
    try {
      const data = await api("api/payments.php?action=status");
      const s = data.subscription;
      statusBox.innerHTML = `
        <h3>Current plan: ${esc(s.plan_name)}</h3>
        <p>Status: <span class="badge ${s.status === "active" ? "badge-ok" : "badge-pending"}">${esc(s.status)}</span></p>
        <p>Price: ${money(s.price)} per month</p>
        <p>Valid until: ${esc(s.ends_at || "Not active yet")}</p>`;
    } catch (e) {
      statusBox.innerHTML = `<p class="muted">Could not load subscription: ${esc(e.message)}</p>`;
    }
  }

  form.addEventListener("submit", async (ev) => {
    ev.preventDefault();
    const fd = new FormData(form);
    const body = Object.fromEntries(fd.entries());
    msg.textContent = "Submitting...";
    msg.className = "form-msg";
    try {
      await api("api/payments.php?action=submit", { method: "POST", body });
      msg.textContent = "Payment submitted. A super admin will confirm it shortly.";
      msg.className = "form-msg ok";
      form.reset();
      load();
    } catch (e) {
      msg.textContent = e.message;
      msg.className = "form-msg error";
    }
  });

  load();
})();