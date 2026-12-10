/* ==========================================================================
   LeadFlow notification center + reminder alarm  (loaded on EVERY page by layouts/app.blade.php)

   - One bell in the topbar (#ncBtn) with tabs: All / Reminders / Tasks, unread dots, "Mark all as read",
     "Unread only" filter, per-item Mark as read, Snooze, Done, View lead.
   - A "Reminder due" popup (#globalAlarmModal) that rings when an UNREAD reminder becomes due.
   - Reminder "read" state is stored on the server (lead_reminders.read_at). If that column does not exist yet
     the server says so (read_supported:false) and read state is kept in this browser only.

   Needs window.GLOBAL_REMINDER_CONFIG and/or window.TASK_NOTIF_CONFIG (set in layouts/app.blade.php):
     GLOBAL_REMINDER_CONFIG = { csrfToken, routes: { reminderCheck, reminderStatus, reminderUpdate, reminderRead,
                                reminderReadAll, leadsPage, remindersPage } }
     TASK_NOTIF_CONFIG      = { csrfToken, routes: { check, read, tasksPage } }
   Public API:  window.GlobalReminders.refresh()   (kept for the leads page)
                window.LFNotifications.counts() / .refresh()
   Also fires  window "lf:notif-counts"  { reminders, tasks, total }  so the sidebar can show badges.
   ========================================================================== */
(function () {
  "use strict";

  const RC = window.GLOBAL_REMINDER_CONFIG || null;
  const TC = window.TASK_NOTIF_CONFIG || null;
  if (!RC && !TC) return;
  const R = (RC && RC.routes) || {};

  const REM_POLL_MS = 30000;
  const TASK_POLL_MS = 3000;
  const MAX_AHEAD_MS = 24 * 60 * 60 * 1000;
  const DISMISS_KEY = "lf_dismissed_reminders";   // session: popup closed for now (still unread in the bell)
  const NOTIFIED_KEY = "lf_notified_reminders";   // session: desktop notification already shown
  const READ_KEY = "lf_read_reminders";           // local fallback when the server has no read_at column

  /* ---------------- tiny helpers ---------------- */
  const $ = id => document.getElementById(id);
  const esc = s => String(s == null ? "" : s).replace(/[&<>"']/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
  const lsGet = (k, d) => { try { const v = localStorage.getItem(k); return v === null ? d : v; } catch (e) { return d; } };
  const lsSet = (k, v) => { try { localStorage.setItem(k, v); } catch (e) { /* storage blocked */ } };
  function loadSet(kind, key) { try { return new Set(JSON.parse((kind === "s" ? sessionStorage : localStorage).getItem(key) || "[]")); } catch (e) { return new Set(); } }
  function saveSet(kind, key, set) { try { (kind === "s" ? sessionStorage : localStorage).setItem(key, JSON.stringify(Array.from(set).slice(-300))); } catch (e) { /* ignore */ } }
  const p2 = n => String(n).padStart(2, "0");
  const ymd = d => d.getFullYear() + "-" + p2(d.getMonth() + 1) + "-" + p2(d.getDate());
  const hm = d => p2(d.getHours()) + ":" + p2(d.getMinutes());
  const initials = n => String(n || "?").trim().split(/\s+/).slice(0, 2).map(w => w.charAt(0).toUpperCase()).join("") || "?";
  const tone = n => { let h = 0; String(n || "").split("").forEach(c => { h = (h * 31 + c.charCodeAt(0)) >>> 0; }); return h % 6; };

  const S = {
    due: [], upcoming: [], tasks: [],
    tab: lsGet("lf.nc.tab", "all"),
    unreadOnly: lsGet("lf.nc.unread", "0") === "1",
    muted: lsGet("lf.alarm.muted", "0") === "1",
    snoozeFor: null,        // reminder id whose snooze chips are open
    serverRead: true,       // does the server store read_at?
    clock: 0,               // server_time - client time
    ready: false,
  };
  const dismissed = loadSet("s", DISMISS_KEY);
  const notified = loadSet("s", NOTIFIED_KEY);
  const localRead = loadSet("l", READ_KEY);
  const nowMs = () => Date.now() + S.clock;

  function headers(extra) {
    const tok = (RC || TC).csrfToken;
    return Object.assign({ "X-CSRF-TOKEN": tok, "X-Requested-With": "XMLHttpRequest", "Accept": "application/json" }, extra || {});
  }
  async function api(url, method, body) {
    const o = { method: method || "GET", headers: headers(body ? { "Content-Type": "application/json" } : {}) };
    if (body) o.body = JSON.stringify(body);
    const res = await fetch(url, o);
    let j = null;
    try { j = await res.json(); } catch (e) { /* not json */ }
    return j || { success: false, message: "Request failed (" + res.status + ")" };
  }

  function toast(msg, kind) {
    const st = $("toastStack");
    if (!st || !window.bootstrap) return;
    const el = document.createElement("div");
    el.className = "toast align-items-center border-0 text-bg-" + (kind === "danger" ? "danger" : "dark");
    el.setAttribute("role", "status");
    el.innerHTML = '<div class="d-flex"><div class="toast-body">' + esc(msg) + '</div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button></div>';
    st.appendChild(el);
    el.addEventListener("hidden.bs.toast", () => el.remove());
    window.bootstrap.Toast.getOrCreateInstance(el, { delay: 2600 }).show();
  }

  /* ---------------- dates ---------------- */
  function dueDate(r) {
    if (r.due_at) { const d = new Date(r.due_at); if (!isNaN(d)) return d; }
    const ds = String(r.reminder_date || "").slice(0, 10);
    if (!ds) return null;
    let t = String(r.reminder_time || "00:00:00");
    if (t.length === 5) t += ":00";
    const d = new Date(ds + "T" + t.slice(0, 8));
    return isNaN(d) ? null : d;
  }
  const timeStr = d => d.toLocaleTimeString([], { hour: "numeric", minute: "2-digit" });
  function dayWord(d) {
    const t = new Date(nowMs()); t.setHours(0, 0, 0, 0);
    const x = new Date(d); x.setHours(0, 0, 0, 0);
    const diff = Math.round((x - t) / 864e5);
    if (diff === 0) return "Today";
    if (diff === 1) return "Tomorrow";
    if (diff === -1) return "Yesterday";
    const o = { weekday: "short", day: "numeric", month: "short" };
    if (x.getFullYear() !== t.getFullYear()) o.year = "numeric";
    return x.toLocaleDateString([], o);
  }
  function whenLabel(r) {
    const d = dueDate(r);
    if (!d) return "";
    return dayWord(d) + (r.reminder_time ? " · " + timeStr(d) : "");
  }
  function agoText(ms) {
    const m = Math.round(ms / 60000);
    if (m < 1) return "just now";
    if (m < 60) return m + " min ago";
    const h = Math.round(m / 60);
    if (h < 24) return h + " h ago";
    const d = Math.round(h / 24);
    return d === 1 ? "yesterday" : d + " days ago";
  }
  function inText(ms) {
    const m = Math.round(ms / 60000);
    if (m < 1) return "in a moment";
    if (m < 60) return "in " + m + " min";
    const h = Math.round(m / 60);
    return h < 24 ? "in " + h + " h" : "in " + Math.round(h / 24) + " d";
  }
  function relTime(r) {
    const d = dueDate(r);
    if (!d) return "";
    const diff = nowMs() - d.getTime();
    return diff >= 0 ? agoText(diff) : inText(-diff);
  }
  function taskTime(v) {
    if (!v) return "";
    const d = new Date(String(v).replace(" ", "T"));
    if (isNaN(d) || !/\d{4}-\d{2}-\d{2}/.test(String(v))) return String(v);   // already a phrase like "2 min ago"
    const diff = Date.now() - d.getTime();
    return diff < 0 ? "just now" : agoText(diff);
  }

  const isRead = r => !!r.read_at || localRead.has(r.id);
  const aptBadge = t => t === "whatsapp" ? '<span class="nc-chip apt"><i class="bi bi-whatsapp"></i>WhatsApp</span>' : t === "meeting" ? '<span class="nc-chip apt"><i class="bi bi-camera-video"></i>Meeting</span>' : "";
  const leadName = r => (r.lead && r.lead.customer_name) || "Lead";

  function goToLead(id) {
    if (!id) return;
    if (typeof window.openLeadDetailById === "function") window.openLeadDetailById(id);
    else window.location.href = (R.leadsPage || "/admin/leads") + "?lead=" + id;
  }

  /* ---------------- counts ---------------- */
  const unreadReminders = () => S.due.filter(r => !isRead(r));
  function counts() { const r = unreadReminders().length, t = S.tasks.length; return { reminders: r, tasks: t, total: r + t }; }
  let lastCountsSig = "";
  const baseTitle = document.title.replace(/^\(\d+\)\s*/, "");
  function publishCounts() {
    const c = counts();
    const sig = c.reminders + "/" + c.tasks;
    const badge = $("ncBadge");
    if (badge) {
      badge.hidden = c.total === 0;
      badge.textContent = c.total > 9 ? "9+" : String(c.total);
    }
    const btn = $("ncBtn");
    if (btn) btn.setAttribute("aria-label", c.total ? "Notifications, " + c.total + " unread" : "Notifications");
    document.title = c.total ? "(" + (c.total > 99 ? "99+" : c.total) + ") " + baseTitle : baseTitle;
    if (sig !== lastCountsSig) {
      lastCountsSig = sig;
      try { window.dispatchEvent(new CustomEvent("lf:notif-counts", { detail: c })); } catch (e) { /* old browser */ }
    }
  }

  /* ---------------- notification panel ---------------- */
  let lastSig = "";
  function remItem(r, upcoming) {
    const unread = !isRead(r);
    const name = leadName(r);
    const t = tone(name);
    const open = S.snoozeFor === r.id;
    return `<div class="nc-item ${unread && !upcoming ? "unread" : ""} ${upcoming ? "soft" : ""}" data-rid="${r.id}">
      <span class="nc-dot" aria-hidden="true"></span>
      <div class="nc-av t${t}" aria-hidden="true">${esc(initials(name))}</div>
      <div class="nc-main">
        <div class="nc-body" role="link" tabindex="0" data-act="open" data-id="${r.id}" data-lead="${r.lead ? r.lead.id : ""}">
          <div class="nc-top"><b class="nc-name">${esc(name)}</b><span class="nc-time">${esc(relTime(r))}</span></div>
          <div class="nc-note">${esc(r.note || "Follow up")}</div>
          <div class="nc-meta"><span class="nc-chip ${upcoming ? "" : "due"}"><i class="bi bi-alarm"></i>${esc(whenLabel(r))}</span>${aptBadge(r.appointment_type)}</div>
        </div>
        ${upcoming ? "" : `<div class="nc-acts">
          <button type="button" class="nc-btn primary" data-act="view" data-id="${r.id}"><i class="bi bi-eye"></i>View lead</button>
          <button type="button" class="nc-btn ${open ? "on" : ""}" data-act="snooze" data-id="${r.id}" aria-expanded="${open}"><i class="bi bi-clock-history"></i>Snooze</button>
          <button type="button" class="nc-btn" data-act="done" data-id="${r.id}"><i class="bi bi-check2"></i>Done</button>
        </div>${open ? snoozeChips(r.id) : ""}`}
      </div>
      ${upcoming ? "" : `<button type="button" class="nc-read ${unread ? "" : "is-read"}" data-act="toggleRead" data-id="${r.id}" title="${unread ? "Mark as read" : "Mark as unread"}" aria-label="${unread ? "Mark as read" : "Mark as unread"}"><i class="bi ${unread ? "bi-circle" : "bi-check-circle-fill"}"></i></button>`}
    </div>`;
  }
  function snoozeChips(id) {
    return `<div class="nc-snz" role="group" aria-label="Snooze until">
      <button type="button" data-act="snz" data-k="10m" data-id="${id}">10 min</button>
      <button type="button" data-act="snz" data-k="1h" data-id="${id}">1 hour</button>
      <button type="button" data-act="snz" data-k="tom" data-id="${id}">Tomorrow 9 AM</button>
      <button type="button" data-act="snz" data-k="mon" data-id="${id}">Next Monday</button>
      <button type="button" class="quiet" data-act="silence" data-id="${id}"><i class="bi bi-bell-slash"></i>Silence</button>
    </div>`;
  }
  function taskItem(n) {
    return `<div class="nc-item unread" data-tid="${esc(n.id)}">
      <span class="nc-dot" aria-hidden="true"></span>
      <div class="nc-av task" aria-hidden="true"><i class="bi bi-check2-square"></i></div>
      <div class="nc-main">
        <div class="nc-body" role="link" tabindex="0" data-act="task" data-id="${esc(n.id)}" data-task="${esc(n.task_id || "")}">
          <div class="nc-top"><b class="nc-name">Task</b><span class="nc-time">${esc(taskTime(n.created_at))}</span></div>
          <div class="nc-note">${esc(n.message)}</div>
        </div>
      </div>
      <button type="button" class="nc-read" data-act="taskRead" data-id="${esc(n.id)}" title="Mark as read" aria-label="Mark as read"><i class="bi bi-circle"></i></button>
    </div>`;
  }
  const secHead = (title, n, quiet) => `<div class="nc-sec ${quiet ? "quiet" : ""}"><span>${esc(title)}</span>${n ? `<em>${n}</em>` : ""}</div>`;

  function listHtml() {
    const parts = [];
    const showRem = S.tab !== "tasks", showTask = S.tab !== "reminders";
    if (showRem) {
      let due = S.due.slice().sort((a, b) => (dueDate(b) || 0) - (dueDate(a) || 0));
      if (S.unreadOnly) due = due.filter(r => !isRead(r));
      if (due.length) parts.push(secHead("Reminders due", due.length) + due.map(r => remItem(r, false)).join(""));
    }
    if (showTask && S.tasks.length) parts.push(secHead("Tasks", S.tasks.length) + S.tasks.map(taskItem).join(""));
    if (showRem && !S.unreadOnly) {
      const soon = S.upcoming.filter(r => { const d = dueDate(r); return d && d.getTime() - nowMs() < MAX_AHEAD_MS; })
        .sort((a, b) => dueDate(a) - dueDate(b)).slice(0, 4);
      if (soon.length) parts.push(secHead("Coming up in the next 24 hours", 0, true) + soon.map(r => remItem(r, true)).join(""));
    }
    if (parts.length) return parts.join("");
    const msg = S.unreadOnly ? ["No unread notifications", "You've seen everything. Turn off “Unread only” to see the rest."]
      : S.tab === "tasks" ? ["No task notifications", "New task assignments and updates will show up here."]
      : S.tab === "reminders" ? ["No reminders due", "Follow-ups you schedule will ring here when they are due."]
      : ["You're all caught up", "Reminders and task updates will show up here."];
    return `<div class="nc-empty"><span class="ic"><i class="bi bi-bell"></i></span><b>${msg[0]}</b><small>${msg[1]}</small></div>`;
  }

  function renderPanel(force) {
    const list = $("ncList");
    if (!list) return;
    const c = counts();
    const sig = JSON.stringify([S.tab, S.unreadOnly, S.snoozeFor, S.due.map(r => [r.id, isRead(r)]), S.upcoming.map(r => r.id), S.tasks.map(t => t.id), S.muted, S.ready, Math.floor(Date.now() / 60000)]);
    const tabs = $("ncTabs");
    if (tabs) tabs.querySelectorAll("[data-tab]").forEach(b => {
      const on = b.dataset.tab === S.tab;
      b.classList.toggle("on", on); b.setAttribute("aria-selected", on ? "true" : "false");
      const n = b.querySelector(".n"), v = b.dataset.tab === "all" ? c.total : b.dataset.tab === "reminders" ? c.reminders : c.tasks;
      if (n) { n.textContent = v > 99 ? "99+" : v; n.hidden = v === 0; }
    });
    const sub = $("ncSub"); if (sub) sub.textContent = c.total ? c.total + " unread" : "All caught up";
    const ra = $("ncReadAll"); if (ra) ra.disabled = c.total === 0;
    const un = $("ncUnreadOnly"); if (un) un.checked = S.unreadOnly;
    const mu = $("ncMute");
    if (mu) { mu.innerHTML = '<i class="bi bi-volume-' + (S.muted ? "mute-fill" : "up") + '"></i>'; mu.title = S.muted ? "Alarm sound is off" : "Alarm sound is on"; mu.setAttribute("aria-pressed", S.muted ? "true" : "false"); }
    if (!force && sig === lastSig) return;
    lastSig = sig;
    list.innerHTML = listHtml();
  }
  function renderAll(force) { publishCounts(); renderPanel(force); renderAlarm(); }

  /* ---------------- actions ---------------- */
  async function persistRead(ids, read) {
    ids.forEach(id => {
      const r = S.due.find(x => x.id === id);
      if (r) r.read_at = read ? new Date().toISOString() : null;
      if (!S.serverRead) { if (read) localRead.add(id); else localRead.delete(id); }
      dismissed.add(id);   // read OR marked unread by hand: never pop the alarm up for something the user just touched
    });
    saveSet("l", READ_KEY, localRead); saveSet("s", DISMISS_KEY, dismissed);
    renderAll(true);
    if (!S.serverRead || !R.reminderRead) return;
    try {
      let res;
      if (ids.length > 1 && read && R.reminderReadAll) res = await api(R.reminderReadAll, "POST", { ids });
      else { res = null; for (const id of ids) { res = await api(R.reminderRead.replace("__ID__", id), "POST", { read }); if (!res.success) break; } }
      if (res && !res.success && res.unsupported) { S.serverRead = false; ids.forEach(id => read ? localRead.add(id) : localRead.delete(id)); saveSet("l", READ_KEY, localRead); }
      else if (res && !res.success) { toast(res.message || "Couldn't update. Try again.", "danger"); pollRem(); }
    } catch (e) { toast("Couldn't reach the server.", "danger"); }
  }
  async function markAllRead() {
    const ids = unreadReminders().map(r => r.id);
    const tasks = S.tasks.slice();
    if (ids.length) await persistRead(ids, true);
    if (tasks.length && TC) {
      S.tasks = [];
      renderAll(true);
      await Promise.all(tasks.map(n => api(TC.routes.read, "POST", { id: n.id }).catch(() => null)));
      pollTasks();
    }
    closeAlarm();
  }
  async function setStatus(id, status, okMsg) {
    const res = await api(R.reminderStatus.replace("__ID__", id), "POST", { status });
    if (!res.success) { toast(res.message || "Couldn't update the reminder.", "danger"); return false; }
    S.due = S.due.filter(r => r.id !== id); S.upcoming = S.upcoming.filter(r => r.id !== id);
    dismissed.add(id); saveSet("s", DISMISS_KEY, dismissed);
    if (S.snoozeFor === id) S.snoozeFor = null;
    toast(okMsg);
    renderAll(true); pollRem();
    if (window.LeadFlowReminderChanged) try { window.LeadFlowReminderChanged(id, status); } catch (e) { /* ignore */ }
    return true;
  }
  function snoozeTarget(k) {
    const n = new Date(nowMs());
    let t;
    if (k === "10m") t = new Date(n.getTime() + 10 * 60000);
    else if (k === "1h") t = new Date(n.getTime() + 3600000);
    else if (k === "tom") { t = new Date(n); t.setDate(t.getDate() + 1); t.setHours(9, 0, 0, 0); }
    else { t = new Date(n); t.setDate(t.getDate() + ((8 - t.getDay()) % 7 || 7)); t.setHours(9, 0, 0, 0); }
    return { date: ymd(t), time: hm(t), label: k === "10m" ? "10 minutes" : k === "1h" ? "1 hour" : dayWord(t) + " " + timeStr(t) };
  }
  async function snooze(id, k) {
    if (!R.reminderUpdate) return;
    const tg = snoozeTarget(k);
    const res = await api(R.reminderUpdate.replace("__ID__", id), "PATCH", { reminder_date: tg.date, reminder_time: tg.time });
    if (!res.success) { toast(res.message || "Couldn't snooze.", "danger"); return; }
    S.due = S.due.filter(r => r.id !== id);
    localRead.delete(id); saveSet("l", READ_KEY, localRead);
    S.snoozeFor = null;
    toast("Snoozed — we'll remind you again " + (k === "10m" || k === "1h" ? "in " + tg.label : tg.label) + ".");
    renderAll(true); pollRem();
  }
  function openReminder(id, leadId) {
    persistRead([id], true);
    closePanel();
    closeAlarm();
    goToLead(parseInt(leadId, 10));
  }
  function closePanel() {
    const btn = $("ncBtn");
    if (btn && window.bootstrap) { const dd = window.bootstrap.Dropdown.getInstance(btn); if (dd) dd.hide(); }
  }

  function bindPanel() {
    const list = $("ncList");
    if (!list || list.dataset.bound) return;
    list.dataset.bound = "1";
    const handle = async el => {
      const act = el.dataset.act, id = parseInt(el.dataset.id, 10);
      const r = S.due.find(x => x.id === id) || S.upcoming.find(x => x.id === id);
      switch (act) {
        case "open": case "view": openReminder(id, el.dataset.lead || (r && r.lead && r.lead.id)); break;
        case "toggleRead": { const rr = S.due.find(x => x.id === id); if (rr) persistRead([id], !isRead(rr)); break; }
        case "snooze": S.snoozeFor = S.snoozeFor === id ? null : id; renderPanel(true); break;
        case "snz": await snooze(id, el.dataset.k); break;
        case "done": await setStatus(id, "completed", "Marked as done."); break;
        case "silence": await setStatus(id, "silent", "Alarm silenced."); break;
        case "task": {
          const tid = el.dataset.task;
          S.tasks = S.tasks.filter(t => String(t.id) !== String(el.dataset.id)); renderAll(true);
          api(TC.routes.read, "POST", { id: el.dataset.id }).then(pollTasks).catch(() => { /* retried on next poll */ });
          closePanel();
          if (tid) { if (typeof window.openTaskDetailById === "function") window.openTaskDetailById(parseInt(tid, 10)); else window.location.href = (TC.routes.tasksPage || "/admin/tasks") + "?task=" + tid; }
          break;
        }
        case "taskRead":
          S.tasks = S.tasks.filter(t => String(t.id) !== String(el.dataset.id)); renderAll(true);
          api(TC.routes.read, "POST", { id: el.dataset.id }).then(pollTasks).catch(() => { /* retried */ });
          break;
        default: break;
      }
    };
    list.addEventListener("click", e => { const el = e.target.closest("[data-act]"); if (el) { e.stopPropagation(); handle(el); } });
    list.addEventListener("keydown", e => { if ((e.key === "Enter" || e.key === " ") && e.target.matches('[role="link"][data-act]')) { e.preventDefault(); handle(e.target); } });
    const tabs = $("ncTabs");
    if (tabs) tabs.addEventListener("click", e => { const b = e.target.closest("[data-tab]"); if (!b) return; S.tab = b.dataset.tab; lsSet("lf.nc.tab", S.tab); S.snoozeFor = null; renderPanel(true); });
    const un = $("ncUnreadOnly"); if (un) un.addEventListener("change", () => { S.unreadOnly = un.checked; lsSet("lf.nc.unread", S.unreadOnly ? "1" : "0"); renderPanel(true); });
    const ra = $("ncReadAll"); if (ra) ra.addEventListener("click", e => { e.stopPropagation(); markAllRead(); });
    const mu = $("ncMute"); if (mu) mu.addEventListener("click", e => { e.stopPropagation(); setMuted(!S.muted); });
  }
  function setMuted(v) {
    S.muted = !!v; lsSet("lf.alarm.muted", S.muted ? "1" : "0");
    if (S.muted) stopSound(); else if (alarmOpen) startSound();
    renderPanel(true); renderAlarm();
  }

  /* ---------------- alarm sound ---------------- */
  let audioCtx = null, soundTimer = null;
  function beep(freq, at, dur) {
    try {
      audioCtx = audioCtx || new (window.AudioContext || window.webkitAudioContext)();
      if (audioCtx.state === "suspended") audioCtx.resume();
      const o = audioCtx.createOscillator(), g = audioCtx.createGain(), t0 = audioCtx.currentTime + at;
      o.type = "sine"; o.frequency.value = freq;
      g.gain.setValueAtTime(0.0001, t0); g.gain.exponentialRampToValueAtTime(0.22, t0 + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, t0 + dur);
      o.connect(g).connect(audioCtx.destination); o.start(t0); o.stop(t0 + dur + 0.02);
    } catch (e) { /* audio unavailable — popup still works */ }
  }
  const chime = () => { if (!S.muted) { beep(880, 0, 0.18); beep(1175, 0.22, 0.26); } };
  function startSound() { stopSound(); chime(); soundTimer = setInterval(chime, 2800); }
  function stopSound() { if (soundTimer) clearInterval(soundTimer); soundTimer = null; }

  /* ---------------- alarm popup ---------------- */
  let alarmOpen = false, alarmItems = [], alarmSnooze = null;
  function ensureAlarmModal() {
    if ($("globalAlarmModal")) return;
    const wrap = document.createElement("div");
    wrap.innerHTML = `<div class="modal fade lf-alarm" id="globalAlarmModal" tabindex="-1" aria-labelledby="lfAlarmTitle" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <div class="lf-alarm-head">
          <span class="ring" aria-hidden="true"><i class="bi bi-bell-fill"></i></span>
          <div class="ttl"><h5 id="lfAlarmTitle">Reminder due</h5><small id="lfAlarmSub"></small></div>
          <button type="button" class="lf-iconbtn" id="lfAlarmMute" aria-label="Toggle alarm sound"></button>
          <button type="button" class="lf-iconbtn" id="lfAlarmX" aria-label="Dismiss"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="lf-alarm-body" id="globalAlarmBody"></div>
        <div class="lf-alarm-foot">
          <button type="button" class="btn btn-light" id="lfAlarmDismiss" title="Hide for now — it stays unread in the bell">Dismiss</button>
          <button type="button" class="btn btn-primary" id="lfAlarmRead"><i class="bi bi-check2-all me-1"></i><span>Mark as read</span></button>
        </div>
      </div></div></div>`;
    document.body.appendChild(wrap.firstElementChild);
    const el = $("globalAlarmModal");
    $("lfAlarmDismiss").addEventListener("click", () => closeAlarm());
    $("lfAlarmX").addEventListener("click", () => closeAlarm());
    $("lfAlarmMute").addEventListener("click", () => setMuted(!S.muted));
    $("lfAlarmRead").addEventListener("click", async () => { const ids = alarmItems.map(r => r.id); closeAlarm(); await persistRead(ids, true); });
    el.addEventListener("hidden.bs.modal", () => {
      stopSound(); alarmOpen = false;
      alarmItems.forEach(r => dismissed.add(r.id)); saveSet("s", DISMISS_KEY, dismissed);
      alarmItems = []; alarmSnooze = null;
    });
    $("globalAlarmBody").addEventListener("click", async e => {
      const el2 = e.target.closest("[data-act]");
      if (!el2) return;
      const id = parseInt(el2.dataset.id, 10), act = el2.dataset.act;
      const drop = () => { alarmItems = alarmItems.filter(r => r.id !== id); alarmSnooze = null; if (!alarmItems.length) closeAlarm(); else renderAlarm(); };
      if (act === "aView") { const r = alarmItems.find(x => x.id === id); closeAlarm(); persistRead([id], true); goToLead(r && r.lead ? r.lead.id : 0); }
      else if (act === "aSnoozeToggle") { alarmSnooze = alarmSnooze === id ? null : id; renderAlarm(); }
      else if (act === "aSnz") { await snooze(id, el2.dataset.k); drop(); }
      else if (act === "aDone") { if (await setStatus(id, "completed", "Marked as done.")) drop(); }
      else if (act === "aSilence") { if (await setStatus(id, "silent", "Alarm silenced.")) drop(); }
    });
  }
  function renderAlarm() {
    const body = $("globalAlarmBody");
    if (!body || !alarmOpen) return;
    const sub = $("lfAlarmSub");
    if (sub) sub.textContent = alarmItems.length > 1 ? alarmItems.length + " follow-ups need your attention" : "A follow-up needs your attention";
    const rb = $("lfAlarmRead");
    if (rb) rb.querySelector("span").textContent = alarmItems.length > 1 ? "Mark all as read" : "Mark as read";
    const mu = $("lfAlarmMute");
    if (mu) { mu.innerHTML = '<i class="bi bi-volume-' + (S.muted ? "mute-fill" : "up") + '"></i>'; mu.title = S.muted ? "Sound is off" : "Sound is on"; mu.setAttribute("aria-pressed", S.muted ? "true" : "false"); }
    body.innerHTML = alarmItems.map(r => {
      const name = leadName(r), open = alarmSnooze === r.id;
      return `<div class="lf-acard">
        <div class="nc-av t${tone(name)}" aria-hidden="true">${esc(initials(name))}</div>
        <div class="mid">
          <div class="top"><b>${esc(name)}</b><span>${esc(relTime(r))}</span></div>
          <div class="note">${esc(r.note || "Follow up")}</div>
          <div class="nc-meta"><span class="nc-chip due"><i class="bi bi-alarm"></i>${esc(whenLabel(r))}</span>${aptBadge(r.appointment_type)}</div>
          <div class="acts">
            <button type="button" class="nc-btn primary" data-act="aView" data-id="${r.id}"><i class="bi bi-eye"></i>View lead</button>
            <button type="button" class="nc-btn ${open ? "on" : ""}" data-act="aSnoozeToggle" data-id="${r.id}" aria-expanded="${open}"><i class="bi bi-clock-history"></i>Snooze</button>
            <button type="button" class="nc-btn" data-act="aDone" data-id="${r.id}"><i class="bi bi-check2"></i>Done</button>
          </div>
          ${open ? `<div class="nc-snz">
            <button type="button" data-act="aSnz" data-k="10m" data-id="${r.id}">10 min</button>
            <button type="button" data-act="aSnz" data-k="1h" data-id="${r.id}">1 hour</button>
            <button type="button" data-act="aSnz" data-k="tom" data-id="${r.id}">Tomorrow 9 AM</button>
            <button type="button" data-act="aSnz" data-k="mon" data-id="${r.id}">Next Monday</button>
            <button type="button" class="quiet" data-act="aSilence" data-id="${r.id}"><i class="bi bi-bell-slash"></i>Silence</button></div>` : ""}
        </div></div>`;
    }).join("");
  }
  function triggerAlarm(items) {
    if (!window.bootstrap) return;
    ensureAlarmModal();
    alarmItems = items.slice();
    const wasOpen = alarmOpen;
    alarmOpen = true;
    renderAlarm();
    if (!wasOpen) { startSound(); window.bootstrap.Modal.getOrCreateInstance($("globalAlarmModal")).show(); }
    if (window.Notification && Notification.permission === "granted") {
      items.filter(r => !notified.has(r.id)).forEach(r => { notified.add(r.id); try { new Notification("Reminder due — " + leadName(r), { body: r.note || "Follow up" }); } catch (e) { /* ignore */ } });
      saveSet("s", NOTIFIED_KEY, notified);
    }
  }
  function closeAlarm() {
    if (!alarmOpen) return;
    stopSound();
    const el = $("globalAlarmModal");
    if (el && window.bootstrap) window.bootstrap.Modal.getOrCreateInstance(el).hide();
  }
  function syncAlarm() {
    const cand = S.due.filter(r => !isRead(r) && !dismissed.has(r.id));
    if (!cand.length) { if (alarmOpen && !alarmItems.some(r => S.due.some(d => d.id === r.id && !isRead(d)))) closeAlarm(); return; }
    const same = alarmOpen && cand.length === alarmItems.length && cand.every(r => alarmItems.some(a => a.id === r.id));
    if (!same) triggerAlarm(cand);
  }

  /* ---------------- polling ---------------- */
  let timers = [];
  function schedule() {
    timers.forEach(clearTimeout); timers = [];
    S.upcoming.forEach(r => {
      if (isRead(r) || dismissed.has(r.id)) return;
      const d = dueDate(r); if (!d) return;
      const ms = d.getTime() - nowMs();
      if (ms <= 0 || ms > MAX_AHEAD_MS) return;
      timers.push(setTimeout(pollRem, ms + 250));
    });
  }
  async function pollRem() {
    if (!R.reminderCheck) return;
    try {
      const res = await api(R.reminderCheck);
      if (!res.success) return;
      if (res.server_time) S.clock = new Date(res.server_time).getTime() - Date.now();
      S.serverRead = res.read_supported !== false;
      S.due = res.due || []; S.upcoming = res.upcoming || [];
      S.ready = true;
      schedule(); renderAll(); syncAlarm();
    } catch (e) { /* silent — retried next tick */ }
  }
  async function pollTasks() {
    if (!TC || !TC.routes || !TC.routes.check || document.hidden) return;
    try {
      const res = await api(TC.routes.check);
      if (!res.success) return;
      S.tasks = (res.notifications || []).filter(n => !n.read_at && n.is_read !== true && n.read !== true);
      renderAll();
    } catch (e) { /* silent */ }
  }

  /* ---------------- boot ---------------- */
  function init() {
    bindPanel();
    ensureAlarmModal();
    if (window.Notification && Notification.permission === "default") { try { Notification.requestPermission(); } catch (e) { /* ignore */ } }
    const btn = $("ncBtn");
    if (btn) btn.addEventListener("show.bs.dropdown", () => { S.snoozeFor = null; renderPanel(true); });
    renderAll(true);
    pollRem(); pollTasks();
    setInterval(pollRem, REM_POLL_MS);
    setInterval(pollTasks, TASK_POLL_MS);
    setInterval(() => renderAll(), 30000);
    document.addEventListener("visibilitychange", () => { if (!document.hidden) { pollRem(); pollTasks(); } });
  }
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init); else init();

  window.GlobalReminders = { refresh: pollRem };
  window.LFNotifications = { counts, refresh: () => { pollRem(); pollTasks(); } };
})();