/* Plan & billing page: tabs, billing-cycle prices, free plan / trial start, Razorpay checkout. */
(function () {
  "use strict";
  var CFG = window.PLAN_PAGE, cycle = "monthly", busy = false;
  var $ = function (id) { return document.getElementById(id); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var money = function (n) { return "₹" + new Intl.NumberFormat("en-IN").format(Math.round(n)); };

  /* Same toast the Leads page uses, so the app feels like one product. */
  function toast(message, variant) {
    var wrap = $("lfToastWrap");
    if (!wrap) {
      wrap = document.createElement("div");
      wrap.id = "lfToastWrap";
      wrap.style.cssText = "position:fixed;bottom:20px;right:20px;z-index:3000;display:flex;flex-direction:column;gap:8px;";
      document.body.appendChild(wrap);
    }
    var bg = variant === "danger" ? "#DC2626" : variant === "dark" ? "#1E2233" : "#16A34A";
    var el = document.createElement("div");
    el.style.cssText = "background:" + bg + ";color:#fff;padding:11px 16px;border-radius:10px;font-size:13.5px;font-weight:600;box-shadow:0 8px 20px rgba(0,0,0,.18);max-width:340px;";
    el.textContent = message;
    wrap.appendChild(el);
    while (wrap.children.length > 3) wrap.firstChild.remove();
    setTimeout(function () { el.remove(); }, 4200);
  }

  /* ---------- tabs (remembered in the URL hash) ---------- */
  var TABS = ["overview", "plans", "compare", "payments"];
  function showTab(name) {
    if (TABS.indexOf(name) < 0) name = CFG.startTab;
    $$("#plTabs .lh-tab").forEach(function (t) {
      var on = t.dataset.tab === name;
      t.classList.toggle("active", on);
      t.setAttribute("aria-selected", on ? "true" : "false");
    });
    TABS.forEach(function (k) { var p = $("plPane-" + k); if (p) p.classList.toggle("d-none", k !== name); });
    try { history.replaceState(null, "", "#" + name); } catch (e) { /* ignore */ }
  }
  $("plTabs").addEventListener("click", function (e) {
    var t = e.target.closest("[data-tab]");
    if (t) showTab(t.dataset.tab);
  });
  document.addEventListener("click", function (e) {
    if (e.target.closest(".js-goto-plans")) { showTab("plans"); window.scrollTo({ top: 0, behavior: "smooth" }); }
  });
  var h = (location.hash || "").replace("#", "");
  showTab(TABS.indexOf(h) >= 0 ? h : CFG.startTab);

  /* ---------- billing cycle ---------- */
  function paint() {
    $$(".pl-card").forEach(function (card) {
      if (+card.dataset.free === 1) return;
      var m = +card.dataset.monthly, y = +card.dataset.yearly, saved = +card.dataset.saved;
      var yearly = cycle === "yearly", price = yearly ? y : m;
      card.querySelector(".js-amount").textContent = money(price);
      card.querySelector(".js-per").textContent = yearly ? "/ year" : "/ month";
      card.querySelector(".js-sub").innerHTML = yearly
        ? "That is " + money(y / 12) + " a month" + (saved > 0 ? ' · <span class="save">' + saved + " months free</span>" : "")
        : "Billed every month";
      var amt = card.querySelector(".js-payamount");
      if (amt) amt.textContent = money(price);
    });
    $$("#plCycle [data-cycle]").forEach(function (b) {
      var on = b.dataset.cycle === cycle;
      b.classList.toggle("active", on);
      b.setAttribute("aria-selected", on ? "true" : "false");
    });
  }
  $("plCycle").addEventListener("click", function (e) {
    var b = e.target.closest("[data-cycle]");
    if (!b) return;
    cycle = b.dataset.cycle; paint();
    showTab("plans");
  });
  paint();

  /* ---------- requests ---------- */
  function post(url, body) {
    return fetch(url, {
      method: "POST", credentials: "same-origin",
      headers: { "Content-Type": "application/json", "Accept": "application/json", "X-CSRF-TOKEN": CFG.csrf, "X-Requested-With": "XMLHttpRequest" },
      body: JSON.stringify(body || {}),
    }).then(function (res) {
      return res.json().catch(function () { return {}; }).then(function (data) { return { ok: res.ok, status: res.status, data: data }; });
    });
  }
  function message(r, fallback) {
    var d = r.data || {};
    if (d.errors) { var k = Object.keys(d.errors)[0]; if (k) return d.errors[k][0]; }
    return d.message || fallback;
  }
  function lock(on) {
    busy = on;
    $$(".js-start, .js-pay").forEach(function (b) { b.disabled = on || b.hasAttribute("data-off"); });
  }
  function reloadSoon() { setTimeout(function () { location.reload(); }, 1200); }

  /* ---------- free plan / trial ---------- */
  function start(id) {
    if (busy) return;
    lock(true);
    post(CFG.urls.start.replace("__ID__", id)).then(function (r) {
      if (r.ok && r.data.success) { toast(r.data.message); reloadSoon(); }
      else { toast(message(r, "Could not start the plan."), "danger"); lock(false); }
    }).catch(function () { toast("Network problem. Please try again.", "danger"); lock(false); });
  }

  /* ---------- Razorpay ---------- */
  function pay(id) {
    if (busy) return;
    if (typeof window.Razorpay === "undefined") { toast("The payment window could not load. Check your internet or ad blocker and try again.", "danger"); return; }
    lock(true);
    post(CFG.urls.order, { plan_id: +id, cycle: cycle }).then(function (r) {
      if (!(r.ok && r.data.success)) { toast(message(r, "Could not start the payment."), "danger"); lock(false); return; }
      var d = r.data, finished = false;

      var rzp = new window.Razorpay({
        key: d.key, amount: d.amount, currency: d.currency, name: d.name, description: d.description, order_id: d.order_id,
        prefill: d.prefill || {}, theme: { color: "#4338CA" },
        modal: { ondismiss: function () { if (!finished) lock(false); } },
        handler: function (resp) {
          finished = true;
          toast("Confirming your payment...", "dark");
          post(CFG.urls.verify, {
            razorpay_order_id: resp.razorpay_order_id,
            razorpay_payment_id: resp.razorpay_payment_id,
            razorpay_signature: resp.razorpay_signature,
          }).then(function (v) {
            if (v.ok && v.data.success) { toast(v.data.message); reloadSoon(); }
            else { toast(message(v, "We could not confirm the payment."), "danger"); lock(false); }
          }).catch(function () { toast("Payment done, but we could not confirm it yet. Refresh in a minute.", "danger"); lock(false); });
        },
      });
      rzp.on("payment.failed", function (e) {
        var err = (e && e.error) || {};
        post(CFG.urls.failed, { razorpay_order_id: (err.metadata || {}).order_id || d.order_id, reason: err.description || "payment_failed" });
        toast(err.description || "The payment failed. You have not been charged.", "danger");
        lock(false);
      });
      rzp.open();
    }).catch(function () { toast("Network problem. Please try again.", "danger"); lock(false); });
  }

  document.addEventListener("click", function (e) {
    var s = e.target.closest(".js-start"), p = e.target.closest(".js-pay");
    if (s) start(s.dataset.id);
    else if (p) pay(p.dataset.id);
  });
  $$(".js-pay[disabled]").forEach(function (b) { b.setAttribute("data-off", "1"); });
})();