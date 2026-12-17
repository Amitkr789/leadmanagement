/* ==========================================================================
   LeadFrost — Dashboard core (HubSpot-style CRM home)

   What this file does
     • fetches the numbers once (DashboardController@data) and draws every widget
     • lays widgets out on a 12-column grid from the saved layout   [{id, w}, …]
     • saves layout changes automatically (debounced) to DashboardLayoutController
     • exposes  window.LFDash  for the other two files:
         lf-dashboard-builder.js   drag & drop, resize, undo, keyboard      (every plan)
         lf-dashboard-custom.js    widget library, several dashboards, share (only plans with the "dashboards" module)

   Needs: window.DASHBOARD_CONFIG (home.blade.php) and Chart.js 4 (the layout loads it).
   Widget catalogue (titles, sizes) comes from config/dashboard.php; the drawing code is the registry W below —
   to add a widget add the same id in both places.
   ========================================================================== */
(function () {
  "use strict";

  var cfg = window.DASHBOARD_CONFIG || {};
  var boot = cfg.boot || {};
  var root = document.getElementById("page-dashboard");
  var grid = document.getElementById("dbGrid");
  if (!root || !grid || !cfg.dataUrl) return;

  var $ = function (id) { return document.getElementById(id); };
  var REDUCE = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  var MON = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
  var DOW = ["Sunday", "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday"];
  var RANGE_LABEL = { today: "Today", yesterday: "Yesterday", week: "This week", month: "This month", last_month: "Last month", year: "This year", custom: "Custom range" };
  var KEY = "lf_dash_v1", ACTIVE_KEY = "lf_dash_active";
  var REFRESH_MS = 120000;
  var U = cfg.urls || {};

  /* Source donut uses the validated categorical order; lead types keep one colour per type. */
  var SRC_COLORS = ["#257de0", "#f47230", "#00b894", "#f2a600", "#ee7fac", "#008a17", "#6a4ce2"];
  var OTHER_COLOR = "#9AA0B4";
  var TYPES = [
    { k: "hot", c: "#ec4647" }, { k: "warm", c: "#f47230" }, { k: "cold", c: "#257de0" },
    { k: "converted", c: "#008a17" }, { k: "dealer", c: "#6a4ce2" },
  ];
  var AVATAR_COLORS = ["#4338CA", "#0891B2", "#B45309", "#16A34A", "#DC2626", "#7C3AED", "#0E7490", "#C2410C"];

  /* ----------------------------- helpers ----------------------------- */
  function esc(s) {
    return String(s == null ? "" : s).replace(/[&<>"']/g, function (c) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
  }
  var nf = new Intl.NumberFormat("en-IN", { maximumFractionDigits: 0 });
  function num(n) { return nf.format(Number(n) || 0); }
  function trim2(n) { return String(Math.round(n * 100) / 100); }
  function money(n) {
    n = Number(n) || 0;
    if (Math.abs(n) >= 1e7) return "₹" + trim2(n / 1e7) + " Cr";
    return "₹" + nf.format(Math.round(n));
  }
  function compactMoney(n) {
    n = Number(n) || 0;
    if (n >= 1e7) return "₹" + trim2(n / 1e7) + " Cr";
    if (n >= 1e5) return "₹" + trim2(n / 1e5) + " L";
    if (n >= 1e3) return "₹" + trim2(n / 1e3) + "K";
    return "₹" + Math.round(n);
  }
  function pad(n) { return (n < 10 ? "0" : "") + n; }
  // Dates arrive as "2026-12-12" or "2026-12-12T00:00:00.000000Z" — only the first 10 chars are the calendar day.
  function ymd(s) {
    var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(s || ""));
    return m ? { y: +m[1], m: +m[2], d: +m[3] } : null;
  }
  function fmtDay(s) { var p = ymd(s); return p ? p.d + " " + MON[p.m - 1] : "—"; }
  function fmtDayLong(s) { var p = ymd(s); return p ? p.d + " " + MON[p.m - 1] + " " + p.y : "—"; }
  function fmtTime(t) {
    var m = /^(\d{1,2}):(\d{2})/.exec(String(t || ""));
    if (!m) return "";
    var h = +m[1];
    return (h % 12 || 12) + ":" + m[2] + " " + (h >= 12 ? "PM" : "AM");
  }
  function colorFor(str) {
    var h = 0, s = String(str || "?");
    for (var i = 0; i < s.length; i++) h = s.charCodeAt(i) + ((h << 5) - h);
    return AVATAR_COLORS[Math.abs(h) % AVATAR_COLORS.length];
  }
  function initials(name) {
    return String(name || "?").trim().split(/\s+/).map(function (p) { return p[0]; }).slice(0, 2).join("").toUpperCase() || "?";
  }
  function avatar(name, sm) {
    return '<div class="avatar' + (sm ? " avatar-sm" : "") + '" style="background:' + colorFor(name) + '">' + esc(initials(name)) + "</div>";
  }
  function typeBadge(t) {
    var cls = { hot: "status-hot", cold: "status-cold", warm: "status-warm", converted: "status-converted", dealer: "status-dealer" }[t] || "status-new";
    return '<span class="badge-status ' + cls + '">' + esc(t) + "</span>";
  }
  function leadUrl(id) { return (U.leadView || "").replace("__ID__", encodeURIComponent(id)); }
  function plural(n, one, many) { return n === 1 ? one : (many || one + "s"); }
  function empty(icon, title, text) {
    return '<div class="db-empty"><i class="bi bi-' + icon + '"></i><b>' + esc(title) + "</b>" + (text ? esc(text) : "") + "</div>";
  }
  function arr(o) { return o && typeof o === "object" ? o : {}; }
  function clone(o) { return JSON.parse(JSON.stringify(o)); }
  function csrf() { var m = document.querySelector('meta[name="csrf-token"]'); return (m && m.content) || cfg.csrf || ""; }

  /* ----------------------------- tiny event bus ----------------------------- */
  var handlers = {};
  function on(evt, fn) { (handlers[evt] = handlers[evt] || []).push(fn); }
  function emit(evt) {
    var args = Array.prototype.slice.call(arguments, 1);
    (handlers[evt] || []).forEach(function (fn) { try { fn.apply(null, args); } catch (e) { if (window.console) console.error(e); } });
  }

  /* ----------------------------- toast + confirm (shared with the other two files) ----------------------------- */
  var toastT = null;
  function toast(msg, kind) {
    var el = $("dbToast");
    if (!el) { el = document.createElement("div"); el.id = "dbToast"; el.className = "db-toast"; el.setAttribute("role", "status"); el.setAttribute("aria-live", "polite"); document.body.appendChild(el); }
    el.className = "db-toast is-on " + (kind || "");
    el.textContent = msg;
    clearTimeout(toastT);
    toastT = setTimeout(function () { el.classList.remove("is-on"); }, kind === "err" ? 5000 : 3000);
  }
  function modal(opts) { // {title, body(html), ok, danger, input:{value,placeholder,max}} → Promise(value | true | null)
    return new Promise(function (resolve) {
      var prev = document.activeElement;
      var wrap = document.createElement("div");
      wrap.className = "db-modal";
      wrap.innerHTML = '<div class="db-modal-card" role="dialog" aria-modal="true" aria-labelledby="dbModalT"><h3 id="dbModalT">' + esc(opts.title) + "</h3>" +
        (opts.body ? '<div class="db-modal-body">' + opts.body + "</div>" : "") +
        '<div class="db-modal-err" hidden></div><div class="db-modal-actions"><button type="button" class="db-btn" data-x="cancel">' + esc(opts.cancel || "Cancel") + '</button><button type="button" class="db-btn ' + (opts.danger ? "is-danger" : "is-primary") + '" data-x="ok">' + esc(opts.ok || "OK") + "</button></div></div>";
      document.body.appendChild(wrap);
      var okBtn = wrap.querySelector('[data-x="ok"]'), err = wrap.querySelector(".db-modal-err");
      var first = wrap.querySelector("input,select,textarea") || okBtn;
      function done(v) { wrap.remove(); document.removeEventListener("keydown", key, true); if (prev && prev.focus) prev.focus(); resolve(v); }
      function submit() {
        var v = opts.collect ? opts.collect(wrap) : true;
        if (opts.validate) { var m = opts.validate(v); if (m) { err.textContent = m; err.hidden = false; return; } }
        done(v);
      }
      function key(e) {
        if (e.key === "Escape") { e.stopPropagation(); done(null); }
        else if (e.key === "Enter" && e.target.tagName !== "BUTTON" && e.target.tagName !== "TEXTAREA") { e.preventDefault(); submit(); }
        else if (e.key === "Tab") {
          var f = wrap.querySelectorAll("input,select,textarea,button"); if (!f.length) return;
          var a = f[0], z = f[f.length - 1];
          if (e.shiftKey && document.activeElement === a) { e.preventDefault(); z.focus(); }
          else if (!e.shiftKey && document.activeElement === z) { e.preventDefault(); a.focus(); }
        }
      }
      document.addEventListener("keydown", key, true);
      wrap.addEventListener("mousedown", function (e) { if (e.target === wrap) done(null); });
      wrap.querySelector('[data-x="cancel"]').addEventListener("click", function () { done(null); });
      okBtn.addEventListener("click", submit);
      setTimeout(function () { first.focus(); if (first.select) first.select(); }, 30);
    });
  }

  /* ----------------------------- state ----------------------------- */
  var CAT = {};
  (boot.catalog || []).forEach(function (c) { CAT[c.id] = c; });
  var dashboards = (boot.dashboards || []).slice();
  var layout = [];                 // [{id, w}] of the dashboard on screen
  var activeId = null;
  var history = [];                // undo snapshots (JSON strings)
  var dirty = false, rev = 0, saveT = null, saving = false;
  var state = { range: "month", dateFrom: "", dateTo: "", adminId: "all" };
  var lastRes = null, lastAt = 0, seq = 0, ctl = null, metric = "leads", tableMode = false;
  var srcSlots = {}, srcCount = 0;
  var firstRender = true;

  function cur() { return dashboards.filter(function (d) { return d.id === activeId; })[0] || dashboards[0] || null; }
  function canEdit() { var d = cur(); return !!(d && d.mine); }
  function sanitize(list) {
    return (list || []).filter(function (i) { return i && CAT[i.id] && W[i.id]; }).map(function (i) { return { id: i.id, w: i.w }; });
  }

  (function restore() {
    var saved = {};
    try { saved = JSON.parse(localStorage.getItem(KEY) || "{}") || {}; } catch (e) { saved = {}; }
    if (saved.range && RANGE_LABEL[saved.range]) state.range = saved.range;
    if (state.range === "custom") {
      if (ymd(saved.dateFrom) && ymd(saved.dateTo) && saved.dateFrom <= saved.dateTo) { state.dateFrom = saved.dateFrom; state.dateTo = saved.dateTo; }
      else state.range = "month";
    }
    var sel = $("dbAdmin");
    if (sel && saved.adminId && Array.prototype.some.call(sel.options, function (o) { return o.value === String(saved.adminId); })) state.adminId = String(saved.adminId);
  })();
  function persist() { try { localStorage.setItem(KEY, JSON.stringify(state)); } catch (e) { /* private mode */ } }

  /* ======================================================================================
     WIDGET HELPERS
     ====================================================================================== */
  function buildBuckets(res) {
    var f = ymd(res.range.from), t = ymd(res.range.to);
    if (!f || !t) return null;
    var fd = Date.UTC(f.y, f.m - 1, f.d), td = Date.UTC(t.y, t.m - 1, t.d);
    if (td < fd) return null;
    var monthly = Math.round((td - fd) / 864e5) > 60;
    var sample = null; // the server decides daily vs monthly; trust its keys when they disagree with our guess
    [res.leads.trend, res.earnings.trend].forEach(function (o) { var k = Object.keys(arr(o))[0]; if (k && !sample) sample = k; });
    if (sample) monthly = sample.length === 7;
    var keys = [], labels = [];
    if (monthly) {
      var y = f.y, m = f.m;
      while (y < t.y || (y === t.y && m <= t.m)) { keys.push(y + "-" + pad(m)); labels.push(MON[m - 1] + " " + y); if (++m > 12) { m = 1; y++; } }
    } else {
      for (var ms = fd; ms <= td; ms += 864e5) { var d = new Date(ms); keys.push(d.toISOString().slice(0, 10)); labels.push(d.getUTCDate() + " " + MON[d.getUTCMonth()]); }
    }
    return { keys: keys, labels: labels };
  }
  function series(b, obj) { obj = arr(obj); return b ? b.keys.map(function (k) { return Number(obj[k]) || 0; }) : []; }
  function hexA(hex, a) { var n = parseInt(hex.slice(1), 16); return "rgba(" + (n >> 16) + "," + ((n >> 8) & 255) + "," + (n & 255) + "," + a + ")"; }

  function sparkSvg(vals, color, uid) {
    var w = 120, h = 38, p = 4, n = vals.length;
    var flat = '<svg viewBox="0 0 120 38" preserveAspectRatio="none" aria-hidden="true"><line x1="0" y1="33" x2="120" y2="33" stroke="#E3E5EF" stroke-width="2" stroke-dasharray="3 4" vector-effect="non-scaling-stroke"/></svg>';
    if (n < 2) return flat;
    var max = Math.max.apply(null, vals);
    if (!(max > 0)) return flat;
    var pts = vals.map(function (v, i) { return [(i * w / (n - 1)).toFixed(1), (h - p - (v / max) * (h - p * 2)).toFixed(1)]; });
    var line = "M" + pts.map(function (q) { return q[0] + "," + q[1]; }).join(" L");
    var area = line + " L" + w + "," + h + " L0," + h + " Z";
    return '<svg viewBox="0 0 120 38" preserveAspectRatio="none" aria-hidden="true">' +
      '<defs><linearGradient id="' + uid + '" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' + color + '" stop-opacity=".22"/><stop offset="1" stop-color="' + color + '" stop-opacity="0"/></linearGradient></defs>' +
      '<path d="' + area + '" fill="url(#' + uid + ')"/>' +
      '<path d="' + line + '" fill="none" stroke="' + color + '" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"/></svg>';
  }
  function deltaPill(cur, prev, pct, inverse, fmt) {
    var title = prev == null ? "" : ' title="Previous period: ' + esc(fmt ? fmt(prev) : num(prev)) + '"';
    if (prev != null && Number(prev) === 0) {
      if (!(Number(cur) > 0)) return '<span class="db-delta flat"' + title + ">No change</span>";
      return '<span class="db-delta new"' + title + ">New</span>";
    }
    var p = Number(pct) || 0;
    if (p === 0) return '<span class="db-delta flat"' + title + ">0%</span>";
    var up = p > 0, good = inverse ? !up : up;
    return '<span class="db-delta ' + (good ? "up" : "down") + '"' + title + '><i class="bi bi-arrow-' + (up ? "up" : "down") + '-short"></i>' + Math.abs(p) + "%</span>";
  }
  function fmtVal(kind, v) { return kind === "money" ? money(v) : kind === "pct" ? trim2(v) + "%" : num(v); }
  function kpiCard(o) {
    var tag = o.href ? "a" : "div";
    return "<" + tag + ' class="db-kpi' + (o.compact ? " is-compact" : "") + '"' + (o.href ? ' href="' + esc(o.href) + '"' : "") + ">" +
      '<div class="db-kpi-top"><span class="db-kpi-ic" style="background:' + o.bg + ";color:" + o.color + '"><i class="bi bi-' + o.icon + '"></i></span>' +
      '<span class="db-kpi-label">' + esc(o.label) + "</span>" + (o.href ? '<i class="bi bi-arrow-right db-kpi-go"></i>' : "") + "</div>" +
      '<div class="db-kpi-val" data-count="' + (Number(o.value) || 0) + '" data-fmt="' + o.fmt + '">' + fmtVal(o.fmt, o.value) + "</div>" +
      '<div class="db-kpi-meta">' + (o.meta || "") + "</div>" +
      (o.spark ? '<div class="db-kpi-spark">' + sparkSvg(o.spark, o.color, "dbsp_" + o.id) + "</div>" : "") +
      "</" + tag + ">";
  }
  function countUp(el) {
    var to = Number(el.dataset.count), kind = el.dataset.fmt, t0 = null, dur = 650;
    if (!isFinite(to) || to === 0) return;
    function step(ts) {
      if (t0 === null) t0 = ts;
      var k = Math.min(1, (ts - t0) / dur), e = 1 - Math.pow(1 - k, 3);
      el.textContent = fmtVal(kind, kind === "money" ? to * e : Math.round(to * e));
      if (k < 1) requestAnimationFrame(step); else el.textContent = fmtVal(kind, to);
    }
    requestAnimationFrame(step);
  }

  /* ======================================================================================
     WIDGET REGISTRY — every key must exist in config/dashboard.php.
       shell(def)        → html shown instantly (skeleton) when the widget is mounted
       render(el, res, ctx)  → fills it with data      (el = the widget body, ctx = {b: buckets, animate})
       bind(el)          → optional, wire events once after mount
     ====================================================================================== */
  var SKEL_KPI = '<div class="db-kpi"><div class="db-skel" style="height:30px;width:60%"></div><div class="db-skel" style="height:30px;width:40%;margin-top:10px"></div><div class="db-skel" style="height:38px;margin-top:10px"></div></div>';
  function panel(title, hint, right, bodyId, bodyHtml, cardId) {
    return '<div class="db-card"' + (cardId ? ' id="' + cardId + '"' : "") + '><div class="db-card-head"><h2>' + title + "</h2>" + (hint || "") + (right ? '<div class="right">' + right + "</div>" : "") + '</div><div class="db-card-body" id="' + bodyId + '">' + bodyHtml + "</div></div>";
  }
  var SKEL_TALL = '<div class="db-skel-row tall"></div>';
  var SKEL_ROWS = '<div class="db-skel-row"></div><div class="db-skel-row"></div><div class="db-skel-row"></div>';
  function more(href, label) { return href ? '<a class="more" href="' + esc(href) + '">' + label + "</a>" : ""; }

  var KPI = {
    kpi_leads: function (r, b) { var L = r.leads; return { href: U.leads, icon: "person-lines-fill", bg: "#EEF2FF", color: "#4338CA", label: "New leads", fmt: "int", value: L.total_in_range, spark: series(b, L.trend),
      meta: deltaPill(L.total_in_range, L.previous_total, L.change_pct, false) + " <span>vs previous period</span>" }; },
    kpi_converted: function (r, b) { var L = r.leads; return { href: U.leads, icon: "trophy", bg: "#E8F8EE", color: "#008a17", label: "Converted", fmt: "int", value: L.converted_in_range, spark: series(b, L.converted_trend),
      meta: '<span class="db-delta ' + (L.conversion_rate > 0 ? "up" : "flat") + '" style="padding-left:8px">' + L.conversion_rate + "%</span> <span>conversion rate</span>" }; },
    kpi_revenue: function (r, b) { var E = r.earnings; return { href: U.billing, icon: "cash-stack", bg: "#E3EEFC", color: "#1757ac", label: "Revenue", fmt: "money", value: E.total_earning, spark: series(b, E.trend),
      meta: deltaPill(E.total_earning, E.previous_total, E.change_pct, false, money) + " <span>" + num(E.invoice_count) + " " + plural(E.invoice_count, "invoice") + "</span>" }; },
    kpi_tasks_done: function (r, b) { var T = r.tasks; return { href: U.tasks, icon: "check2-square", bg: "#E8F8EE", color: "#0F7A35", label: "Tasks completed", fmt: "int", value: T.completed, spark: series(b, T.trend),
      meta: deltaPill(T.completed, T.previous_completed, T.change_pct, false) + " <span>vs previous period</span>" }; },
    kpi_reminders: function (r) { var R = r.reminders; return { compact: true, href: U.reminders, icon: "bell", bg: "#FEF3E2", color: "#D97706", label: "Open reminders", fmt: "int", value: R.open,
      meta: (R.overdue > 0 ? '<span class="db-delta down" style="padding-left:8px">' + num(R.overdue) + " overdue</span>" : '<span class="db-delta up" style="padding-left:8px">None overdue</span>') + " <span>" + num(R.due_today) + " today</span>" }; },
    kpi_ads: function (r, b) { var A = r.ad_leads; return { compact: true, href: cfg.isSuperAdmin ? U.meta : "", icon: "facebook", bg: "#E3F6FA", color: "#0E7490", label: "Ad leads (Meta)", fmt: "int", value: A.total, spark: series(b, A.trend),
      meta: "<span>" + A.conversion_rate + "% converted</span>" }; },
    kpi_avg_invoice: function (r) { var E = r.earnings; return { compact: true, href: U.billing, icon: "receipt", bg: "#EEF2FF", color: "#4338CA", label: "Avg. invoice value", fmt: "money", value: E.avg_invoice_value,
      meta: "<span>across " + num(E.invoice_count) + " " + plural(E.invoice_count, "invoice") + "</span>" }; },
    kpi_tasks_overdue: function (r) { var T = r.tasks; return { compact: true, href: U.tasks, icon: "exclamation-triangle", bg: T.overdue > 0 ? "#FCEAEA" : "#EFF0F6", color: T.overdue > 0 ? "#DC2626" : "#767B91", label: "Tasks overdue", fmt: "int", value: T.overdue,
      meta: "<span>of " + num(T.total) + " " + plural(T.total, "task") + " in range</span>" }; },
  };

  var W = {};
  Object.keys(KPI).forEach(function (id) {
    W[id] = {
      shell: function () { return SKEL_KPI; },
      render: function (el, res, ctx) {
        var o = KPI[id](res, ctx.b); o.id = id;
        el.innerHTML = kpiCard(o);
        if (ctx.animate && !REDUCE) Array.prototype.forEach.call(el.querySelectorAll(".db-kpi-val[data-count]"), countUp);
      },
    };
  });

  /* ---- trend ---- */
  var METRICS = {
    leads: { label: "New leads", color: "#4338CA", fmt: num, tick: function (v) { return num(v); },
      get: function (r) { return r.leads.trend; }, total: function (r) { return r.leads.total_in_range; },
      delta: function (r) { return deltaPill(r.leads.total_in_range, r.leads.previous_total, r.leads.change_pct, false); } },
    converted: { label: "Converted leads", color: "#008a17", fmt: num, tick: function (v) { return num(v); },
      get: function (r) { return r.leads.converted_trend; }, total: function (r) { return r.leads.converted_in_range; },
      delta: function (r) { return '<span class="db-delta ' + (r.leads.conversion_rate > 0 ? "up" : "flat") + '" style="padding-left:8px">' + r.leads.conversion_rate + "% conversion</span>"; } },
    revenue: { label: "Revenue", color: "#1757ac", fmt: money, tick: compactMoney,
      get: function (r) { return r.earnings.trend; }, total: function (r) { return r.earnings.total_earning; },
      delta: function (r) { return deltaPill(r.earnings.total_earning, r.earnings.previous_total, r.earnings.change_pct, false, money); } },
  };
  var crosshair = {
    id: "dbCross",
    afterDatasetsDraw: function (chart) {
      var a = chart.tooltip && chart.tooltip.getActiveElements ? chart.tooltip.getActiveElements() : [];
      if (!a.length) return;
      var x = a[0].element.x, ctx = chart.ctx, ar = chart.chartArea;
      ctx.save(); ctx.beginPath(); ctx.moveTo(x, ar.top); ctx.lineTo(x, ar.bottom);
      ctx.lineWidth = 1; ctx.strokeStyle = "rgba(118,123,145,.45)"; ctx.setLineDash([3, 3]); ctx.stroke(); ctx.restore();
    },
  };
  W.trend = {
    shell: function () {
      return '<div class="db-card" id="dbTrendCard"><div class="db-card-head"><h2>Performance trend</h2><div class="right">' +
        '<div class="db-seg" id="dbTrendTabs" role="tablist" aria-label="Metric">' +
        '<button type="button" data-metric="leads" role="tab">Leads</button><button type="button" data-metric="converted" role="tab">Converted</button><button type="button" data-metric="revenue" role="tab">Revenue</button></div>' +
        '<button type="button" class="db-btn is-icon" id="dbTrendTableBtn" title="Show as table" aria-label="Toggle table view" style="height:30px;width:30px"><i class="bi bi-table"></i></button></div></div>' +
        '<div class="db-trend-sum"><span class="big" id="dbTrendBig">&mdash;</span><span class="lbl" id="dbTrendLbl"></span></div>' +
        '<div class="db-chart-box"><canvas id="dbTrendChart" role="img" aria-label="Trend chart"></canvas></div><div class="db-table-view" id="dbTrendTable"></div></div>';
    },
    bind: function (el) {
      var tabs = el.querySelector("#dbTrendTabs");
      function paintTabs() {
        Array.prototype.forEach.call(tabs.children, function (x) { var on = x.dataset.metric === metric; x.classList.toggle("is-on", on); x.setAttribute("aria-selected", on ? "true" : "false"); });
        var tb = el.querySelector("#dbTrendTableBtn");
        tb.title = tableMode ? "Show as chart" : "Show as table";
        tb.querySelector("i").className = "bi bi-" + (tableMode ? "bar-chart-line" : "table");
      }
      paintTabs();
      tabs.addEventListener("click", function (e) {
        var b = e.target.closest("[data-metric]"); if (!b) return;
        metric = b.dataset.metric; paintTabs(); if (lastRes) W.trend.render(el, lastRes, { b: buildBuckets(lastRes), animate: true });
      });
      el.querySelector("#dbTrendTableBtn").addEventListener("click", function () {
        tableMode = !tableMode; paintTabs(); if (lastRes) W.trend.render(el, lastRes, { b: buildBuckets(lastRes), animate: true });
      });
    },
    render: function (el, res, ctx) {
      var m = METRICS[metric], b = ctx.b;
      var data = series(b, m.get(res)), labels = b ? b.labels : [];
      $("dbTrendBig").textContent = m.fmt(m.total(res));
      $("dbTrendLbl").innerHTML = esc(m.label) + " · " + esc(res.range.label) + " &nbsp;" + m.delta(res);
      $("dbTrendCard").classList.toggle("is-table", tableMode);
      var rows = labels.map(function (l, i) { return "<tr><td>" + esc(l) + "</td><td>" + esc(m.fmt(data[i])) + "</td></tr>"; }).join("");
      $("dbTrendTable").innerHTML = labels.length
        ? "<table><thead><tr><th>Period</th><th>" + esc(m.label) + "</th></tr></thead><tbody>" + rows + "</tbody></table>"
        : empty("bar-chart", "No data for this range");
      var cv = $("dbTrendChart");
      cv.setAttribute("aria-label", m.label + " trend for " + res.range.label + ": total " + m.fmt(m.total(res)));
      var old = typeof Chart !== "undefined" && Chart.getChart ? Chart.getChart(cv) : null;
      if (old) old.destroy();
      if (typeof Chart === "undefined" || tableMode || !labels.length) return;
      var c2 = cv.getContext("2d"), h = cv.parentNode.clientHeight || 260;
      var grad = c2.createLinearGradient(0, 0, 0, h);
      grad.addColorStop(0, hexA(m.color, 0.22)); grad.addColorStop(1, hexA(m.color, 0));
      new Chart(cv, {
        type: "line",
        data: { labels: labels, datasets: [{ data: data, borderColor: m.color, backgroundColor: grad, fill: true, borderWidth: 2, tension: 0.3,
          pointRadius: data.length > 31 ? 0 : 3, pointHoverRadius: 5, pointBackgroundColor: "#fff", pointBorderColor: m.color, pointBorderWidth: 2 }] },
        options: {
          responsive: true, maintainAspectRatio: false,
          animation: ctx.animate && !REDUCE ? { duration: 450 } : false,
          interaction: { mode: "index", intersect: false },
          plugins: { legend: { display: false },
            tooltip: { backgroundColor: "#1E2233", padding: 10, displayColors: false, titleFont: { size: 12 }, bodyFont: { size: 13, weight: "600" },
              callbacks: { label: function (c) { return m.label + ": " + m.fmt(c.parsed.y); } } } },
          scales: {
            x: { grid: { display: false }, border: { display: false }, ticks: { maxTicksLimit: 8, maxRotation: 0, font: { size: 11 }, color: "#767B91" } },
            y: { beginAtZero: true, grid: { color: "#F0F1F7" }, border: { display: false }, ticks: { precision: 0, maxTicksLimit: 5, font: { size: 11 }, color: "#767B91", callback: function (v) { return m.tick(v); } } },
          },
        },
        plugins: [crosshair],
      });
    },
  };

  /* ---- today's focus ---- */
  function dueDate(r) {
    var p = ymd(r.reminder_date); if (!p) return null;
    var t = /^(\d{1,2}):(\d{2})/.exec(String(r.reminder_time || ""));
    return new Date(p.y, p.m - 1, p.d, t ? +t[1] : 23, t ? +t[2] : 59);
  }
  W.focus = {
    shell: function (def) {
      return '<div class="db-card"><div class="db-card-head"><h2>Today&rsquo;s focus</h2><span class="hint">Needs your attention</span></div><div class="db-card-body">' +
        '<div class="db-focus-tiles" id="dbFocusTiles"><div class="db-skel-row"></div><div class="db-skel-row"></div></div>' +
        '<div class="db-sec-title">Next reminders</div><div id="dbReminders"><div class="db-skel-row"></div><div class="db-skel-row"></div></div>' +
        '<div class="text-end mt-2"><a style="font-size:12.5px;font-weight:700;color:var(--primary)" href="' + esc(U.reminders || "#") + '">All reminders &rarr;</a></div></div></div>';
    },
    render: function (el, res) {
      var R = res.reminders, T = res.tasks;
      function tile(href, n, label, icon, tone, tip) {
        return '<a class="db-tile ' + (n > 0 ? tone : "is-ok") + '" href="' + esc(href) + '"' + (tip ? ' title="' + esc(tip) + '"' : "") + '><span class="n">' + num(n) + '</span><span class="t"><i class="bi bi-' + icon + '"></i>' + esc(label) + "</span></a>";
      }
      $("dbFocusTiles").innerHTML =
        tile(U.reminders, R.overdue, "Late reminders", "alarm", "is-alert") +
        tile(U.reminders, R.due_today, "Due today", "calendar-event", "is-warn") +
        tile(U.tasks, T.overdue, "Late tasks", "exclamation-triangle", "is-alert", "Tasks created in the selected date range") +
        tile(U.reminders, R.open, "Open reminders", "bell", "is-ok");
      var list = (res.upcoming_reminders || []).slice(0, 5), now = new Date();
      if (!list.length) { $("dbReminders").innerHTML = empty("check2-circle", "All caught up", "No scheduled reminders."); return; }
      $("dbReminders").innerHTML = list.map(function (r) {
        var due = dueDate(r), cls = "", chip = "";
        if (due) {
          var diff = now - due, p = ymd(r.reminder_date);
          var isToday = p && p.y === now.getFullYear() && p.m === now.getMonth() + 1 && p.d === now.getDate();
          if (diff > 0) { var mins = Math.round(diff / 60000); chip = mins < 60 ? mins + "m late" : mins < 1440 ? Math.round(mins / 60) + "h late" : Math.round(mins / 1440) + "d late"; cls = "late"; }
          else if (isToday) { chip = "Today " + fmtTime(r.reminder_time); cls = "today"; }
          else chip = fmtDay(r.reminder_date) + (r.reminder_time ? " · " + fmtTime(r.reminder_time) : "");
        }
        var lead = r.lead || {}, lid = r.lead_id || lead.id, tag = lid ? "a" : "div";
        return "<" + tag + ' class="db-row"' + (lid ? ' href="' + esc(leadUrl(lid)) + '"' : "") + '><span class="db-rem-ic ' + cls + '"><i class="bi bi-' + (cls === "late" ? "alarm" : "clock") + '"></i></span>' +
          '<div class="grow"><div class="db-row-t">' + esc(r.note || "Follow up") + '</div><div class="db-row-s">' + esc(lead.customer_name || "") + "</div></div>" +
          '<span class="db-when ' + cls + '">' + esc(chip) + "</span></" + tag + ">";
      }).join("");
    },
  };

  /* ---- pipeline ---- */
  W.pipeline = {
    shell: function () { return panel("Lead pipeline", '<span class="hint" id="dbPipeHint">New leads by type</span>', "", "dbPipeline", SKEL_TALL); },
    render: function (el, res) {
      var L = res.leads, by = arr(L.by_type);
      var total = TYPES.reduce(function (s, t) { return s + (Number(by[t.k]) || 0); }, 0);
      $("dbPipeHint").textContent = "New leads by type · " + res.range.label;
      if (!total) { $("dbPipeline").innerHTML = empty("funnel", "No new leads in this range", "Try a wider date range."); return; }
      var stack = TYPES.map(function (t) { var n = Number(by[t.k]) || 0; return n ? '<i style="flex-grow:' + n + ";background:" + t.c + '" title="' + t.k + ": " + n + '"></i>' : ""; }).join("");
      var rows = TYPES.map(function (t) {
        var n = Number(by[t.k]) || 0, p = total ? Math.round(n / total * 100) : 0;
        return '<div class="db-pipe-row"><span class="nm"><i style="background:' + t.c + '"></i>' + t.k + '</span><div class="db-track"><b style="width:' + p + "%;background:" + t.c + '"></b></div><span class="v">' + num(n) + "<small>" + p + "%</small></span></div>";
      }).join("");
      $("dbPipeline").innerHTML = '<div class="db-stack" role="img" aria-label="Lead type split">' + stack + "</div>" + rows +
        '<div class="db-pipe-foot"><span><b>' + L.conversion_rate + '%</b>conversion rate</span><span>' + num(L.total_all_time) + " leads all-time</span></div>";
    },
  };

  /* ---- sources donut ---- */
  function slotFor(name) {
    if (!(name in srcSlots)) { if (srcCount < SRC_COLORS.length) srcSlots[name] = srcCount++; else return -1; }
    return srcSlots[name];
  }
  W.sources = {
    shell: function () { return panel("Leads by source", "", "", "dbSources", SKEL_TALL); },
    render: function (el, res) {
      var by = arr(res.leads.by_source), names = Object.keys(by).sort(function (a, b) { return by[b] - by[a]; });
      var total = names.reduce(function (s, k) { return s + (Number(by[k]) || 0); }, 0), box = $("dbSources");
      var old = $("dbDonut") && typeof Chart !== "undefined" && Chart.getChart ? Chart.getChart($("dbDonut")) : null;
      if (old) old.destroy();
      if (!total) { box.innerHTML = empty("diagram-3", "No leads in this range"); return; }
      var items = [], other = 0;
      names.forEach(function (n) { var s = slotFor(n), v = Number(by[n]) || 0; if (s < 0) other += v; else items.push({ name: n, v: v, c: SRC_COLORS[s] }); });
      if (other) items.push({ name: "Other", v: other, c: OTHER_COLOR });
      box.innerHTML = '<div class="db-donut-wrap"><canvas id="dbDonut" role="img" aria-label="Leads by source"></canvas><div class="db-donut-c"><b>' + num(total) + "</b><span>" + plural(total, "lead") + "</span></div></div>" +
        '<div class="db-legend">' + items.map(function (i) {
          return '<div class="li"><i style="background:' + i.c + '"></i><span class="nm" title="' + esc(i.name) + '">' + esc(i.name) + '</span><span class="ct">' + num(i.v) + '</span><span class="pc">' + Math.round(i.v / total * 100) + "%</span></div>";
        }).join("") + "</div>";
      if (typeof Chart === "undefined") return;
      new Chart($("dbDonut"), {
        type: "doughnut",
        data: { labels: items.map(function (i) { return i.name; }), datasets: [{ data: items.map(function (i) { return i.v; }), backgroundColor: items.map(function (i) { return i.c; }), borderColor: "#fff", borderWidth: 2, hoverOffset: 4 }] },
        options: { responsive: true, maintainAspectRatio: false, cutout: "72%", animation: REDUCE ? false : { duration: 450 },
          plugins: { legend: { display: false }, tooltip: { backgroundColor: "#1E2233", padding: 9, callbacks: { label: function (c) { return " " + c.label + ": " + num(c.parsed) + " (" + Math.round(c.parsed / total * 100) + "%)"; } } } } },
      });
    },
  };

  /* ---- billing ---- */
  W.billing = {
    shell: function () { return panel("Billing snapshot", "", more(U.billing, "Open"), "dbBilling", SKEL_TALL); },
    render: function (el, res) {
      var E = res.earnings;
      function row(icon, bg, color, name, count, amt) {
        return '<div class="db-bill"><span class="ic" style="background:' + bg + ";color:" + color + '"><i class="bi bi-' + icon + '"></i></span><div><div class="nm">' + name + '</div><div class="ct">' + num(count) + " " + plural(count, "document") + '</div></div><span class="amt">' + money(amt) + "</span></div>";
      }
      $("dbBilling").innerHTML =
        row("receipt", "#E8F8EE", "#0F7A35", "Invoices", E.invoice_count, E.total_earning) +
        row("file-earmark-text", "#E3EEFC", "#1757ac", "Quotations", E.quotation_count, E.quotation_value) +
        row("file-earmark-ruled", "#EEEAFE", "#6a4ce2", "Proforma", E.pi_count, E.pi_value) +
        '<div class="db-pipe-foot"><span>Only invoices count as revenue.</span></div>';
    },
  };

  /* ---- ads ---- */
  W.ads = {
    shell: function () { return panel("Ad leads funnel", '<span class="hint">Meta / Facebook Lead Ads</span>', cfg.isSuperAdmin ? more(U.meta, "Open") : "", "dbAds", SKEL_TALL); },
    render: function (el, res) {
      var A = res.ad_leads, tot = A.total;
      if (!tot) { $("dbAds").innerHTML = empty("megaphone", "No ad leads in this range"); return; }
      var parts = [["Converted", A.converted, "#008a17"], ["Pending", A.pending, "#f2a600"], ["Discarded", A.discarded, "#ec4647"]];
      $("dbAds").innerHTML =
        '<div><span style="font-size:26px;font-weight:800">' + A.conversion_rate + '%</span> <span class="fs-12 text-muted-2">of ad leads converted</span></div>' +
        '<div class="db-stack" style="margin-top:10px" role="img" aria-label="Ad lead outcomes">' + parts.map(function (p) { return p[1] ? '<i style="flex-grow:' + p[1] + ";background:" + p[2] + '"></i>' : ""; }).join("") + "</div>" +
        '<div class="db-ads"><div class="c"><b>' + num(tot) + '</b><span>Received</span></div>' +
        parts.map(function (p) { return '<div class="c"><b>' + num(p[1]) + '</b><span><i style="background:' + p[2] + '"></i>' + p[0] + "</span></div>"; }).join("") + "</div>";
    },
  };

  /* ---- top customers ---- */
  W.top_customers = {
    shell: function () { return panel("Top customers", '<span class="hint">By invoiced revenue</span>', "", "dbTop", SKEL_TALL); },
    render: function (el, res) {
      var list = res.top_customers || [];
      if (!list.length) { $("dbTop").innerHTML = empty("people", "No invoiced customers in this range"); return; }
      var max = Math.max.apply(null, list.map(function (c) { return c.total; })) || 1;
      $("dbTop").innerHTML = list.map(function (c, i) {
        return '<div class="db-row"><span class="fw-600 text-muted-2" style="width:18px;text-align:center">' + (i + 1) + '</span><div class="grow"><div class="db-row-t">' + esc(c.name) + '</div><div class="db-track" style="margin-top:6px;height:6px"><b style="width:' + Math.max(3, c.total / max * 100) + '%;background:#1757ac"></b></div></div>' +
          '<div style="text-align:right"><div class="amt">' + money(c.total) + '</div><div class="db-row-s">' + num(c.invoices) + " " + plural(c.invoices, "invoice") + "</div></div></div>";
      }).join("");
    },
  };

  /* ---- recent leads / invoices ---- */
  W.recent_leads = {
    shell: function () { return panel("Recent leads", "", more(U.leads, "View all"), "dbRecentLeads", SKEL_ROWS); },
    render: function (el, res) {
      var list = res.recent_leads || [];
      if (!list.length) { $("dbRecentLeads").innerHTML = empty("person-plus", "No leads yet", "Create your first lead from the Create menu."); return; }
      $("dbRecentLeads").innerHTML = list.map(function (l) {
        return '<a class="db-row" href="' + esc(leadUrl(l.id)) + '">' + avatar(l.customer_name) + '<div class="grow"><div class="db-row-t">' + esc(l.customer_name) + '</div><div class="db-row-s">' + esc(l.product_name || "") + "</div></div>" + typeBadge(l.lead_type) + "</a>";
      }).join("");
    },
  };
  W.recent_bills = {
    shell: function () { return panel("Recent invoices", "", more(U.billing, "View all"), "dbRecentBills", SKEL_ROWS); },
    render: function (el, res) {
      var list = res.recent_bills || [];
      if (!list.length) { $("dbRecentBills").innerHTML = empty("receipt", "No invoices yet"); return; }
      $("dbRecentBills").innerHTML = list.map(function (b) {
        return '<div class="db-row"><div class="grow"><div class="db-row-t">' + esc(b.customer_name) + '</div><div class="db-row-s">' + esc(b.bill_number) + " · " + fmtDay(b.billing_date) + '</div></div><span class="amt">' + money(b.grand_total) + "</span></div>";
      }).join("");
    },
  };

  /* ---- chat & inventory ---- */
  W.inbox = {
    shell: function () { return panel("Chat &amp; inventory", "", more(U.chat, "Open chat"), "dbInbox", SKEL_TALL); },
    render: function (el, res) {
      var C = res.chats, I = res.inventory || {};
      $("dbInbox").innerHTML = '<div class="db-mini">' +
        '<div class="c"><b>' + num(C.total) + "</b><span>Conversations</span></div>" +
        '<div class="c ' + (C.escalated > 0 ? "hot" : "") + '"><b>' + num(C.escalated) + "</b><span>Escalated</span></div>" +
        '<div class="c"><b>' + num(C.unassigned) + "</b><span>Unassigned</span></div>" +
        '<div class="c"><b>' + num(C.ai_handled) + "</b><span>Handled by AI</span></div>" +
        '<div class="c"><b>' + num(C.human_handled) + "</b><span>Handled by team</span></div>" +
        '<div class="c"><b>' + num(I.products_tracked || 0) + "</b><span>Products in stock</span></div></div>";
    },
  };

  /* ---- leaderboard ---- */
  W.leaderboard = {
    shell: function () { return panel("Team leaderboard", '<span class="hint" id="dbLbRange"></span>', "", "dbLb", SKEL_ROWS); },
    render: function (el, res) {
      var box = $("dbLb");
      $("dbLbRange").textContent = res.range.label;
      if (!res.is_super_admin) { box.innerHTML = empty("lock", "Super admins only"); return; }
      if (res.scoped_admin_id !== null) { box.innerHTML = empty("people", "Showing one person", "Choose “All team” above to compare everyone."); return; }
      var lb = res.leaderboard || [];
      if (!lb.length) { box.innerHTML = empty("people", "No team data yet"); return; }
      var maxE = Math.max.apply(null, lb.map(function (a) { return a.earning; })) || 1;
      box.style.overflowX = "auto";
      box.innerHTML = '<table class="db-lb"><thead><tr><th></th><th>Team member</th><th class="r">Leads</th><th class="r">Revenue</th><th class="r hide-sm">Tasks done</th></tr></thead><tbody>' +
        lb.map(function (a, i) {
          return '<tr><td class="rk ' + (i < 3 ? "m" + (i + 1) : "") + '">' + (i === 0 ? '<i class="bi bi-trophy-fill"></i>' : i + 1) + "</td>" +
            '<td><div class="who">' + avatar(a.name, true) + '<div><div class="fw-600">' + esc(a.name) + "</div>" + (a.role === "super_admin" ? '<div class="fs-12 text-muted-2">Super admin</div>' : "") + "</div></div></td>" +
            '<td class="r">' + num(a.leads) + '</td><td class="r"><div class="fw-600">' + money(a.earning) + '</div><div class="bar"><b style="width:' + (a.earning / maxE * 100) + '%"></b></div></td><td class="r hide-sm">' + num(a.tasks_completed) + "</td></tr>";
        }).join("") + "</tbody></table>";
    },
  };

  /* ======================================================================================
     GRID — mounting, rendering, layout changes
     ====================================================================================== */
  function destroyCharts() {
    if (typeof Chart === "undefined" || !Chart.getChart) return;
    ["dbTrendChart", "dbDonut"].forEach(function (id) { var c = $(id) && Chart.getChart($(id)); if (c) c.destroy(); });
  }
  function widgetEl(id) { return grid.querySelector('.db-w[data-w="' + id + '"]'); }
  function bodyOf(el) { return el.querySelector(".db-w-body"); }
  function setSpan(el, w) { el.dataset.span = w; el.style.setProperty("--span", w); }

  function mountWidget(item) {
    var def = CAT[item.id], impl = W[item.id];
    if (!def || !impl) return null;
    var el = document.createElement("div");
    el.className = "db-w"; el.dataset.w = item.id; setSpan(el, item.w);
    el.innerHTML = '<div class="db-w-body">' + impl.shell(def) + "</div>";
    if (impl.bind) impl.bind(bodyOf(el));
    emit("mount", el, item, def);
    return el;
  }
  function paintEmpty() {
    var box = $("dbEmpty"); if (!box) return;
    box.hidden = layout.length > 0;
    var add = $("dbEmptyAdd"), reset = $("dbEmptyReset");
    if (add) add.hidden = !(boot.can_custom && canEdit());
    if (reset) reset.hidden = !canEdit();
  }
  function mountGrid() {
    destroyCharts();
    grid.innerHTML = "";
    layout.forEach(function (item) { var el = mountWidget(item); if (el) grid.appendChild(el); });
    paintEmpty();
    emit("mounted");
  }
  function renderWidget(id, res, ctx) {
    var el = widgetEl(id); if (!el) return;
    try { W[id].render(bodyOf(el), res, ctx); }
    catch (e) {
      if (window.console) console.error("dashboard widget “" + id + "” failed", e);
      bodyOf(el).innerHTML = '<div class="db-card"><div class="db-card-body">' + empty("exclamation-octagon", "This widget could not be drawn", "Refresh to try again.") + "</div></div>";
    }
  }
  function render(res) {
    var ctx = { b: buildBuckets(res), animate: firstRender };
    var who = res.scoped_admin_name ? " · " + res.scoped_admin_name : res.is_super_admin ? " · All team" : "";
    $("dbRangeSubtitle").textContent = "Showing " + res.range.label + who;
    paintUpdated();
    layout.forEach(function (i) { renderWidget(i.id, res, ctx); });
    firstRender = false;
    root.classList.remove("is-first");
    emit("rendered", res);
  }
  function needs(id) { return layout.some(function (i) { return i.id === id; }); }

  /* ---- layout mutations (the builder / custom files call these) ---- */
  function snapshot() { history.push(JSON.stringify(layout)); if (history.length > 30) history.shift(); emit("history", history.length); }
  function changed() { rev++; dirty = true; emit("change", layout); scheduleSave(); paintEmpty(); }

  function reorder(ids) {
    var map = {}; layout.forEach(function (i) { map[i.id] = i; });
    var next = ids.filter(function (id) { return map[id]; }).map(function (id) { return map[id]; });
    if (next.length !== layout.length || next.every(function (i, n) { return i === layout[n]; })) return false;
    snapshot(); layout = next; changed(); return true;
  }
  function resize(id, w, preview) {
    var it = layout.filter(function (i) { return i.id === id; })[0], el = widgetEl(id);
    if (!it || !el || it.w === w) return false;
    if (preview) { setSpan(el, w); return true; }
    snapshot(); it.w = w; setSpan(el, w); changed(); return true;
  }
  function add(id) {
    if (!CAT[id] || !W[id] || needs(id) || !boot.can_custom || !canEdit()) return null;
    snapshot();
    var item = { id: id, w: CAT[id].w };
    layout.push(item);
    var el = mountWidget(item); grid.appendChild(el);
    if (lastRes) { renderWidget(id, lastRes, { b: buildBuckets(lastRes), animate: true }); if (id === "leaderboard") load(); }
    changed();
    return el;
  }
  function remove(id) {
    if (!needs(id) || !boot.can_custom || !canEdit()) return false;
    snapshot();
    var el = widgetEl(id);
    if (id === "trend" || id === "sources") destroyCharts();
    if (el) el.remove();
    layout = layout.filter(function (i) { return i.id !== id; });
    changed(); return true;
  }
  function undo() {
    if (!history.length) return false;
    var prev = JSON.parse(history.pop());
    layout = sanitize(prev); changed(); mountGrid(); if (lastRes) render(lastRes);
    emit("history", history.length); return true;
  }
  function resetLayout(newLayout) { // after a server-side reset / when custom swaps the whole layout
    snapshot(); layout = sanitize(newLayout); changed(); mountGrid(); if (lastRes) render(lastRes); load();
  }

  /* ---- saving ---- */
  function api(method, path, body, opt) {
    var url = (cfg.routes && cfg.routes.layouts || "") + (path || "");
    return fetch(url, {
      method: method, credentials: "same-origin", keepalive: !!(opt && opt.keepalive),
      headers: { "Content-Type": "application/json", "Accept": "application/json", "X-Requested-With": "XMLHttpRequest", "X-CSRF-TOKEN": csrf() },
      body: body ? JSON.stringify(body) : undefined,
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        if (!r.ok || j.success === false) { var e = new Error(j.message || "Request failed (" + r.status + ")"); e.status = r.status; e.code = j.code; throw e; }
        return j;
      });
    });
  }
  function saveState(s) { root.dataset.save = s; emit("savestate", s); }
  function scheduleSave() {
    if (!canEdit()) return;
    saveState("dirty"); clearTimeout(saveT); saveT = setTimeout(flush, 700);
  }
  function flush(opt) {
    clearTimeout(saveT);
    if (!dirty || !canEdit()) return Promise.resolve();
    if (saving) { saveT = setTimeout(flush, 300); return Promise.resolve(); }
    var d = cur(), myRev = rev, sent = clone(layout);
    saving = true; saveState("saving");
    return api("PATCH", "/" + d.id, { widgets: sent }, opt).then(function () {
      saving = false; d.layout = sent;
      if (rev === myRev) { dirty = false; saveState("saved"); } else scheduleSave();
    }).catch(function (e) {
      saving = false;
      if (e.status && e.status < 500 && e.status !== 429) {
        // the server refused this layout (plan changed, invalid widget…) → go back to what it has
        dirty = false; layout = sanitize(d.layout); history = []; mountGrid(); if (lastRes) render(lastRes);
        saveState("saved"); emit("history", 0);
        toast(e.message || "That change could not be saved.", "err");
      } else { saveState("error"); }
    });
  }
  window.addEventListener("pagehide", function () { if (dirty && canEdit()) flush({ keepalive: true }); });
  document.addEventListener("visibilitychange", function () { if (document.hidden && dirty) flush({ keepalive: true }); });

  /* ---- switching dashboards (custom file drives this) ---- */
  function activate(id, opts) {
    var next = dashboards.filter(function (d) { return d.id === id; })[0];
    if (!next) return false;
    var go = function () {
      activeId = next.id; layout = sanitize(next.layout); history = []; dirty = false; saveState("saved");
      try { localStorage.setItem(ACTIVE_KEY, String(activeId)); } catch (e) { /* ignore */ }
      mountGrid();
      var needLb = needs("leaderboard") && lastRes && !(lastRes.leaderboard && lastRes.leaderboard.length) && cfg.isSuperAdmin && state.adminId === "all";
      if (lastRes && !needLb) render(lastRes); else if (needLb) { if (lastRes) render(lastRes); load(); }
      emit("activate", next);
    };
    return dirty ? (flush().then(go), true) : (go(), true);
  }
  function setDashboards(list, activeToo) {
    dashboards = list.slice();
    if (activeToo != null) activeId = activeToo;
    emit("dashboards", dashboards);
  }

  /* ======================================================================================
     DATA + HEADER
     ====================================================================================== */
  function query() {
    var p = new URLSearchParams({ range: state.range });
    if (state.range === "custom") { p.set("date_from", state.dateFrom); p.set("date_to", state.dateTo); }
    if (cfg.isSuperAdmin) p.set("admin_id", state.adminId);
    if (needs("leaderboard")) p.set("leaderboard", "1");
    return p.toString();
  }
  function setBusy(on) {
    root.classList.toggle("is-busy", on);
    var b = $("dbRefresh");
    b.classList.toggle("is-spin", on);
    b.disabled = on && !lastRes ? true : false;
  }
  function banner(msg, retry) {
    var el = $("dbBanner");
    el.classList.toggle("is-on", !!msg);
    if (msg) $("dbBannerMsg").textContent = msg;
    $("dbRetry").style.display = retry === false ? "none" : "";
  }
  function failPlaceholders() {
    Array.prototype.forEach.call(grid.querySelectorAll(".db-w"), function (el) {
      var id = el.dataset.w, body = bodyOf(el);
      body.innerHTML = KPI[id] ? '<div class="db-kpi">' + empty("cloud-slash", "Couldn’t load", "") + "</div>" : '<div class="db-card"><div class="db-card-body">' + empty("cloud-slash", "Couldn’t load", "Use “Try again” above.") + "</div></div>";
    });
  }
  function load() {
    var my = ++seq;
    if (ctl) ctl.abort();
    ctl = typeof AbortController !== "undefined" ? new AbortController() : null;
    setBusy(true);
    fetch(cfg.dataUrl + "?" + query(), {
      headers: { "X-Requested-With": "XMLHttpRequest", "Accept": "application/json" }, credentials: "same-origin", signal: ctl ? ctl.signal : undefined,
    })
      .then(function (r) {
        if (r.status === 401 || r.status === 419) { var e = new Error("auth"); e.auth = true; throw e; }
        if (!r.ok) throw new Error("HTTP " + r.status);
        return r.json();
      })
      .then(function (res) {
        if (my !== seq) return;
        if (!res || !res.success) throw new Error("bad payload");
        lastRes = res; lastAt = Date.now();
        banner(null);
        render(res);
      })
      .catch(function (err) {
        if (err && err.name === "AbortError") return;
        if (my !== seq) return;
        if (err && err.auth) banner("Your session has expired — please refresh the page and sign in again.", false);
        else banner(lastRes ? "Couldn’t refresh — showing the last loaded data." : "Couldn’t load the dashboard.", true);
        if (!lastRes) failPlaceholders();
      })
      .then(function () { if (my === seq) setBusy(false); });
  }

  function paintHeader() {
    var now = new Date(), h = now.getHours();
    var hello = h < 12 ? "Good morning" : h < 17 ? "Good afternoon" : "Good evening";
    var first = String(cfg.userName || "").trim().split(/\s+/)[0];
    $("dbGreeting").textContent = hello + (first ? ", " + first : "");
    $("dbDate").textContent = DOW[now.getDay()] + ", " + now.getDate() + " " + MON[now.getMonth()] + " " + now.getFullYear();
  }
  function paintRangeButton() {
    var label = RANGE_LABEL[state.range];
    if (state.range === "custom" && state.dateFrom) label = fmtDay(state.dateFrom) + " – " + fmtDayLong(state.dateTo);
    $("dbRangeLabel").textContent = label;
    Array.prototype.forEach.call($("dbRangePop").querySelectorAll("[data-range]"), function (b) { b.classList.toggle("is-on", b.dataset.range === state.range); });
    var sel = $("dbAdmin"); if (sel) sel.value = state.adminId;
  }
  function paintUpdated() {
    if (!lastAt) return;
    var s = Math.round((Date.now() - lastAt) / 1000);
    $("dbUpdated").textContent = s < 45 ? "Updated just now" : s < 3600 ? "Updated " + Math.round(s / 60) + " min ago" : "Updated " + Math.round(s / 3600) + " h ago";
  }

  /* popovers */
  var pops = [];
  function closePops(except) { pops.forEach(function (p) { if (p.panel === except) return; p.panel.classList.remove("is-open"); p.btn.setAttribute("aria-expanded", "false"); }); }
  function bindPop(btn, panel) {
    if (typeof btn === "string") btn = $(btn);
    if (typeof panel === "string") panel = $(panel);
    if (!btn || !panel) return;
    pops.push({ btn: btn, panel: panel });
    btn.addEventListener("click", function (e) {
      e.stopPropagation();
      var open = !panel.classList.contains("is-open");
      closePops(); panel.classList.toggle("is-open", open); btn.setAttribute("aria-expanded", open ? "true" : "false");
    });
  }
  document.addEventListener("click", function (e) { if (!e.target.closest(".db-pop")) closePops(); });
  document.addEventListener("keydown", function (e) { if (e.key === "Escape") closePops(); });

  /* export */
  function csvCell(v) {
    var s = String(v == null ? "" : v);
    if (/^[=+\-@\t\r]/.test(s)) s = "'" + s; // neutralise spreadsheet formulas
    return /[",\n\r]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s;
  }
  function exportCsv() {
    if (!lastRes) return;
    var r = lastRes, L = r.leads, E = r.earnings, T = r.tasks, R = r.reminders, A = r.ad_leads, rows = [];
    rows.push(["LeadFrost dashboard export"]);
    rows.push(["Range", r.range.label, r.range.from, r.range.to]);
    rows.push(["Scope", r.scoped_admin_name || (r.is_super_admin ? "All team" : "Me")]);
    rows.push(["Generated", r.generated_at || new Date().toISOString()]);
    rows.push([]); rows.push(["Metric", "Value"]);
    [["New leads", L.total_in_range], ["Previous period leads", L.previous_total], ["Converted", L.converted_in_range], ["Conversion rate %", L.conversion_rate],
      ["Revenue (invoices)", E.total_earning], ["Invoices", E.invoice_count], ["Avg invoice value", E.avg_invoice_value],
      ["Quotations", E.quotation_count], ["Quotation value", E.quotation_value], ["Proforma", E.pi_count], ["Proforma value", E.pi_value],
      ["Tasks completed", T.completed], ["Tasks overdue", T.overdue], ["Open reminders", R.open], ["Overdue reminders", R.overdue], ["Reminders due today", R.due_today],
      ["Ad leads", A.total], ["Ad leads converted", A.converted], ["Ad leads pending", A.pending], ["Ad leads discarded", A.discarded]]
      .forEach(function (x) { if (x[1] != null) rows.push(x); });
    rows.push([]); rows.push(["Leads by type", "Count"]);
    TYPES.forEach(function (t) { rows.push([t.k, arr(L.by_type)[t.k] || 0]); });
    rows.push([]); rows.push(["Leads by source", "Count"]);
    Object.keys(arr(L.by_source)).forEach(function (k) { rows.push([k, L.by_source[k]]); });
    var b = buildBuckets(r);
    if (b) {
      var a = series(b, L.trend), c = series(b, L.converted_trend), e = series(b, E.trend);
      rows.push([]); rows.push(["Period", "New leads", "Converted", "Revenue"]);
      b.keys.forEach(function (k, i) { rows.push([k, a[i], c[i], e[i]]); });
    }
    if ((r.top_customers || []).length) { rows.push([]); rows.push(["Top customers", "Revenue", "Invoices"]); r.top_customers.forEach(function (x) { rows.push([x.name, x.total, x.invoices]); }); }
    if ((r.leaderboard || []).length) { rows.push([]); rows.push(["Team member", "Leads", "Revenue", "Tasks completed"]); r.leaderboard.forEach(function (x) { rows.push([x.name, x.leads, x.earning, x.tasks_completed]); }); }
    var text = "﻿" + rows.map(function (row) { return row.map(csvCell).join(","); }).join("\r\n");
    var d = new Date(), name = "leadfrost-dashboard-" + d.getFullYear() + "-" + pad(d.getMonth() + 1) + "-" + pad(d.getDate()) + ".csv";
    var url = URL.createObjectURL(new Blob([text], { type: "text/csv;charset=utf-8" }));
    var a1 = document.createElement("a");
    a1.href = url; a1.download = name; document.body.appendChild(a1); a1.click(); a1.remove();
    setTimeout(function () { URL.revokeObjectURL(url); }, 2000);
  }

  function setRange(range, from, to) { state.range = range; state.dateFrom = from || ""; state.dateTo = to || ""; persist(); paintRangeButton(); load(); }
  function wire() {
    bindPop("dbRangeBtn", "dbRangePop"); bindPop("dbExportBtn", "dbExportPop"); bindPop("dbCreateBtn", "dbCreatePop");
    Array.prototype.forEach.call($("dbRangePop").querySelectorAll("[data-range]"), function (b) {
      b.addEventListener("click", function () {
        if (b.dataset.range === "custom") {
          $("dbCustom").classList.toggle("is-open");
          if (!$("dbFrom").value) { $("dbFrom").value = state.dateFrom || (lastRes ? lastRes.range.from : ""); $("dbTo").value = state.dateTo || (lastRes ? lastRes.range.to : ""); }
          return;
        }
        closePops(); setRange(b.dataset.range);
      });
    });
    $("dbCustomApply").addEventListener("click", function () {
      var f = $("dbFrom").value, t = $("dbTo").value, bad = !f || !t || f > t;
      $("dbCustomErr").classList.toggle("is-on", bad);
      if (bad) return;
      closePops(); setRange("custom", f, t);
    });
    var sel = $("dbAdmin");
    if (sel) sel.addEventListener("change", function () { state.adminId = sel.value; persist(); load(); });
    $("dbRefresh").addEventListener("click", load);
    $("dbRetry").addEventListener("click", load);
    $("dbExportCsv").addEventListener("click", function () { closePops(); exportCsv(); });
    $("dbExportPrint").addEventListener("click", function () { closePops(); window.print(); });
    window.addEventListener("load", function () {
      var mail = $("dbCreateMail");
      if (mail && window.LFMail && typeof window.LFMail.open === "function") {
        mail.hidden = false;
        mail.addEventListener("click", function () { closePops(); window.LFMail.open({}); });
      }
    });
    setInterval(function () { paintUpdated(); if (!document.hidden && lastAt && Date.now() - lastAt > REFRESH_MS && !root.classList.contains("is-editing")) load(); }, 30000);
    document.addEventListener("visibilitychange", function () { if (!document.hidden && lastAt && Date.now() - lastAt > REFRESH_MS && !root.classList.contains("is-editing")) load(); });
    var eAdd = $("dbEmptyAdd"), eReset = $("dbEmptyReset");
    if (eAdd) eAdd.addEventListener("click", function () { emit("open-library"); });
    if (eReset) eReset.addEventListener("click", function () { emit("reset-request"); });
  }

  /* ----------------------------- public API ----------------------------- */
  window.LFDash = {
    cfg: cfg, boot: boot, catalog: CAT, esc: esc, toast: toast, modal: modal, api: api, bindPop: bindPop, closePops: closePops,
    on: on, emit: emit,
    layout: function () { return clone(layout); }, dashboards: function () { return dashboards.slice(); }, active: cur, canEdit: canEdit,
    reorder: reorder, resize: resize, add: add, remove: remove, undo: undo, canUndo: function () { return history.length > 0; }, resetLayout: resetLayout,
    flush: flush, activate: activate, setDashboards: setDashboards, has: needs, widgetEl: widgetEl,
    reload: load, snapshot: snapshot, remount: function () { mountGrid(); if (lastRes) render(lastRes); },
    gap: 16,
  };

  /* ----------------------------- start ----------------------------- */
  /* Runs after DOMContentLoaded so the deferred builder / custom scripts have registered their "mount" listeners first. */
  function start() {
    var saved = null;
    try { saved = parseInt(localStorage.getItem(ACTIVE_KEY), 10); } catch (e) { saved = null; }
    activeId = dashboards.some(function (d) { return d.id === saved; }) ? saved : boot.active;
    if (!cur()) { dashboards = [{ id: 0, name: "My dashboard", layout: boot.default_layout || [], mine: false, is_primary: true }]; activeId = 0; }
    layout = sanitize(cur().layout);
    paintHeader(); paintRangeButton(); wire(); mountGrid();
    root.dataset.save = "saved";
    emit("ready");
    load();
  }
  if (document.readyState === "complete") setTimeout(start, 0);
  else document.addEventListener("DOMContentLoaded", start);
})();