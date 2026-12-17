/* ==========================================================================
   LeadFlow — reusable Notes & Follow-ups  (window.LFActivity)
   Works on ANY record: lead, contact, company, deal.

   1) Activity panel (list + next follow-up + filters) — declarative:
        <div data-lf-activity data-subject-type="deal" data-subject-id="7"></div>
      or from JS:
        LFActivity.mount(el, { subject_type: 'deal', subject_id: 7 });     // calling it again on the same el switches record

   2) Floating composer (Note / Follow-up) from any button:
        <button data-lf-note="deal:7">Add note</button>
        <button data-lf-followup="contact:12">Follow-up</button>
      or:  LFActivity.compose({ subject_type: 'lead', subject_id: 5, mode: 'note' | 'fu', onSaved(){} })

   Every row shows which record it belongs to (Lead / Contact / Company / Deal). In the composer the "For" picker lets the
   user attach the note to the record itself or to any related record (e.g. on a lead page: the contact, company or a deal).

   Events (window): 'lfactivity:loaded'  {subject_type, subject_id, count, items}
                    'lfactivity:changed' {subject_type, subject_id}
   Methods: mount · unmount · refresh(el) · refreshAll · compose · close
   Config (set by the partial): window.LF_ACTIVITY_CONFIG = { csrf, routes:{index, context, store, update, status, destroy} }
   ========================================================================== */
(function () {
  'use strict';
  if (window.LFActivity) return;

  var CFG = window.LF_ACTIVITY_CONFIG || {};
  var R = CFG.routes || {};
  var KINDS = {
    lead:    { icon: 'funnel',            label: 'Lead' },
    contact: { icon: 'person-lines-fill', label: 'Contact' },
    company: { icon: 'building',          label: 'Company' },
    deal:    { icon: 'briefcase',         label: 'Deal' }
  };
  var DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
  var panels = [];
  var ctxCache = {};

  /* ------------------------------------------------------------ helpers ---- */
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function csrf() { var m = document.querySelector('meta[name="csrf-token"]'); return (m && m.content) || CFG.csrf || ''; }
  function store(k, v) { try { if (v === undefined) return JSON.parse(localStorage.getItem(k)); if (v === null) localStorage.removeItem(k); else localStorage.setItem(k, JSON.stringify(v)); } catch (e) { return null; } }
  function route(k, id) { return (R[k] || '').replace('__ID__', id); }
  function firstErr(j, fb) { if (j && j.errors) { var k = Object.keys(j.errors)[0]; if (k) return j.errors[k][0]; } return (j && j.message) || fb; }
  function kind(t) { return KINDS[t] || { icon: 'link-45deg', label: t }; }

  function api(url, method, body) {
    var o = { method: method || 'GET', credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() } };
    if (body) { o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(body); }
    return fetch(url, o).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        if (r.status === 419) j.message = 'Your session expired. Reload the page and sign in again.';
        if (!r.ok && !j.message) j.message = 'Something went wrong (' + r.status + '). Please try again.';
        j._ok = r.ok && j.success !== false;
        return j;
      });
    });
  }

  function toast(msg, variant) {
    var old = document.querySelector('.lfa-toast'); if (old) old.remove();
    var t = document.createElement('div');
    t.className = 'lfa-toast ' + (variant || 'ok'); t.setAttribute('role', 'status'); t.textContent = msg;
    document.body.appendChild(t);
    setTimeout(function () { t.style.opacity = '0'; setTimeout(function () { t.remove(); }, 300); }, 3200);
  }

  /* ------------------------------------------------------------ dates ---- */
  function pad(n) { return String(n).padStart(2, '0'); }
  function ymd(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
  function hm(d) { return pad(d.getHours()) + ':' + pad(d.getMinutes()); }
  function dOnly(s) { return (s || '').slice(0, 10); }
  function parseYmd(s) { var p = dOnly(s).split('-').map(Number); return new Date(p[0], (p[1] || 1) - 1, p[2] || 1); }
  function fmtTime(t) { if (!t) return ''; var p = t.split(':'), h = parseInt(p[0], 10); return (((h + 11) % 12) + 1) + ':' + p[1] + ' ' + (h >= 12 ? 'PM' : 'AM'); }
  function fmtDate(d) { var x = new Date(d); return isNaN(x) ? d : x.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }); }
  function shortDay(s) { return parseYmd(s).toLocaleDateString(undefined, { weekday: 'short', day: 'numeric', month: 'short' }); }
  function friendlyDay(s) {
    if (!s) return '';
    var today = new Date(); today.setHours(0, 0, 0, 0);
    var d = parseYmd(s), diff = Math.round((d - today) / 86400000);
    if (diff === 0) return 'Today'; if (diff === 1) return 'Tomorrow'; if (diff === -1) return 'Yesterday';
    if (diff > 1 && diff < 7) return DAYS[d.getDay()];
    var o = { weekday: 'short', day: 'numeric', month: 'short' }; if (d.getFullYear() !== today.getFullYear()) o.year = 'numeric';
    return d.toLocaleDateString(undefined, o);
  }
  function spanText(ms) {
    var m = Math.max(1, Math.round(Math.abs(ms) / 60000));
    if (m < 60) return m + (m === 1 ? ' min' : ' mins');
    var h = Math.round(m / 60); if (h < 24) return h + (h === 1 ? ' hour' : ' hours');
    var d = Math.round(h / 24); return d + (d === 1 ? ' day' : ' days');
  }
  function ago(iso) {
    var t = new Date(iso).getTime(); if (!iso || isNaN(t)) return '';
    var s = Math.max(0, (Date.now() - t) / 1000);
    if (s < 60) return 'just now'; if (s < 3600) return Math.floor(s / 60) + 'm ago'; if (s < 86400) return Math.floor(s / 3600) + 'h ago';
    if (s < 86400 * 30) return Math.floor(s / 86400) + 'd ago'; return fmtDate(iso);
  }
  function dueAt(r) { if (!r.reminder_date) return null; var t = new Date(dOnly(r.reminder_date) + 'T' + (r.reminder_time || '23:59:59')); return isNaN(t) ? null : t; }
  function isNote(r) { return (r.type || 'reminder') === 'note'; }
  function isMissed(r) {
    if (r.status === 'completed' || r.status === 'silent') return false;
    if (r.status === 'missed') return true;
    var d = dueAt(r); return d ? d.getTime() < Date.now() : false;
  }
  function whenText(r) { return r.reminder_date ? friendlyDay(r.reminder_date) + (r.reminder_time ? ' · ' + fmtTime(r.reminder_time) : '') : 'No date'; }
  function dueInfo(r) {
    var when = whenText(r);
    if (r.status === 'completed') return { k: 'done', label: 'Completed', when: when };
    if (r.status === 'silent') return { k: 'silent', label: 'Silenced', when: when };
    var d = dueAt(r); if (!d) return { k: 'nodate', label: 'No date set', when: when };
    if (isMissed(r)) return { k: 'overdue', label: 'Overdue by ' + spanText(Date.now() - d.getTime()), when: when };
    var today = dOnly(r.reminder_date) === ymd(new Date());
    return { k: today ? 'today' : 'upcoming', label: today ? 'Due today' : 'Upcoming', rel: 'in ' + spanText(d.getTime() - Date.now()), when: when };
  }
  function byDue(a, b) { return ((dOnly(a.reminder_date) || '9999-99-99') + (a.reminder_time || '23:59')).localeCompare((dOnly(b.reminder_date) || '9999-99-99') + (b.reminder_time || '23:59')); }
  function byIdDesc(a, b) { return b.id - a.id; }

  function nextBiz(n) { var d = new Date(), k = 0; while (k < n) { d.setDate(d.getDate() + 1); if (d.getDay() % 6) k++; } return d; }
  function presets() {
    var now = new Date(), out = [];
    function mk(key, label, full, dt, time) { out.push({ key: key, label: label, full: full, date: ymd(dt), time: time, sub: shortDay(ymd(dt)) + ' · ' + fmtTime(time) }); }
    var in1 = new Date(Math.ceil((now.getTime() + 3600000) / 300000) * 300000);
    mk('1h', 'In 1 hour', 'In 1 hour', in1, hm(in1));
    if (now.getHours() < 17 || (now.getHours() === 17 && now.getMinutes() < 30)) mk('eve', 'Today evening', 'Today evening (6:00 PM)', now, '18:00');
    var tom = new Date(now); tom.setDate(tom.getDate() + 1); mk('tom', 'Tomorrow', 'Tomorrow (' + DAYS[tom.getDay()] + ')', tom, '10:00');
    var b3 = nextBiz(3); mk('b3', 'In 3 business days', 'In 3 business days (' + DAYS[b3.getDay()] + ')', b3, '10:00');
    var mon = new Date(now); mon.setDate(mon.getDate() + ((8 - mon.getDay()) % 7 || 7)); mk('mon', 'Next week', 'Next week (Monday)', mon, '10:00');
    return out;
  }
  function preset(key) { var p = presets().filter(function (x) { return x.key === key; })[0] || presets()[0]; return Object.assign({}, p); }
  function customFull(date, time) { return date ? friendlyDay(date) + (time ? ' · ' + fmtTime(time) : '') : 'Pick a date'; }
  function inFuture(date, time) { if (!date) return false; var t = new Date(dOnly(date) + 'T' + (time || '23:59')); return !isNaN(t) && t.getTime() > Date.now(); }

  /** Safe mini-formatting for notes: **bold**, *italic*, ~~strike~~, "- " bullets, auto-linked URLs. Input is escaped first. */
  function fmtText(s) {
    function inline(t) {
      var h = esc(t);
      h = h.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>').replace(/(^|[^*\w])\*([^*\s][^*]*?)\*(?!\*)/g, '$1<em>$2</em>').replace(/~~(.+?)~~/g, '<s>$1</s>');
      return h.replace(/\bhttps?:\/\/[^\s<]*?(?=(?:&quot;|&#39;|&lt;|&gt;)|[.,;:!?)]*(?:\s|<|$))/g, function (u) { return '<a href="' + u + '" target="_blank" rel="noopener noreferrer">' + u + '</a>'; });
    }
    var out = [], list = [];
    function flush() { if (list.length) { out.push('<ul>' + list.map(function (x) { return '<li>' + inline(x) + '</li>'; }).join('') + '</ul>'); list = []; } }
    String(s == null ? '' : s).split(/\r?\n/).forEach(function (ln) {
      var m = ln.match(/^\s*[-•]\s+(.*)$/);
      if (m) list.push(m[1]); else { flush(); out.push(ln.trim() === '' ? '<br>' : '<div>' + inline(ln) + '</div>'); }
    });
    flush(); return out.join('');
  }

  /* ------------------------------------------------------------ popover ---- */
  var pop = null, popAnchor = null;
  function closePop() { if (pop) { pop.remove(); pop = null; popAnchor = null; } }
  function openPop(anchor, html, width, alignLeft) {
    if (pop && popAnchor === anchor) { closePop(); return null; }   // clicking the same trigger again closes it
    closePop();
    var el = document.createElement('div'); el.className = 'lfa-pop'; if (width) el.style.width = width + 'px';
    // Bootstrap offcanvas / modal trap focus inside themselves: without this the inputs here cannot be typed into
    el.addEventListener('focusin', function (e) { e.stopPropagation(); });
    el.innerHTML = html; document.body.appendChild(el); pop = el; popAnchor = anchor;
    var r = anchor.getBoundingClientRect();
    var left = Math.max(8, Math.min(alignLeft ? r.left : r.right - el.offsetWidth, innerWidth - el.offsetWidth - 8));
    var top = r.bottom + 6; if (top + el.offsetHeight > innerHeight - 8) top = Math.max(8, r.top - el.offsetHeight - 6);
    el.style.left = left + 'px'; el.style.top = top + 'px';
    return el;
  }
  function menu(anchor, items, width) {
    var html = items.map(function (it, i) {
      if (it.sep) return '<hr>';
      if (it.hd) return '<div class="hd">' + esc(it.hd) + '</div>';
      return '<button type="button" class="it' + (it.danger ? ' danger' : '') + (it.checked ? ' on' : '') + '" data-i="' + i + '">' + (it.icon ? '<i class="bi bi-' + it.icon + '"></i>' : '') + '<span>' + esc(it.label) + '</span>' + (it.sub ? '<small>' + esc(it.sub) + '</small>' : '') + '</button>';
    }).join('');
    var el = openPop(anchor, html, width); if (!el) return;
    el.addEventListener('click', function (e) { var b = e.target.closest('[data-i]'); if (!b) return; var it = items[+b.dataset.i]; closePop(); if (it.fn) it.fn(); });
    var f = el.querySelector('.it'); if (f) f.focus({ preventScroll: true });
  }
  document.addEventListener('mousedown', function (e) { if (pop && !pop.contains(e.target) && !(popAnchor && popAnchor.contains(e.target))) closePop(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && pop) { e.stopPropagation(); closePop(); } }, true);
  window.addEventListener('resize', closePop);

  /* =====================================================================
     ACTIVITY PANEL
     ===================================================================== */
  function mount(el, opts) {
    if (!el) return null;
    if (el._lfa) {   // same container, another record (e.g. the lead drawer moving to the next lead)
      var P0 = el._lfa;
      P0.type = opts.subject_type; P0.id = +opts.subject_id; P0.items = []; P0.loading = true; P0.error = ''; P0.limit = 15;
      render(P0); load(P0); return P0;
    }
    var rel = store('lfa.related');
    var P = { el: el, type: opts.subject_type, id: +opts.subject_id, items: [], related: [], subject: null, loading: true, error: '', filter: store('lfa.filter') || 'all', limit: 15, includeRelated: rel === null ? true : !!rel };
    if (['all', 'fu', 'note'].indexOf(P.filter) < 0) P.filter = 'all';
    el._lfa = P; el.classList.add('lfa'); panels.push(P);
    bindPanel(P); render(P); load(P);
    return P;
  }
  function unmount(el) { if (el && el._lfa) { panels = panels.filter(function (p) { return p !== el._lfa; }); delete el._lfa; } }
  function load(P) {
    var key = P.type + ':' + P.id;
    var q = '?subject_type=' + encodeURIComponent(P.type) + '&subject_id=' + P.id + '&related=' + (P.includeRelated ? 1 : 0);
    return api(R.index + q).then(function (j) {
      if (key !== P.type + ':' + P.id) return;   // the panel moved on to another record meanwhile
      P.loading = false;
      if (!j._ok) { P.error = j.message || 'Could not load notes and follow-ups.'; }
      else {
        P.error = ''; P.items = j.activities || []; P.subject = j.subject; P.related = j.related || [];
        ctxCache[key] = { subject: j.subject, related: j.related || [] };
      }
      render(P);
      if (!P.error) window.dispatchEvent(new CustomEvent('lfactivity:loaded', { detail: { subject_type: P.type, subject_id: P.id, count: P.items.length, items: P.items } }));
    }).catch(function () { P.loading = false; P.error = 'Network problem. Check your connection.'; render(P); });
  }
  function refreshAll() { panels = panels.filter(function (p) { return document.body.contains(p.el); }); panels.forEach(load); }

  function srcChip(P, r) {
    var s = r.subject; if (!s) return '';
    var k = kind(s.type), self = s.type === P.type && s.id === P.id;
    return '<a class="lfa-src lfk-' + esc(s.type) + (self ? ' self' : '') + '" href="' + esc(s.url || '#') + '" title="' + esc(k.label + ': ' + s.label) + '"><i class="bi bi-' + k.icon + '"></i><span>' + esc(s.label) + '</span><small>' + esc(k.label) + '</small></a>';
  }
  function aptBadge(t) { return t ? '<span class="lfa-apt"><i class="bi bi-' + (t === 'whatsapp' ? 'whatsapp' : 'camera-video') + '"></i>' + (t === 'whatsapp' ? 'WhatsApp' : 'Meeting') + '</span>' : ''; }

  function heroHtml(P, r) {
    var i = dueInfo(r), late = i.k === 'overdue';
    return '<div class="lfa-hero ' + i.k + '"><div class="lfa-hero-top"><span><i class="bi bi-' + (late ? 'exclamation-circle-fill' : 'alarm-fill') + ' me-1"></i>' + (late ? 'Needs attention' : 'Next follow-up') + '</span><span class="st">' + esc(late ? i.label : i.k === 'today' ? 'Due today · ' + i.rel : i.rel ? 'Due ' + i.rel : i.label) + '</span></div>' +
      '<div class="lfa-hero-when">' + esc(i.when) + '</div><div class="lfa-hero-note">' + esc(r.note) + '</div>' +
      '<div class="lfa-hero-foot">' + srcChip(P, r) + aptBadge(r.appointment_type) + '<span class="sp"></span>' +
      '<button type="button" class="lfa-hbtn primary" data-r="complete" data-id="' + r.id + '"><i class="bi bi-check2-circle"></i>Mark done</button>' +
      '<button type="button" class="lfa-hbtn" data-r="snooze" data-id="' + r.id + '"><i class="bi bi-clock-history"></i>Snooze<i class="bi bi-chevron-down"></i></button>' +
      '<button type="button" class="lfa-hbtn icon" data-r="more" data-id="' + r.id + '" aria-label="More actions"><i class="bi bi-three-dots"></i></button></div></div>';
  }
  function fuRow(P, r) {
    var i = dueInfo(r), done = r.status === 'completed', silent = r.status === 'silent';
    var ic = done ? ['done', 'check2-circle'] : silent ? ['mute', 'bell-slash'] : i.k === 'overdue' ? ['late', 'exclamation-circle'] : i.k === 'today' ? ['today', 'alarm'] : ['', 'alarm'];
    var st = i.k === 'overdue' ? '<span class="st late">' + esc(i.label) + '</span>' : (done || silent) ? '<span class="st">' + esc(i.label) + '</span>' : i.rel ? '<span class="st">' + esc(i.rel) + '</span>' : '';
    return '<div class="lfa-fu ' + i.k + '"><div class="lfa-ic ' + ic[0] + '"><i class="bi bi-' + ic[1] + '"></i></div>' +
      '<div class="bd"><div class="tx">' + esc(r.note) + '</div><div class="mt"><span class="when">' + esc(i.when) + '</span>' + st + aptBadge(r.appointment_type) + srcChip(P, r) + '</div></div>' +
      '<div class="acts">' +
      (done ? '' : '<button type="button" data-r="complete" data-id="' + r.id + '" title="Mark done" aria-label="Mark done"><i class="bi bi-check2"></i></button>') +
      (done ? '' : '<button type="button" data-r="snooze" data-id="' + r.id + '" title="Snooze" aria-label="Snooze"><i class="bi bi-clock-history"></i></button>') +
      '<button type="button" data-r="more" data-id="' + r.id + '" title="More" aria-label="More actions"><i class="bi bi-three-dots"></i></button></div></div>';
  }
  function noteCard(P, r) {
    var by = r.created_by ? '<span>' + esc(r.created_by.name) + '</span>' : '';
    var stamp = r.created_at ? '<span title="' + esc(fmtDate(r.created_at)) + '">' + esc(ago(r.created_at)) + '</span>' : '';
    return '<div class="lfa-note"><div class="lfa-ic note"><i class="bi bi-sticky"></i></div><div class="bd"><div class="tx">' + fmtText(r.note) + '</div>' +
      '<div class="mt">' + stamp + by + srcChip(P, r) + '</div></div>' +
      '<button type="button" class="del" data-r="del" data-id="' + r.id + '" title="Delete note" aria-label="Delete note"><i class="bi bi-trash"></i></button></div>';
  }
  function grp(title, n, cls) { return '<div class="lfa-grp ' + (cls || '') + '"><span>' + esc(title) + '</span><span class="n">' + n + '</span></div>'; }

  function bodyHtml(P) {
    var all = P.items;
    var fus = all.filter(function (r) { return !isNote(r); }), notes = all.filter(isNote).sort(byIdDesc);
    var open = fus.filter(function (r) { return r.status !== 'completed' && r.status !== 'silent'; });
    var overdue = open.filter(isMissed).sort(byDue), upcoming = open.filter(function (r) { return !isMissed(r); }).sort(byDue);
    var hero = overdue[0] || upcoming[0] || null;
    var closed = fus.filter(function (r) { return r.status === 'completed' || r.status === 'silent'; }).sort(byIdDesc);

    if (!all.length) return '<div class="lfa-empty"><div class="ic"><i class="bi bi-clock-history"></i></div><b>No activity yet</b><p>Add a note after your next call, or schedule a follow-up so this record never goes cold.</p></div>';

    var f = P.filter, h = '';
    if (f !== 'note' && hero) h += heroHtml(P, hero);
    h += '<div class="lfa-seg" role="tablist">' +
      '<button type="button" data-af="all" class="' + (f === 'all' ? 'on' : '') + '">All <b>' + all.length + '</b></button>' +
      '<button type="button" data-af="fu" class="' + (f === 'fu' ? 'on' : '') + '">Follow-ups <b>' + fus.length + '</b></button>' +
      '<button type="button" data-af="note" class="' + (f === 'note' ? 'on' : '') + '">Notes <b>' + notes.length + '</b></button></div>';

    var restOver = overdue.filter(function (r) { return r !== hero; }), restUp = upcoming.filter(function (r) { return r !== hero; });
    if (f !== 'note') {
      if (restOver.length) h += grp('Overdue', restOver.length, 'late') + '<div class="lfa-feed">' + restOver.map(function (r) { return fuRow(P, r); }).join('') + '</div>';
      if (restUp.length) h += grp('Upcoming', restUp.length) + '<div class="lfa-feed">' + restUp.map(function (r) { return fuRow(P, r); }).join('') + '</div>';
    }
    var history = (f === 'all' ? closed.concat(notes) : f === 'fu' ? closed : notes).sort(byIdDesc);
    if (history.length) {
      var title = f === 'all' ? 'History' : f === 'fu' ? 'Completed & silenced' : 'Notes';
      h += grp(title, history.length) + '<div class="lfa-feed">' + history.slice(0, P.limit).map(function (r) { return isNote(r) ? noteCard(P, r) : fuRow(P, r); }).join('') +
        (history.length > P.limit ? '<button type="button" class="lfa-more" data-a="more">Show ' + Math.min(15, history.length - P.limit) + ' more</button>' : '') + '</div>';
    }
    if (f === 'fu' && !fus.length) h += '<div class="lfa-empty slim"><p>No follow-ups yet.</p><button type="button" class="lfa-btn" data-a="fu">Schedule one</button></div>';
    if (f === 'note' && !notes.length) h += '<div class="lfa-empty slim"><p>No notes yet.</p><button type="button" class="lfa-btn" data-a="note">Add a note</button></div>';
    return h;
  }

  function render(P) {
    var h = '<div class="lfa-bar">' +
      '<button type="button" class="lfa-actbtn" data-a="note"><i class="bi bi-sticky"></i><span><b>Add note</b><small>Log a call, meeting or detail</small></span></button>' +
      '<button type="button" class="lfa-actbtn fu" data-a="fu"><i class="bi bi-alarm"></i><span><b>Schedule follow-up</b><small>Get reminded at the right time</small></span></button></div>' +
      '<label class="lfa-reltoggle"><input type="checkbox" data-a="rel"' + (P.includeRelated ? ' checked' : '') + '><span>Include related records</span><small>contact · company · deals · leads</small></label>';
    if (P.loading) h += '<div class="lfa-empty slim"><span class="lfa-spin"></span>Loading…</div>';
    else if (P.error) h += '<div class="lfa-empty slim err"><p>' + esc(P.error) + '</p><button type="button" class="lfa-btn" data-a="retry">Try again</button></div>';
    else h += bodyHtml(P);
    P.el.innerHTML = h;
  }

  /* ---- row actions ---- */
  function afterChange(P) {
    load(P);
    window.dispatchEvent(new CustomEvent('lfactivity:changed', { detail: { subject_type: P.type, subject_id: P.id } }));
    if (window.GlobalReminders && typeof window.GlobalReminders.refresh === 'function') window.GlobalReminders.refresh();
  }
  function reminderAction(P, act, id) {
    var p = act === 'del' ? api(route('destroy', id), 'DELETE') : api(route('status', id), 'POST', { status: act === 'complete' ? 'completed' : 'silent' });
    return p.then(function (j) {
      if (!j._ok) { toast(firstErr(j, 'Could not update.'), 'err'); return; }
      toast(act === 'del' ? 'Deleted' : act === 'complete' ? 'Marked as done' : 'Follow-up silenced', 'dark');
      afterChange(P);
    });
  }
  function rescheduleTo(P, id, date, time, label) {
    if (!inFuture(date, time)) { toast('Pick a time in the future.', 'err'); return; }
    api(route('update', id), 'PATCH', { reminder_date: date, reminder_time: time || null }).then(function (j) {
      if (!j._ok) { toast(firstErr(j, 'Could not reschedule.'), 'err'); return; }
      toast('Follow-up set for ' + (label || customFull(date, time)), 'dark'); afterChange(P);
    });
  }
  function reschedulePop(P, anchor, r) {
    var tomorrow = preset('tom');
    var d0 = r.reminder_date && inFuture(r.reminder_date, r.reminder_time) ? dOnly(r.reminder_date) : tomorrow.date;
    var t0 = (r.reminder_time || '10:00').slice(0, 5);
    var el = openPop(anchor, '<div class="hd">Reschedule follow-up</div><div class="dates"><input type="date" class="form-control form-control-sm" data-d value="' + esc(d0) + '" aria-label="Date"><input type="time" class="form-control form-control-sm" data-t value="' + esc(t0) + '" aria-label="Time"></div>' +
      '<div class="dates"><button type="button" class="btn btn-primary btn-sm w-100" data-save>Save</button></div>', 290);
    if (!el) return;
    el.querySelector('[data-save]').addEventListener('click', function () {
      var d = el.querySelector('[data-d]').value, t = el.querySelector('[data-t]').value;
      if (!d) { toast('Pick a date.', 'err'); return; }
      closePop(); rescheduleTo(P, r.id, d, t, customFull(d, t));
    });
  }
  function reminderClick(P, btn) {
    var act = btn.dataset.r, id = parseInt(btn.dataset.id, 10);
    var r = P.items.filter(function (x) { return x.id === id; })[0]; if (!r) return;
    if (act === 'snooze') {
      var items = [{ hd: 'Snooze until' }].concat(presets().map(function (p) { return { label: p.label, sub: p.sub, icon: 'clock', fn: function () { rescheduleTo(P, id, p.date, p.time, p.full); } }; }));
      items.push({ sep: true }, { label: 'Pick date & time…', icon: 'calendar3', fn: function () { reschedulePop(P, btn, r); } });
      menu(btn, items, 340);
    } else if (act === 'more') {
      var m = [];
      if (r.status !== 'completed') m.push({ label: 'Reschedule…', icon: 'calendar3', fn: function () { reschedulePop(P, btn, r); } });
      if (r.status === 'silent' && r.reminder_date) m.push({ label: 'Reactivate', icon: 'bell', fn: function () { rescheduleTo(P, id, dOnly(r.reminder_date), (r.reminder_time || '').slice(0, 5), null); } });
      else if (r.status === 'scheduled' || r.status === 'missed') m.push({ label: 'Silence alarm', icon: 'bell-slash', fn: function () { reminderAction(P, 'silence', id); } });
      m.push({ sep: true }, { label: 'Delete', icon: 'trash', danger: true, fn: function () { if (confirm('Delete this follow-up?')) reminderAction(P, 'del', id); } });
      menu(btn, m, 220);
    } else if (act === 'del') { if (confirm(isNote(r) ? 'Delete this note?' : 'Delete this follow-up?')) reminderAction(P, 'del', id); }
    else reminderAction(P, act, id);
  }

  function bindPanel(P) {
    P.el.addEventListener('click', function (e) {
      var a = e.target.closest('[data-a]');
      if (a && a.dataset.a !== 'rel') {
        var act = a.dataset.a;
        if (act === 'note' || act === 'fu') compose({ subject_type: P.type, subject_id: P.id, mode: act });
        else if (act === 'retry') { P.loading = true; P.error = ''; render(P); load(P); }
        else if (act === 'more') { P.limit += 15; render(P); }
        return;
      }
      var af = e.target.closest('[data-af]');
      if (af) { P.filter = af.dataset.af; store('lfa.filter', P.filter); P.limit = 15; render(P); return; }
      var r = e.target.closest('[data-r]');
      if (r) reminderClick(P, r);
    });
    P.el.addEventListener('change', function (e) {
      if (e.target.matches('[data-a="rel"]')) { P.includeRelated = e.target.checked; store('lfa.related', P.includeRelated); P.loading = true; render(P); load(P); }
    });
  }

  /* =====================================================================
     FLOATING COMPOSER
     ===================================================================== */
  var W = { el: null, open: false, mode: 'note', origin: null, ctx: null, min: false, big: false, drafts: {}, pos: store('lfa.win.pos'), cb: null };

  function winHtml() {
    return '<div class="lfa-win-h" tabindex="0" title="Drag to move · double-click to reset">' +
      '<button type="button" class="lfa-win-ic" data-win="min" title="Minimise" aria-label="Minimise"><i class="bi bi-chevron-down"></i></button>' +
      '<div class="lfa-modes" role="tablist"><button type="button" data-mode="note" class="on"><i class="bi bi-sticky"></i>Note</button><button type="button" data-mode="fu"><i class="bi bi-alarm"></i>Follow-up</button></div>' +
      '<div class="sp"><i class="bi bi-grip-horizontal"></i></div>' +
      '<button type="button" class="lfa-win-ic" data-win="big" title="Expand" aria-label="Expand"><i class="bi bi-arrows-angle-expand"></i></button>' +
      '<button type="button" class="lfa-win-ic" data-win="close" title="Close" aria-label="Close"><i class="bi bi-x-lg"></i></button></div>' +
      '<div class="lfa-win-body">' +
      '<div class="lfa-for"><span class="lbl">For</span><button type="button" class="lfa-forbtn" data-k="for" aria-haspopup="listbox" title="Choose which record this is for"></button></div>' +
      '<div class="lfa-ed"><textarea data-k="text" maxlength="1000" rows="4" aria-label="Text"></textarea>' +
      '<div class="lfa-tools only-note">' +
      '<button type="button" data-fmt="b" title="Bold (Ctrl+B)" aria-label="Bold"><i class="bi bi-type-bold"></i></button>' +
      '<button type="button" data-fmt="i" title="Italic (Ctrl+I)" aria-label="Italic"><i class="bi bi-type-italic"></i></button>' +
      '<button type="button" data-fmt="s" title="Strikethrough" aria-label="Strikethrough"><i class="bi bi-type-strikethrough"></i></button>' +
      '<button type="button" data-fmt="list" title="Bulleted list" aria-label="Bulleted list"><i class="bi bi-list-ul"></i></button>' +
      '<button type="button" data-fmt="link" title="Insert link" aria-label="Insert link"><i class="bi bi-link-45deg"></i></button>' +
      '<span class="cnt" data-k="cnt">0 / 1000</span></div>' +
      '<div class="lfa-tools only-fu"><span class="cnt" data-k="cnt2">0 / 1000</span></div></div>' +
      '<div class="lfa-sec only-fu"><div class="lfa-lbl">When</div><div class="lfa-chips" data-k="chips"></div>' +
      '<div class="lfa-dt"><input type="date" class="form-control" data-wd aria-label="Date"><input type="time" class="form-control" data-wt aria-label="Time"></div>' +
      '<div class="lfa-sum"><i class="bi bi-calendar-check"></i><span data-k="sum"></span></div>' +
      '<div class="lfa-lbl" style="margin-top:14px">Type</div><div class="lfa-apts">' +
      '<label><input type="radio" name="lfaApt" value="" checked><span><i class="bi bi-alarm"></i>Any</span></label>' +
      '<label><input type="radio" name="lfaApt" value="whatsapp"><span><i class="bi bi-whatsapp"></i>WhatsApp</span></label>' +
      '<label><input type="radio" name="lfaApt" value="meeting"><span><i class="bi bi-camera-video"></i>Meeting</span></label></div></div>' +
      '<div class="lfa-sec only-note"><div class="lfa-fucheck"><input type="checkbox" class="form-check-input m-0" id="lfaFuCheck" data-k="fucheck"><label for="lfaFuCheck">Create a follow-up reminder</label>' +
      '<button type="button" class="lfa-whenbtn" data-k="whenbtn"></button></div>' +
      '<div class="lfa-dt d-none" data-k="notedt"><input type="date" class="form-control" data-wd aria-label="Follow-up date"><input type="time" class="form-control" data-wt aria-label="Follow-up time"></div></div>' +
      '<div class="lfa-foot"><span class="msg" data-k="msg" role="alert"></span><button type="button" class="btn btn-primary btn-sm" data-k="submit">Create note</button></div></div>';
  }
  function k(name) { return W.el.querySelector('[data-k="' + name + '"]'); }
  function wk() { return W.origin.type + ':' + W.origin.id; }
  function draft() {
    var key = wk(), d = W.drafts[key];
    if (!d) d = W.drafts[key] = { note: '', fu: '', withFu: false, noteWhen: null, fuWhen: null, apt: '', target: key };
    if (!d.noteWhen) d.noteWhen = preset('b3');
    if (!d.fuWhen) d.fuWhen = preset('tom');
    return d;
  }
  function wp() { return W.mode === 'note' ? 'noteWhen' : 'fuWhen'; }
  function msg(t) { k('msg').textContent = t || ''; }

  function ensureWin() {
    if (W.el) return;
    var el = W.el = document.createElement('div');
    el.className = 'lfa-win is-note'; el.setAttribute('role', 'dialog'); el.setAttribute('aria-label', 'Add note'); el.hidden = true;
    // the lead drawer is a Bootstrap offcanvas that steals focus from anything outside it — keep typing working here
    el.addEventListener('focusin', function (e) { e.stopPropagation(); });
    el.innerHTML = winHtml(); document.body.appendChild(el);
    bindWin();
  }
  function clampWin(x, y) {
    var el = W.el, w = el.offsetWidth, h = el.offsetHeight;
    x = Math.max(0, Math.min(x, innerWidth - w)); y = Math.max(0, Math.min(y, innerHeight - h));
    el.style.left = x + 'px'; el.style.top = y + 'px'; return { x: x, y: y };
  }
  function reclamp() { if (!W.open || innerWidth < 768) return; var r = W.el.getBoundingClientRect(); clampWin(r.left, r.top); }
  function placeWin() {
    var el = W.el;
    if (innerWidth < 768) { el.style.left = el.style.top = ''; return; }
    if (W.pos) { clampWin(W.pos.x, W.pos.y); return; }
    clampWin(innerWidth - el.offsetWidth - 20, innerHeight - el.offsetHeight - 20);
  }
  function toggleMin(force) {
    var el = W.el; W.min = force === undefined ? !W.min : force;
    el.classList.toggle('min', W.min);
    el.querySelector('[data-win="min"] i').className = 'bi bi-chevron-' + (W.min ? 'up' : 'down');
    reclamp();
  }
  function toggleBig() {
    var el = W.el; W.big = !W.big; el.classList.toggle('big', W.big); el.style.width = el.style.height = '';
    el.querySelector('[data-win="big"] i').className = 'bi bi-arrows-angle-' + (W.big ? 'contract' : 'expand'); reclamp();
  }

  function targetList() { var c = W.ctx; return c ? [c.subject].concat(c.related || []) : []; }
  function targetMeta(d) { var t = targetList().filter(function (x) { return x.type + ':' + x.id === d.target; })[0]; return t || null; }

  function kic(type) { return '<span class="lfa-kic lfk-' + esc(type) + '"><i class="bi bi-' + kind(type).icon + '"></i></span>'; }
  function renderFor(d) {
    var list = targetList(), btn = k('for');
    if (!list.length) { btn.className = 'lfa-forbtn single'; btn.disabled = true; btn.innerHTML = '<span class="lfa-spin"></span><span class="nm">Loading…</span>'; return; }
    var t = targetMeta(d) || list[0], single = list.length < 2;
    btn.disabled = false;
    btn.className = 'lfa-forbtn lfk-' + t.type + (single ? ' single' : '');
    btn.innerHTML = kic(t.type) + '<span class="nm">' + esc(t.label) + '</span><span class="ty">' + esc(kind(t.type).label) + '</span>' + (single ? '' : '<i class="bi bi-chevron-down ch"></i>');
  }

  /* HubSpot-style "associate with" picker: this record first, then its related records, searchable when the list is long */
  function openTargetPicker(anchor) {
    var d = draft(), list = targetList(); if (list.length < 2) return;
    var cur = d.target || wk();
    function row(x, i) {
      var v = x.type + ':' + x.id, isOrigin = i === 0;
      return '<button type="button" class="lfa-pit' + (v === cur ? ' on' : '') + '" role="option" data-v="' + esc(v) + '" data-s="' + esc((x.label + ' ' + kind(x.type).label).toLowerCase()) + '">' + kic(x.type) +
        '<span class="tx"><b>' + esc(x.label) + '</b><small>' + esc(kind(x.type).label) + (isOrigin ? ' · This record' : '') + '</small></span><i class="bi bi-check2 ck"></i></button>';
    }
    var html = (list.length > 6 ? '<div class="lfa-psrch"><i class="bi bi-search"></i><input type="text" data-q placeholder="Search records…" autocomplete="off" spellcheck="false" aria-label="Search records"></div>' : '') +
      '<div class="lfa-plist" role="listbox"><div class="hd">This record</div>' + row(list[0], 0) +
      '<div class="hd" data-rel>Related records</div>' + list.slice(1).map(function (x, i) { return row(x, i + 1); }).join('') +
      '<div class="lfa-pnone" hidden>No records found</div></div>';
    var el = openPop(anchor, html, Math.max(anchor.offsetWidth, 320), true); if (!el) return;
    var q = el.querySelector('[data-q]');
    function rows() { return [].slice.call(el.querySelectorAll('.lfa-pit')); }
    function vis() { return rows().filter(function (b) { return !b.hidden; }); }
    function pick(v) { closePop(); d.target = v; renderWin(); k('text').focus(); }
    el.addEventListener('click', function (e) { var b = e.target.closest('.lfa-pit'); if (b) pick(b.dataset.v); });
    el.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && e.target === q) { var f = vis()[0]; if (f) { e.preventDefault(); pick(f.dataset.v); } return; }
      if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
      e.preventDefault();
      var items = vis(); if (!items.length) return;
      var i = items.indexOf(document.activeElement);
      items[e.key === 'ArrowDown' ? (i + 1) % items.length : (i <= 0 ? items.length - 1 : i - 1)].focus();
    });
    if (q) {
      q.addEventListener('input', function () {
        var t = q.value.trim().toLowerCase(), all = rows(), n = 0;
        all.forEach(function (b) { var ok = !t || b.dataset.s.indexOf(t) > -1; b.hidden = !ok; if (ok) n++; });
        el.querySelector('[data-rel]').hidden = !all.slice(1).some(function (b) { return !b.hidden; });
        el.querySelector('.lfa-pnone').hidden = n > 0;
      });
      q.focus();
    } else { var on = el.querySelector('.lfa-pit.on') || el.querySelector('.lfa-pit'); if (on) on.focus({ preventScroll: true }); }
  }
  function renderWhen() {
    var d = draft(), w = d[wp()];
    k('fucheck').checked = d.withFu;
    k('whenbtn').disabled = !d.withFu;
    k('whenbtn').innerHTML = esc(w.full) + '<i class="bi bi-chevron-down"></i>';
    k('notedt').classList.toggle('d-none', !(d.withFu && w.key === 'custom'));
    k('chips').innerHTML = presets().map(function (p) { return '<button type="button" class="lfa-chipbtn ' + (w.key === p.key ? 'on' : '') + '" data-p="' + p.key + '"><b>' + esc(p.label) + '</b><small>' + esc(p.sub) + '</small></button>'; }).join('') +
      '<button type="button" class="lfa-chipbtn ' + (w.key === 'custom' ? 'on' : '') + '" data-p="custom"><b>Custom</b><small>Pick date &amp; time</small></button>';
    W.el.querySelectorAll('[data-wd]').forEach(function (i) { if (i.value !== w.date) i.value = w.date || ''; });
    W.el.querySelectorAll('[data-wt]').forEach(function (i) { if (i.value !== w.time) i.value = w.time || ''; });
    k('sum').textContent = customFull(w.date, w.time) + (inFuture(w.date, w.time) ? '' : ' · already passed');
  }
  function updateCount() { var n = k('text').value.length; ['cnt', 'cnt2'].forEach(function (id) { var c = k(id); c.textContent = n + ' / 1000'; c.classList.toggle('warn', n > 950); }); }
  function renderWin() {
    if (!W.origin) return;
    var d = draft(), note = W.mode === 'note', el = W.el;
    el.classList.toggle('is-note', note); el.classList.toggle('is-fu', !note);
    el.setAttribute('aria-label', note ? 'Add note' : 'Schedule follow-up');
    el.querySelectorAll('[data-mode]').forEach(function (b) { var on = b.dataset.mode === W.mode; b.classList.toggle('on', on); b.setAttribute('aria-selected', on ? 'true' : 'false'); });
    var ta = k('text'), v = note ? d.note : d.fu; if (ta.value !== v) ta.value = v;
    var tm = targetMeta(d);
    ta.placeholder = note ? 'Start typing to leave a note…' : 'What needs to happen? Optional — defaults to “Follow up with ' + (tm ? tm.label : 'this record') + '”';
    el.querySelectorAll('input[name="lfaApt"]').forEach(function (r) { r.checked = r.value === (d.apt || ''); });
    k('submit').textContent = note ? (d.withFu ? 'Create note & follow-up' : 'Create note') : 'Schedule follow-up';
    renderFor(d); renderWhen(); updateCount(); msg(''); reclamp();
  }

  function compose(o) {
    if (!o || !o.subject_type || !o.subject_id) return;
    ensureWin();
    W.origin = { type: o.subject_type, id: +o.subject_id };
    if (o.mode) W.mode = o.mode;
    W.cb = o.onSaved || null; W.open = true; W.el.hidden = false;
    if (W.min) toggleMin(false);
    var key = wk(); W.ctx = ctxCache[key] || null;
    renderWin(); placeWin();
    if (!W.ctx) {
      api(R.context + '?subject_type=' + encodeURIComponent(W.origin.type) + '&subject_id=' + W.origin.id).then(function (j) {
        if (!j._ok) { msg(firstErr(j, 'Could not open this record.')); return; }
        ctxCache[key] = { subject: j.subject, related: j.related || [] };
        if (W.open && wk() === key) { W.ctx = ctxCache[key]; renderWin(); }
      });
    }
    setTimeout(function () { var t = k('text'); if (W.open) { t.focus(); t.setSelectionRange(t.value.length, t.value.length); } }, 40);
  }
  function closeWin() { W.open = false; if (W.el) W.el.hidden = true; }

  function applyFmt(kindName) {
    var ta = k('text'); ta.focus();
    var s = ta.selectionStart, e = ta.selectionEnd, v = ta.value, sel = v.slice(s, e);
    if (kindName === 'list') {
      var a = v.lastIndexOf('\n', s - 1) + 1, bi = v.indexOf('\n', e), b = bi === -1 ? v.length : bi;
      var block = v.slice(a, b).split('\n').map(function (x) { return /^\s*[-•]\s/.test(x) ? x : '- ' + x; }).join('\n');
      ta.value = v.slice(0, a) + block + v.slice(b); ta.setSelectionRange(a, a + block.length);
    } else if (kindName === 'link') {
      var ins = sel && /^https?:\/\//.test(sel) ? sel : 'https://';
      ta.value = v.slice(0, s) + ins + v.slice(e); ta.setSelectionRange(s + ins.length, s + ins.length);
    } else {
      var m = { b: '**', i: '*', s: '~~' }[kindName], txt = sel || 'text';
      ta.value = v.slice(0, s) + m + txt + m + v.slice(e); ta.setSelectionRange(s + m.length, s + m.length + txt.length);
    }
    ta.dispatchEvent(new Event('input', { bubbles: true }));
  }

  function submit() {
    var d = draft(), note = W.mode === 'note', text = k('text').value.trim(), w = d[wp()], btn = k('submit');
    var parts = (d.target || wk()).split(':'), tm = targetMeta(d), name = tm ? tm.label : 'this record';
    var base = { subject_type: parts[0], subject_id: +parts[1] };
    msg('');
    if (note && !text) { msg('Write something first.'); k('text').focus(); return; }
    if ((!note || d.withFu) && !inFuture(w.date, w.time)) { msg('Pick a follow-up time in the future.'); return; }
    btn.disabled = true;

    var p;
    if (note) {
      p = api(R.store, 'POST', Object.assign({ type: 'note', note: text }, base)).then(function (j) {
        if (!j._ok) throw new Error(firstErr(j, 'Could not save the note.'));
        d.note = '';
        if (!d.withFu) { toast('Note added'); return; }
        var snip = text.replace(/[*~]/g, '').replace(/\s+/g, ' ').slice(0, 120);
        return api(R.store, 'POST', Object.assign({ type: 'reminder', note: 'Follow up: ' + snip, reminder_date: w.date, reminder_time: w.time || null }, base)).then(function (j2) {
          if (j2._ok) { d.withFu = false; toast('Note added · follow-up set for ' + w.full, 'dark'); }
          else toast('Note saved, but the follow-up failed: ' + firstErr(j2, 'unknown error'), 'err');
        });
      });
    } else {
      p = api(R.store, 'POST', Object.assign({ type: 'reminder', note: text || 'Follow up with ' + name, reminder_date: w.date, reminder_time: w.time || null, appointment_type: d.apt || null }, base)).then(function (j) {
        if (!j._ok) throw new Error(firstErr(j, 'Could not schedule the follow-up.'));
        d.fu = ''; d.apt = ''; toast('Follow-up scheduled · ' + w.full);
      });
    }
    p.then(function () {
      btn.disabled = false; closeWin(); refreshAll();
      window.dispatchEvent(new CustomEvent('lfactivity:changed', { detail: base }));
      if (window.GlobalReminders && typeof window.GlobalReminders.refresh === 'function') window.GlobalReminders.refresh();
      if (typeof W.cb === 'function') { try { W.cb(base); } catch (e) { console.error(e); } }
    }).catch(function (e) { btn.disabled = false; msg(e.message || 'Something went wrong. Please try again.'); });
  }

  function bindWin() {
    var el = W.el, handle = el.querySelector('.lfa-win-h'), drag = null;
    handle.addEventListener('pointerdown', function (e) {
      if (e.button !== 0 || e.target.closest('button') || innerWidth < 768) return;
      var r = el.getBoundingClientRect(); drag = { dx: e.clientX - r.left, dy: e.clientY - r.top };
      handle.setPointerCapture(e.pointerId); el.classList.add('dragging');
    });
    handle.addEventListener('pointermove', function (e) { if (drag) clampWin(e.clientX - drag.dx, e.clientY - drag.dy); });
    function end() { if (!drag) return; drag = null; el.classList.remove('dragging'); var r = el.getBoundingClientRect(); W.pos = { x: Math.round(r.left), y: Math.round(r.top) }; store('lfa.win.pos', W.pos); }
    handle.addEventListener('pointerup', end); handle.addEventListener('pointercancel', end);
    handle.addEventListener('dblclick', function (e) { if (e.target.closest('button')) return; W.pos = null; store('lfa.win.pos', null); placeWin(); });
    window.addEventListener('resize', reclamp);

    el.addEventListener('click', function (e) {
      var b = e.target.closest('button'); if (!b) return;
      if (b.dataset.win === 'close') closeWin();
      else if (b.dataset.win === 'min') toggleMin();
      else if (b.dataset.win === 'big') toggleBig();
      else if (b.dataset.mode) { W.mode = b.dataset.mode; renderWin(); k('text').focus(); }
      else if (b.dataset.fmt) applyFmt(b.dataset.fmt);
      else if (b.dataset.p) {
        var d = draft(), prop = wp();
        if (b.dataset.p === 'custom') { var c = d[prop]; d[prop] = { key: 'custom', date: c.date, time: c.time || '10:00', full: customFull(c.date, c.time || '10:00') }; }
        else d[prop] = preset(b.dataset.p);
        renderWhen();
      }
      else if (b.dataset.k === 'whenbtn') {
        var dd = draft();
        menu(b, presets().map(function (p) { return { label: p.full, sub: p.sub, checked: dd.noteWhen.key === p.key, fn: function () { dd.noteWhen = Object.assign({}, p); renderWhen(); } }; })
          .concat([{ sep: true }, { label: 'Pick date & time…', icon: 'calendar3', fn: function () { var c = dd.noteWhen; dd.noteWhen = { key: 'custom', date: c.date, time: c.time || '10:00', full: customFull(c.date, c.time || '10:00') }; renderWhen(); } }]), 330);
      }
      else if (b.dataset.k === 'for') openTargetPicker(b);
      else if (b.dataset.k === 'submit') submit();
    });
    k('text').addEventListener('input', function (e) { var d = draft(); if (W.mode === 'note') d.note = e.target.value; else d.fu = e.target.value; updateCount(); msg(''); });
    k('text').addEventListener('keydown', function (e) {
      if ((e.ctrlKey || e.metaKey) && W.mode === 'note' && e.key.toLowerCase() === 'b') { e.preventDefault(); applyFmt('b'); }
      else if ((e.ctrlKey || e.metaKey) && W.mode === 'note' && e.key.toLowerCase() === 'i') { e.preventDefault(); applyFmt('i'); }
    });
    el.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !pop) { e.stopPropagation(); closeWin(); }
      else if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') { e.preventDefault(); submit(); }
    });
    k('fucheck').addEventListener('change', function (e) { draft().withFu = e.target.checked; renderWin(); });
    el.addEventListener('change', function (e) {
      var d = draft(), prop = wp();
      if (e.target.name === 'lfaApt') { d.apt = e.target.value; return; }
      if (e.target.matches('[data-wd],[data-wt]')) {
        var box = e.target.closest('.lfa-dt'), dI = box.querySelector('[data-wd]'), tI = box.querySelector('[data-wt]');
        d[prop] = { key: 'custom', date: dI.value, time: tI.value, full: customFull(dI.value, tI.value) }; renderWhen();
      }
    });
  }

  /* ------------------------------------------------------------ auto wiring ---- */
  function splitRef(v) { var p = String(v || '').split(':'); return p.length === 2 && p[1] ? { subject_type: p[0], subject_id: +p[1] } : null; }
  document.addEventListener('click', function (e) {
    var n = e.target.closest('[data-lf-note],[data-lf-followup]'); if (!n) return;
    var ref = splitRef(n.getAttribute('data-lf-note') || n.getAttribute('data-lf-followup')); if (!ref) return;
    e.preventDefault(); compose(Object.assign(ref, { mode: n.hasAttribute('data-lf-note') ? 'note' : 'fu' }));
  });
  function autoMount() {
    document.querySelectorAll('[data-lf-activity]').forEach(function (el) {
      if (!el._lfa) mount(el, { subject_type: el.getAttribute('data-subject-type'), subject_id: el.getAttribute('data-subject-id') });
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', autoMount); else autoMount();

  window.LFActivity = {
    mount: mount, unmount: unmount,
    refresh: function (el) { if (el && el._lfa) load(el._lfa); },
    refreshAll: refreshAll,
    compose: compose,
    close: closeWin
  };
})();