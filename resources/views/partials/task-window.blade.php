{{--
  ==========================================================================================
  REUSABLE, DRAGGABLE "NEW TASK" WINDOW
  ------------------------------------------------------------------------------------------
  1. Include it ONCE on any page (guarded with @once, so a second include does nothing):

         @include('partials.task-window')

  2. Open it from anywhere:

     a) no JavaScript – add data attributes to any button / link:

         <button type="button" data-task-create data-task-type="deal" data-task-id="{{ $deal->id }}">
             <i class="bi bi-check2-square"></i> Add task
         </button>

         data-task-type      deal | lead | contact   (the record the task belongs to)
         data-task-id        id of that record (leave out to let the user search)
         data-task-name      (optional) pre-filled task name, e.g. "Send quotation"
         data-task-due       (optional) 2026-12-01 | today | tomorrow | +3   (days from today)
         data-task-priority  (optional) low | medium | high | urgent
         data-task-assignee  (optional) admin id (default: the logged-in admin)

        Works on buttons that JavaScript renders later too (the click is delegated).

     b) from JavaScript:

         TaskWindow.open({ type: 'lead', id: 42, name: 'Call back', due: 'tomorrow' });
         TaskWindow.open({ task: taskObject });          // edit an existing task

  3. React when a task is saved (optional):

         window.addEventListener('task:saved', e => console.log(e.detail.task, e.detail.created));

  The window can be dragged anywhere, resized, minimised and expanded; it remembers where you left it,
  keeps an unsent draft per context, and follows you into modals / drawers so typing never loses focus.
  Only a super admin can create tasks (same rule as the Tasks page) — for everyone else this partial is a no-op.

  Needs: Bootstrap 5 JS, Bootstrap Icons, the tasks.store / tasks.lookup routes and PUT admin/tasks/{id}.
  ==========================================================================================
--}}
@once
@if(auth('admin')->check() && auth('admin')->user()->isSuperAdmin())
@php
    $twAdmins = \App\Models\Admin::where('status', 'active')->orderBy('name')->get(['id', 'name']);
@endphp

<style>
  /* ---- draggable task window (.tw-*) ---- */
  .tw-win { --wc: var(--primary); position: fixed; z-index: 1090; width: 450px; min-width: 340px; max-width: calc(100vw - 16px); max-height: calc(100vh - 16px); background: #fff; border: 1px solid var(--border); border-radius: 14px; box-shadow: 0 18px 50px rgba(20, 24, 48, .28), 0 2px 8px rgba(20, 24, 48, .12); display: flex; flex-direction: column; overflow: hidden; resize: both; }
  .tw-win.is-edit { --wc: #0D9488; }
  .tw-win[hidden] { display: none; }
  .tw-win.big { width: 700px; }
  .tw-win.dragging { box-shadow: 0 28px 70px rgba(20, 24, 48, .36); user-select: none; }
  .tw-win.min { resize: none; height: auto !important; min-height: 0; }
  .tw-win.min .tw-body, .tw-win.min .tw-foot { display: none; }
  .tw-h { display: flex; align-items: center; gap: 6px; padding: 7px 8px; border-top: 3px solid var(--wc); border-bottom: 1px solid var(--border); background: linear-gradient(180deg, #fff, #F8F9FD); cursor: grab; touch-action: none; user-select: none; flex: none; }
  .tw-win.dragging .tw-h { cursor: grabbing; }
  .tw-h .sp { flex: 1; display: flex; align-items: center; justify-content: center; color: #C0C4D6; align-self: stretch; }
  .tw-ic { width: 30px; height: 30px; border: 0; background: transparent; border-radius: 8px; color: var(--text-muted); display: inline-flex; align-items: center; justify-content: center; cursor: pointer; }
  .tw-ic:hover { background: var(--primary-50); color: var(--primary); }
  .tw-title { display: inline-flex; align-items: center; gap: 8px; font-weight: 800; font-size: 13.5px; }
  .tw-title i { color: var(--wc); font-size: 16px; }
  .tw-body { flex: 1; min-height: 0; overflow-y: auto; }
  .tw-sec { padding: 12px 16px; border-bottom: 1px solid #F0F1F6; }
  .tw-sec:last-child { border-bottom: 0; }
  .tw-lbl { font-size: 11px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: var(--text-muted); margin-bottom: 7px; }
  .tw-name { width: 100%; border: 0; outline: 0; font-size: 16px; font-weight: 700; padding: 4px 0 8px; background: transparent; }
  .tw-name::placeholder { color: #B3B7C7; font-weight: 600; }
  #twDesc { width: 100%; border: 0; outline: 0; resize: none; font-size: 13.5px; background: transparent; padding: 0; min-height: 44px; line-height: 1.5; }
  #twDesc::placeholder { color: #B3B7C7; }
  .tw-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
  .tw-pri { display: flex; flex-wrap: wrap; gap: 6px; }
  .tw-pri button { flex: 1 1 0; min-width: 76px; border: 1.5px solid var(--border); background: #fff; border-radius: 10px; padding: 7px 8px; font-size: 12.5px; font-weight: 700; color: var(--text-muted); display: inline-flex; align-items: center; justify-content: center; gap: 6px; transition: all .12s; }
  .tw-pri button i { font-size: 11px; }
  .tw-pri button:hover { border-color: var(--c); color: var(--c); }
  .tw-pri button.on { border-color: var(--c); background: var(--bg); color: var(--c); }
  .tw-p-low { --c: #8A8FA6; --bg: #EEF1F6; } .tw-p-medium { --c: var(--info); --bg: var(--info-bg); }
  .tw-p-high { --c: #C2410C; --bg: #FFEDD5; } .tw-p-urgent { --c: var(--danger); --bg: var(--danger-bg); }
  .tw-quick { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 8px; }
  .tw-quick button { border: 1px solid var(--border); background: #fff; border-radius: 999px; padding: 3px 10px; font-size: 12px; font-weight: 700; color: var(--text-muted); }
  .tw-quick button:hover { border-color: var(--primary-light); color: var(--primary); }
  .tw-quick button.on { background: var(--primary-50); border-color: var(--primary-100); color: var(--primary); }
  .tw-hint { font-size: 12px; font-weight: 600; color: #B45309; margin-top: 7px; }

  /* related-to picker */
  .tw-seg { display: inline-flex; flex-wrap: wrap; background: #F3F4FA; border-radius: 10px; padding: 3px; gap: 2px; margin-bottom: 10px; }
  .tw-seg button { border: 0; background: transparent; padding: 5px 11px; border-radius: 8px; font-size: 12.5px; font-weight: 700; color: var(--text-muted); display: inline-flex; align-items: center; gap: 6px; }
  .tw-seg button:hover { color: var(--text); }
  .tw-seg button.on { background: #fff; color: var(--primary); box-shadow: var(--shadow-sm); }
  .tw-search { position: relative; }
  .tw-search i { position: absolute; left: 11px; top: 50%; transform: translateY(-50%); color: var(--text-muted); font-size: 13px; }
  .tw-search input.form-control { padding-left: 34px !important; }
  .tw-res { border: 1px solid var(--border); border-radius: 10px; overflow: hidden; margin-top: 8px; max-height: 190px; overflow-y: auto; }
  .tw-res button { display: flex; align-items: center; gap: 10px; width: 100%; border: 0; border-top: 1px solid #F0F1F6; background: #fff; padding: 8px 12px; text-align: left; }
  .tw-res button:first-child { border-top: 0; }
  .tw-res button:hover, .tw-res button:focus-visible { background: var(--primary-50); outline: 0; }
  .tw-res .ic, .tw-rec .ic { width: 32px; height: 32px; border-radius: 9px; background: var(--primary-50); color: var(--primary); display: flex; align-items: center; justify-content: center; font-size: 15px; flex-shrink: 0; }
  .tw-res .t, .tw-rec .t { font-weight: 700; font-size: 13px; }
  .tw-res .s, .tw-rec .s { font-size: 11.5px; color: var(--text-muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .tw-res .g, .tw-rec .g { min-width: 0; flex: 1; }
  .tw-res .none { padding: 12px; font-size: 12.5px; color: var(--text-muted); text-align: center; }
  .tw-rec { display: flex; align-items: center; gap: 10px; border: 1.5px solid var(--primary); background: var(--primary-50); border-radius: 10px; padding: 9px 12px; }
  .tw-rec .ic { background: #fff; }
  .tw-link { border: 0; background: transparent; color: var(--primary); font-weight: 700; font-size: 12.5px; padding: 3px 8px; border-radius: 7px; white-space: nowrap; }
  .tw-link:hover { background: #fff; }
  .tw-ctx { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; font-size: 12px; }
  .tw-chip { display: inline-flex; align-items: center; gap: 6px; background: #F3F4FA; border-radius: 999px; padding: 3px 10px; font-weight: 600; }
  .tw-chip i { color: var(--text-muted); }
  .tw-note { display: flex; gap: 8px; align-items: center; background: #F3F4FA; border-radius: 9px; padding: 8px 11px; font-size: 12.5px; color: var(--text-muted); }
  .tw-skel { height: 46px; border-radius: 10px; background: linear-gradient(90deg, #F0F1F6, #E7E9F2, #F0F1F6); background-size: 200% 100%; animation: twShimmer 1.2s infinite; }
  @keyframes twShimmer { from { background-position: 200% 0; } to { background-position: -200% 0; } }

  .tw-foot { display: flex; align-items: center; gap: 10px; padding: 10px 16px; border-top: 1px solid var(--border); background: #FBFBFE; flex: none; }
  .tw-another { display: inline-flex; align-items: center; gap: 7px; font-size: 12.5px; font-weight: 600; color: var(--text-muted); margin: 0; cursor: pointer; white-space: nowrap; }
  .tw-msg { font-size: 12.5px; color: var(--danger); font-weight: 600; flex: 1; min-width: 0; }
  @media (max-width: 767.98px) {
    .tw-win { left: 0 !important; right: 0; top: auto !important; bottom: 0; width: 100% !important; max-width: none; min-width: 0; border-radius: 16px 16px 0 0; resize: none; max-height: 90vh; }
    .tw-h { cursor: default; }
    .tw-win [data-win="big"] { display: none; }
  }
  @media (prefers-reduced-motion: reduce) { .tw-skel { animation: none; } }
</style>

<div class="tw-win" id="twWin" role="dialog" aria-label="New task" hidden>
  <div class="tw-h" id="twHandle" tabindex="0" title="Drag to move · double-click to reset · Alt + arrow keys also move it">
    <button type="button" class="tw-ic" data-win="min" title="Minimise" aria-label="Minimise"><i class="bi bi-chevron-down"></i></button>
    <div class="tw-title"><i class="bi bi-check2-square"></i><span id="twTitle">New task</span></div>
    <div class="sp"><i class="bi bi-grip-horizontal"></i></div>
    <button type="button" class="tw-ic" data-win="big" title="Expand" aria-label="Expand"><i class="bi bi-arrows-angle-expand"></i></button>
    <button type="button" class="tw-ic" data-win="close" title="Close (Esc)" aria-label="Close"><i class="bi bi-x-lg"></i></button>
  </div>

  <div class="tw-body">
    <div class="tw-sec">
      <input type="text" class="tw-name" id="twName" maxlength="255" placeholder="What needs to be done?" autocomplete="off" aria-label="Task name">
      <textarea id="twDesc" rows="2" placeholder="Add details, links or context… (optional)" aria-label="Description"></textarea>
    </div>
    <div class="tw-sec"><div class="tw-lbl">Related to</div><div id="twLink"></div></div>
    <div class="tw-sec"><div class="tw-lbl">Priority</div><div class="tw-pri" id="twPri"></div></div>
    <div class="tw-sec">
      <div class="tw-grid">
        <div><div class="tw-lbl">Assign to</div><select class="form-select form-select-sm" id="twAssign" aria-label="Assign to"></select></div>
        <div><div class="tw-lbl">Due date</div><input type="date" class="form-control form-control-sm" id="twDue" aria-label="Due date"></div>
      </div>
      <div class="tw-quick" id="twQuick"></div>
      <div class="tw-hint d-none" id="twHint"><i class="bi bi-exclamation-triangle me-1"></i>This date is in the past.</div>
    </div>
  </div>

  <div class="tw-foot">
    <label class="tw-another" id="twAnotherWrap"><input type="checkbox" class="form-check-input m-0" id="twAnother">Create another</label>
    <span class="tw-msg" id="twMsg" role="alert"></span>
    <button type="button" class="btn btn-primary btn-sm" id="twSubmit">Create task</button>
  </div>
</div>

<script>
(function () {
  "use strict";
  if (window.TaskWindow) return;

  const ADMINS = @json($twAdmins);
  const ME = {{ (int) auth('admin')->id() }};
  const CSRF = '{{ csrf_token() }}';
  const R = { store: '{{ route('tasks.store') }}', update: '{{ url('admin/tasks') }}/__ID__', lookup: '{{ route('tasks.lookup') }}' };

  const PRIOS = [["low", "Low", "arrow-down"], ["medium", "Medium", "dash-lg"], ["high", "High", "arrow-up"], ["urgent", "Urgent", "lightning-charge-fill"]];
  const TYPES = { deal: { label: "Deal", icon: "briefcase" }, lead: { label: "Lead", icon: "funnel" }, contact: { label: "Contact", icon: "person" } };
  const $ = id => document.getElementById(id);
  const esc = s => String(s == null ? "" : s).replace(/[&<>"']/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
  const debounce = (fn, ms) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };
  const ymd = d => d.getFullYear() + "-" + String(d.getMonth() + 1).padStart(2, "0") + "-" + String(d.getDate()).padStart(2, "0");
  const addDays = n => { const d = new Date(); d.setHours(0, 0, 0, 0); d.setDate(d.getDate() + n); return d; };
  function lsGet(k, d) { try { const v = localStorage.getItem(k); return v == null ? d : JSON.parse(v); } catch (e) { return d; } }
  function lsSet(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) { /* private mode */ } }

  function toast(message, variant) {
    let wrap = $("twToastWrap");
    if (!wrap) {
      wrap = document.createElement("div");
      wrap.id = "twToastWrap";
      wrap.style.cssText = "position:fixed;bottom:20px;right:20px;z-index:3000;display:flex;flex-direction:column;gap:8px;";
      document.body.appendChild(wrap);
    }
    const el = document.createElement("div");
    el.style.cssText = `background:${variant === "danger" ? "#DC2626" : "#16A34A"};color:#fff;padding:11px 16px;border-radius:10px;font-size:13.5px;font-weight:600;box-shadow:0 8px 20px rgba(0,0,0,.18);max-width:340px;`;
    el.textContent = message;
    wrap.appendChild(el);
    setTimeout(() => el.remove(), 3400);
  }
  async function api(u, method, body) {
    const opts = { method: method || "GET", headers: { "X-CSRF-TOKEN": CSRF, "X-Requested-With": "XMLHttpRequest", "Accept": "application/json" } };
    if (body) { opts.headers["Content-Type"] = "application/json"; opts.body = JSON.stringify(body); }
    let res;
    try { res = await fetch(u, opts); } catch (e) { return { success: false, message: "Network error — check your connection." }; }
    if (res.status === 401 || res.status === 419) { toast("Your session expired. Please refresh the page and sign in again.", "danger"); return { success: false, message: "Session expired." }; }
    let j;
    try { j = await res.json(); } catch (e) { j = { success: false, message: "Server error (" + res.status + ")" }; }
    if (j.success === undefined) j.success = res.ok;
    if (!j.success && j.errors) j.message = Object.values(j.errors)[0][0];
    return j;
  }

  /* ---------------- state ---------------- */

  let S = null, isOpen = false, min = false, big = false, savedH = "", token = 0;
  let pos = lsGet("tw.pos", null);
  const drafts = {};

  function dueFrom(v) {
    if (!v) return "";
    if (/^\d{4}-\d{2}-\d{2}$/.test(v)) return v;
    if (v === "today") return ymd(addDays(0));
    if (v === "tomorrow") return ymd(addDays(1));
    if (/^\+\d+$/.test(v)) return ymd(addDays(parseInt(v.slice(1), 10)));
    return "";
  }
  function recFromTask(t) {
    const co = t.company ? t.company.name : "";
    if (t.deal) return { type: "deal", id: t.deal.id, title: t.deal.name, sub: "Deal", company: co };
    if (t.lead) return { type: "lead", id: t.lead.id, title: t.lead.customer_name, sub: "Lead", company: co };
    if (t.contact) return { type: "contact", id: t.contact.id, title: t.contact.name, sub: "Contact", company: co };
    return null;
  }
  function fresh(o) {
    const t = o.task || null, rec = t ? recFromTask(t) : null;
    const type = t ? (rec ? rec.type : "none") : (TYPES[o.type] ? o.type : "none");
    return {
      mode: t ? "edit" : "create", id: t ? t.id : null, key: "",
      name: t ? t.task_name : (o.name || ""), desc: t ? (t.description || "") : (o.description || ""),
      priority: t ? t.priority : (PRIOS.some(p => p[0] === o.priority) ? o.priority : "medium"),
      assigned: String(t ? (t.assigned_to || "") : (o.assignee || ME || "")),
      due: t ? (t.due_date ? String(t.due_date).slice(0, 10) : "") : dueFrom(o.due),
      type, record: rec, loadingRec: !t && !!o.id && type !== "none", q: "", results: null, another: false, busy: false,
    };
  }
  const snapshot = s => ({ name: s.name, desc: s.desc, priority: s.priority, assigned: s.assigned, due: s.due, type: s.type, record: s.record, another: s.another });
  function stash() { if (isOpen && S && S.mode === "create" && (S.name.trim() || S.desc.trim())) drafts[S.key] = snapshot(S); }

  /* ---------------- host (focus traps) ----------------
     Bootstrap modals / offcanvas steal focus from anything outside them. So while one is open the window
     lives INSIDE it; when it closes the window moves back to <body> and stays open. */

  const currentHost = () => document.querySelector(".modal.show, .offcanvas.show") || document.body;
  function rehost(el) { const w = $("twWin"); if (el && w.parentNode !== el) { el.appendChild(w); reclamp(); } }
  document.addEventListener("show.bs.modal", e => { if (isOpen) rehost(e.target); });
  document.addEventListener("show.bs.offcanvas", e => { if (isOpen) rehost(e.target); });
  document.addEventListener("hide.bs.modal", e => { if (isOpen && $("twWin").parentNode === e.target) rehost(document.body); });
  document.addEventListener("hide.bs.offcanvas", e => { if (isOpen && $("twWin").parentNode === e.target) rehost(document.body); });

  /* ---------------- position ---------------- */

  function clamp(x, y) {
    const el = $("twWin"), w = el.offsetWidth, h = el.offsetHeight;
    x = Math.max(0, Math.min(x, window.innerWidth - w));
    y = Math.max(0, Math.min(y, window.innerHeight - h));
    el.style.left = x + "px"; el.style.top = y + "px";
    return { x, y };
  }
  function reclamp() { if (!isOpen || window.innerWidth < 768) return; const r = $("twWin").getBoundingClientRect(); clamp(r.left, r.top); }
  function place() {
    const el = $("twWin");
    if (window.innerWidth < 768) { el.style.left = el.style.top = ""; return; }
    if (pos) { clamp(pos.x, pos.y); return; }
    clamp(window.innerWidth - el.offsetWidth - 24, window.innerHeight - el.offsetHeight - 24);
  }
  function setMin(v) {
    const el = $("twWin");
    min = v;
    if (min) { savedH = el.style.height; el.style.height = ""; } else if (savedH) { el.style.height = savedH; }
    el.classList.toggle("min", min);
    el.querySelector('[data-win="min"] i').className = "bi bi-chevron-" + (min ? "up" : "down");
    reclamp();
  }
  function toggleBig() {
    const el = $("twWin");
    big = !big;
    el.classList.toggle("big", big);
    el.style.width = el.style.height = "";
    el.querySelector('[data-win="big"] i').className = "bi bi-arrows-angle-" + (big ? "contract" : "expand");
    reclamp();
  }
  const msg = t => { $("twMsg").textContent = t || ""; };

  /* ---------------- rendering ---------------- */

  function renderPri() {
    $("twPri").innerHTML = PRIOS.map(p => `<button type="button" class="tw-p-${p[0]} ${S.priority === p[0] ? "on" : ""}" data-pri="${p[0]}"><i class="bi bi-${p[2]}"></i>${p[1]}</button>`).join("");
  }
  function renderDue() {
    const chips = [["Today", ymd(addDays(0))], ["Tomorrow", ymd(addDays(1))], ["In 3 days", ymd(addDays(3))], ["Next week", ymd(addDays(7))]];
    $("twQuick").innerHTML = chips.map(c => `<button type="button" class="${S.due === c[1] ? "on" : ""}" data-due="${c[1]}">${c[0]}</button>`).join("") + `<button type="button" class="${S.due ? "" : "on"}" data-due="">No date</button>`;
    $("twHint").classList.toggle("d-none", !(S.due && S.due < ymd(addDays(0))));
    if ($("twDue").value !== S.due) $("twDue").value = S.due;
  }
  function renderLink() {
    const el = $("twLink");
    if (!el || !S) return;
    const tabs = [["deal", "Deal", "briefcase"], ["lead", "Lead", "funnel"], ["contact", "Contact", "person"], ["none", "None", "dash-circle"]];
    let h = `<div class="tw-seg" role="tablist">${tabs.map(t => `<button type="button" role="tab" class="${S.type === t[0] ? "on" : ""}" data-type="${t[0]}"><i class="bi bi-${t[2]}"></i>${t[1]}</button>`).join("")}</div>`;
    if (S.type === "none") {
      h += '<div class="tw-note"><i class="bi bi-info-circle"></i>Not linked — pick Deal, Lead or Contact to attach this task to a record.</div>';
    } else if (S.loadingRec) {
      h += '<div class="tw-skel"></div>';
    } else if (S.record) {
      const r = S.record, T = TYPES[r.type];
      h += `<div class="tw-rec"><div class="ic"><i class="bi bi-${T.icon}"></i></div><div class="g"><div class="t">${esc(r.title)}</div><div class="s">${esc(r.sub || T.label)}</div></div><button type="button" class="tw-link" data-change>Change</button></div>
        ${r.company ? `<div class="tw-ctx"><span class="tw-chip"><i class="bi bi-building"></i>${esc(r.company)}</span></div>` : ""}`;
    } else {
      h += `<div class="tw-search"><i class="bi bi-search"></i><input type="text" class="form-control form-control-sm" id="twQ" value="${esc(S.q)}" placeholder="${S.type === "deal" ? "Search by deal or company…" : S.type === "lead" ? "Search by name, phone or company…" : "Search by name, phone or email…"}" autocomplete="off"></div><div class="tw-res" id="twRes"></div>`;
    }
    el.innerHTML = h;
    if (!S.record && !S.loadingRec && S.type !== "none") drawResults();
  }
  function drawResults() {
    const box = $("twRes");
    if (!box || !S) return;
    if (S.results === null) { box.innerHTML = '<div class="none">Loading…</div>'; return; }
    box.innerHTML = S.results.length
      ? S.results.map((x, i) => `<button type="button" data-pick="${i}"><div class="ic"><i class="bi bi-${TYPES[x.type].icon}"></i></div><div class="g"><div class="t">${esc(x.title)}</div><div class="s">${esc([x.sub, x.company].filter(Boolean).join(" · ") || "—")}</div></div></button>`).join("")
      : `<div class="none">${S.q ? "Nothing found for “" + esc(S.q) + "”." : "No " + TYPES[S.type].label.toLowerCase() + "s to show yet."}</div>`;
  }
  function render() {
    const edit = S.mode === "edit";
    $("twWin").classList.toggle("is-edit", edit);
    $("twWin").setAttribute("aria-label", edit ? "Edit task" : "New task");
    $("twTitle").textContent = edit ? "Edit task" : "New task";
    $("twName").value = S.name;
    $("twDesc").value = S.desc;
    $("twAssign").innerHTML = '<option value="">Select employee</option>' + ADMINS.map(a => `<option value="${a.id}" ${String(a.id) === S.assigned ? "selected" : ""}>${esc(a.name)}${a.id === ME ? " (me)" : ""}</option>`).join("");
    $("twAnother").checked = S.another;
    $("twAnotherWrap").classList.toggle("d-none", edit);
    $("twSubmit").innerHTML = edit ? '<i class="bi bi-check2 me-1"></i>Save changes' : '<i class="bi bi-plus-lg me-1"></i>Create task';
    $("twSubmit").disabled = false;
    renderPri(); renderDue(); renderLink(); msg("");
    reclamp();
  }

  /* ---------------- record lookup ---------------- */

  async function loadRecord(type, id) {
    const my = ++token;
    S.loadingRec = true; renderLink();
    const res = await api(R.lookup + "?type=" + type + "&id=" + encodeURIComponent(id));
    if (my !== token || !S) return;
    S.loadingRec = false;
    const it = res.success && res.items && res.items[0];
    if (it) { S.record = it; S.type = it.type; renderLink(); } else { renderLink(); search(); }
  }
  async function search() {
    if (!S || S.type === "none") return;
    const my = ++token;
    S.results = null; drawResults();
    const res = await api(R.lookup + "?type=" + S.type + "&q=" + encodeURIComponent(S.q.trim()));
    if (my !== token || !S) return;
    S.results = res.items || [];
    drawResults();
  }
  const dsearch = debounce(search, 220);

  /* ---------------- open / close / submit ---------------- */

  function open(o) {
    o = o || {};
    stash();
    const key = o.task ? "edit:" + o.task.id : "new:" + (o.type || "") + ":" + (o.id || "");
    S = fresh(o); S.key = key;
    if (!o.task && drafts[key]) Object.assign(S, drafts[key], { busy: false, loadingRec: false });
    rehost(currentHost());
    isOpen = true;
    $("twWin").hidden = false;
    if (min) setMin(false);
    render();
    place();
    if (S.type !== "none" && !S.record) { if (o.id && !o.task) loadRecord(S.type, o.id); else search(); }
    setTimeout(() => { if (isOpen) { const n = $("twName"); n.focus(); n.setSelectionRange(n.value.length, n.value.length); } }, 40);
  }
  function close() { stash(); isOpen = false; token++; $("twWin").hidden = true; rehost(document.body); }

  async function submit() {
    if (!S || S.busy) return;
    msg("");
    const name = S.name.trim();
    if (!name) { msg("Give the task a name."); $("twName").focus(); return; }
    if (!S.assigned) { msg("Choose who this task is for."); $("twAssign").focus(); return; }
    if (S.type !== "none" && !S.record) { msg("Pick the " + TYPES[S.type].label.toLowerCase() + " — or choose “None”."); const q = $("twQ"); if (q) q.focus(); return; }
    const edit = S.mode === "edit";
    const payload = {
      task_name: name, description: S.desc.trim() || null, priority: S.priority, due_date: S.due || null,
      assigned_to: parseInt(S.assigned, 10),
      related_type: S.type !== "none" && S.record ? S.type : null, related_id: S.type !== "none" && S.record ? S.record.id : null,
    };
    S.busy = true; $("twSubmit").disabled = true;
    const res = await api(edit ? R.update.replace("__ID__", S.id) : R.store, edit ? "PUT" : "POST", payload);
    if (!S) return;
    S.busy = false; $("twSubmit").disabled = false;
    if (!res.success) { msg(res.message || "Couldn't save the task."); return; }

    delete drafts[S.key];
    toast(res.message || (edit ? "Task updated." : "Task created."));
    window.dispatchEvent(new CustomEvent("task:saved", { detail: { task: res.task, created: !edit } }));
    if (!edit && S.another) {
      // keep the record / assignee / priority — the next task for the same customer is one keystroke away
      S.name = ""; S.desc = ""; $("twName").value = ""; $("twDesc").value = "";
      $("twName").focus();
      return;
    }
    close();
  }

  /* ---------------- events ---------------- */

  function bind() {
    const el = $("twWin"), handle = $("twHandle");

    // drag by the header (mouse, touch and pen)
    let drag = null;
    handle.addEventListener("pointerdown", e => {
      if (e.button !== 0 || e.target.closest("button") || window.innerWidth < 768) return;
      const r = el.getBoundingClientRect();
      drag = { dx: e.clientX - r.left, dy: e.clientY - r.top };
      handle.setPointerCapture(e.pointerId);
      el.classList.add("dragging");
    });
    handle.addEventListener("pointermove", e => { if (drag) clamp(e.clientX - drag.dx, e.clientY - drag.dy); });
    const end = () => {
      if (!drag) return;
      drag = null; el.classList.remove("dragging");
      const r = el.getBoundingClientRect();
      pos = { x: Math.round(r.left), y: Math.round(r.top) };
      lsSet("tw.pos", pos);
    };
    handle.addEventListener("pointerup", end);
    handle.addEventListener("pointercancel", end);
    handle.addEventListener("dblclick", e => { if (e.target.closest("button")) return; pos = null; lsSet("tw.pos", null); place(); });
    handle.addEventListener("keydown", e => {
      if (!e.altKey || e.key.indexOf("Arrow") !== 0 || window.innerWidth < 768) return;
      e.preventDefault();
      const r = el.getBoundingClientRect(), st = e.shiftKey ? 60 : 20;
      pos = clamp(r.left + (e.key === "ArrowRight" ? st : e.key === "ArrowLeft" ? -st : 0), r.top + (e.key === "ArrowDown" ? st : e.key === "ArrowUp" ? -st : 0));
      lsSet("tw.pos", pos);
    });
    window.addEventListener("resize", reclamp);

    el.addEventListener("click", e => {
      if (!S) return;
      const t = e.target;
      let b;
      if ((b = t.closest("[data-win]"))) { const w = b.dataset.win; if (w === "close") close(); else if (w === "min") setMin(!min); else if (w === "big") toggleBig(); return; }
      if ((b = t.closest("[data-pri]"))) { S.priority = b.dataset.pri; renderPri(); return; }
      if ((b = t.closest("[data-due]"))) { S.due = b.dataset.due; renderDue(); return; }
      if ((b = t.closest("[data-type]"))) {
        S.type = b.dataset.type; S.record = null; S.results = null; S.q = ""; S.loadingRec = false;
        renderLink();
        if (S.type !== "none") { search(); const q = $("twQ"); if (q) q.focus(); }
        return;
      }
      if ((b = t.closest("[data-pick]"))) { const it = (S.results || [])[+b.dataset.pick]; if (it) { S.record = it; S.type = it.type; S.results = null; S.q = ""; renderLink(); } return; }
      if (t.closest("[data-change]")) { S.record = null; S.results = null; S.q = ""; renderLink(); search(); const q = $("twQ"); if (q) q.focus(); return; }
      if (t.closest("#twSubmit")) submit();
    });
    el.addEventListener("input", e => {
      if (!S) return;
      const t = e.target;
      if (t.id === "twName") S.name = t.value;
      else if (t.id === "twDesc") S.desc = t.value;
      else if (t.id === "twQ") { S.q = t.value; S.results = null; drawResults(); dsearch(); }
      else if (t.id === "twDue") { S.due = t.value; renderDue(); }
      msg("");
    });
    el.addEventListener("change", e => {
      if (!S) return;
      if (e.target.id === "twAssign") S.assigned = e.target.value;
      else if (e.target.id === "twAnother") S.another = e.target.checked;
    });
    el.addEventListener("keydown", e => {
      if (e.key === "Escape") { e.stopPropagation(); close(); return; }
      if ((e.ctrlKey || e.metaKey) && e.key === "Enter") { e.preventDefault(); submit(); return; }
      if (e.key === "Enter" && e.target.id === "twQ") { e.preventDefault(); const it = ((S && S.results) || [])[0]; if (it) { S.record = it; S.type = it.type; S.results = null; S.q = ""; renderLink(); } return; }
      if (e.key === "Enter" && e.target.id === "twName") { e.preventDefault(); submit(); }
    });
  }

  window.TaskWindow = { open, close, isOpen: () => isOpen };

  document.addEventListener("click", e => {
    const b = e.target.closest("[data-task-create]");
    if (!b) return;
    e.preventDefault();
    open({ type: b.dataset.taskType, id: b.dataset.taskId, name: b.dataset.taskName, due: b.dataset.taskDue, priority: b.dataset.taskPriority, assignee: b.dataset.taskAssignee });
  });

  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", bind); else bind();
})();
</script>
@else
<script>
  /* Only a super admin can create tasks, so for everyone else TaskWindow just explains that. */
  window.TaskWindow = window.TaskWindow || { open: function () {
    var el = document.createElement("div");
    el.textContent = "Only a super admin can create tasks.";
    el.style.cssText = "position:fixed;bottom:20px;right:20px;z-index:3000;background:#1E2233;color:#fff;padding:11px 16px;border-radius:10px;font:600 13.5px sans-serif;box-shadow:0 8px 20px rgba(0,0,0,.18)";
    document.body.appendChild(el); setTimeout(function () { el.remove(); }, 3000);
  }, close: function () {}, isOpen: function () { return false; } };
  document.addEventListener("click", function (e) { var b = e.target.closest && e.target.closest("[data-task-create]"); if (b) { e.preventDefault(); window.TaskWindow.open(); } });
</script>
@endif
@endonce