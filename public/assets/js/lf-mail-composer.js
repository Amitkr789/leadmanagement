/* ==========================================================================
   LeadFlow — reusable mail composer  (window.LFMail)
   Loaded by  resources/views/partials/mail-composer.blade.php  ONLY when the workspace plan includes "integrations".

   From any page / script:
       LFMail.open({ to: 'rahul@example.com', subject: 'Quotation', lead_id: 42 });

   Or declaratively — any element, no JS needed:
       <button data-lf-mail="rahul@example.com" data-lf-subject="Quotation" data-lf-lead="42">Email</button>

   Options:  to, cc, bcc (string | string[]) · subject · body (plain text) · html (rich) · from (integration id)
             lead_id, contact_id, company_id, deal_id (logged with the e-mail) · onSent(result)
   Events :  window 'lfmail:sent' {detail:{message, email_id, to, subject, lead_id, ...}}
   Methods:  LFMail.open(opts) · LFMail.close() · LFMail.isOpen() · LFMail.refreshAccounts()

   Config (set by the partial):  window.LF_MAIL_CONFIG = { csrf, routes:{accounts, send, hub, contacts}, me }
   ========================================================================== */
(function () {
  'use strict';
  if (window.LFMail) return;

  var CFG = window.LF_MAIL_CONFIG || {};
  var R = CFG.routes || {};
  var MAX_FILES = 5, MAX_FILE = 10 * 1024 * 1024, MAX_TOTAL = 15 * 1024 * 1024;
  var BLOCKED = ['exe', 'bat', 'cmd', 'com', 'scr', 'js', 'jse', 'vbs', 'vbe', 'msi', 'jar', 'ps1', 'sh', 'dll', 'lnk', 'apk'];
  var EMAIL_RE = /^[^\s@<>,;"']+@[^\s@<>,;"']+\.[^\s@<>,;"']{2,}$/;
  var FIND_RE = /[^\s,;<>"'()]+@[^\s,;<>"'()]+\.[^\s,;<>"'()]+/g;
  var POS_KEY = 'lf_mail_pos', DRAFT_KEY = 'lf_mail_draft';

  var S = null;           // state of the open window, null when closed
  var accounts = null, accountsAt = 0;

  /* ------------------------------------------------------------ helpers ---- */
  function $(sel, root) { return (root || document).querySelector(sel); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function csrf() { var m = document.querySelector('meta[name="csrf-token"]'); return (m && m.content) || CFG.csrf || ''; }
  function store(k, v) { try { if (v === undefined) return JSON.parse(localStorage.getItem(k)); if (v === null) localStorage.removeItem(k); else localStorage.setItem(k, JSON.stringify(v)); } catch (e) { return null; } }
  function toArr(v) { if (!v) return []; if (Array.isArray(v)) return v; return String(v).split(/[,;]+/).map(function (x) { return x.trim(); }).filter(Boolean); }
  function bytes(n) { return n < 1024 ? n + ' B' : n < 1048576 ? Math.round(n / 1024) + ' KB' : (n / 1048576).toFixed(1) + ' MB'; }
  function ext(name) { var m = /\.([^.]+)$/.exec(name || ''); return m ? m[1].toLowerCase() : ''; }
  function fileIcon(name) { var e = ext(name); if (['png', 'jpg', 'jpeg', 'gif', 'webp', 'svg'].indexOf(e) > -1) return 'bi-file-earmark-image'; if (e === 'pdf') return 'bi-file-earmark-pdf'; if (['xls', 'xlsx', 'csv'].indexOf(e) > -1) return 'bi-file-earmark-spreadsheet'; if (['doc', 'docx', 'txt'].indexOf(e) > -1) return 'bi-file-earmark-text'; if (['zip', 'rar', '7z'].indexOf(e) > -1) return 'bi-file-earmark-zip'; return 'bi-file-earmark'; }
  function textToHtml(t) { return esc(t).replace(/\r?\n/g, '<br>'); }
  function initials(s) { return String(s || '?').trim().split(/\s+/).slice(0, 2).map(function (w) { return w[0]; }).join('').toUpperCase() || '?'; }

  /* a tiny allow-list cleaner for html passed in by page code (the server cleans again before sending) */
  function cleanHtml(html) {
    var doc = new DOMParser().parseFromString('<body>' + html + '</body>', 'text/html');
    var ok = ['P', 'BR', 'B', 'STRONG', 'I', 'EM', 'U', 'UL', 'OL', 'LI', 'A', 'DIV', 'SPAN', 'BLOCKQUOTE', 'H1', 'H2', 'H3', 'HR'];
    (function walk(n) {
      Array.prototype.slice.call(n.childNodes).forEach(function (c) {
        if (c.nodeType === 8) { n.removeChild(c); return; }
        if (c.nodeType !== 1) return;
        if (['SCRIPT', 'STYLE', 'IFRAME', 'OBJECT', 'EMBED', 'FORM', 'SVG', 'LINK', 'META'].indexOf(c.tagName) > -1) { n.removeChild(c); return; }
        walk(c);
        var href = c.tagName === 'A' ? (c.getAttribute('href') || '') : '';
        Array.prototype.slice.call(c.attributes).forEach(function (a) { c.removeAttribute(a.name); });
        if (ok.indexOf(c.tagName) < 0) { while (c.firstChild) n.insertBefore(c.firstChild, c); n.removeChild(c); return; }
        if (c.tagName === 'A') {
          if (/^(https?:|mailto:|tel:)/i.test(href.trim())) { c.setAttribute('href', href.trim()); c.setAttribute('target', '_blank'); c.setAttribute('rel', 'noopener noreferrer'); }
          else { while (c.firstChild) n.insertBefore(c.firstChild, c); n.removeChild(c); }
        }
      });
    })(doc.body);
    return doc.body.innerHTML;
  }

  function toast(msg, kind) {
    var old = document.querySelector('.lfm-toast'); if (old) old.remove();
    var t = document.createElement('div');
    t.className = 'lfm-toast ' + (kind || 'ok'); t.setAttribute('role', 'status');
    t.innerHTML = '<i class="bi ' + (kind === 'err' ? 'bi-exclamation-circle-fill' : 'bi-check-circle-fill') + '"></i><span>' + esc(msg) + '</span>';
    document.body.appendChild(t);
    setTimeout(function () { t.style.transition = 'opacity .3s'; t.style.opacity = '0'; setTimeout(function () { t.remove(); }, 320); }, 4200);
  }

  function api(url, opts) {
    opts = opts || {};
    opts.headers = Object.assign({ 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() }, opts.headers || {});
    opts.credentials = 'same-origin';
    return fetch(url, opts).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        if (r.status === 419) j.message = 'Your session expired. Reload the page and sign in again.';
        if (r.status === 403 && j.code === 'module_locked') j.message = j.message || 'Your plan does not include this feature.';
        if (!r.ok && !j.message) j.message = 'Something went wrong (' + r.status + '). Please try again.';
        j._ok = r.ok && j.success !== false; return j;
      });
    });
  }

  function loadAccounts(force) {
    if (accounts && !force && Date.now() - accountsAt < 60000) return Promise.resolve(accounts);
    return api(R.accounts).then(function (j) {
      if (!j._ok) throw new Error(j.message || 'Could not load your email accounts.');
      accounts = (j.accounts || []).filter(function (a) { return a.status === 'connected'; });
      accountsAt = Date.now(); return accounts;
    });
  }

  /* ------------------------------------------------------------ build DOM ---- */
  function build() {
    var el = document.createElement('div');
    el.className = 'lfm-win'; el.setAttribute('role', 'dialog'); el.setAttribute('aria-label', 'New message');
    el.innerHTML =
      '<div class="lfm-head" data-h>' +
        '<i class="bi bi-grip-vertical grip" aria-hidden="true"></i>' +
        '<div class="ttl" data-ttl>New message</div>' +
        '<button type="button" class="lfm-hbtn" data-a="min" aria-label="Minimise" title="Minimise"><i class="bi bi-dash-lg"></i></button>' +
        '<button type="button" class="lfm-hbtn max" data-a="max" aria-label="Full screen" title="Full screen"><i class="bi bi-arrows-angle-expand"></i></button>' +
        '<button type="button" class="lfm-hbtn" data-a="close" aria-label="Close" title="Close"><i class="bi bi-x-lg"></i></button>' +
      '</div>' +
      '<div class="lfm-body" data-body>' +
        '<div class="lfm-loading" data-loading><span class="spin"></span>Loading your accounts…</div>' +
      '</div>' +
      '<div class="lfm-drop"><i class="bi bi-cloud-arrow-up"></i>Drop files to attach</div>' +
      '<div class="lfm-sheet" data-sheet><div>' +
        '<h4>Save this message as a draft?</h4><p>You can pick it up again the next time you open the composer.</p>' +
        '<div class="btns"><button type="button" class="lfm-btn pri" data-s="save">Save draft &amp; close</button>' +
        '<button type="button" class="lfm-btn dng" data-s="discard">Discard</button>' +
        '<button type="button" class="lfm-btn" data-s="keep">Keep editing</button></div></div></div>';
    document.body.appendChild(el);
    // Bootstrap modals/offcanvas trap focus — don't let them steal it from the composer
    el.addEventListener('focusin', function (e) { e.stopPropagation(); });
    return el;
  }

  function buildForm() {
    var b = S.body;
    b.innerHTML =
      '<div class="lfm-row" data-r="from"><label for="lfmFrom">From</label><span data-from></span></div>' +
      '<div class="lfm-row" data-r="to"><label>To</label><div class="lfm-chips" data-chips="to"><input type="text" data-in="to" aria-label="To" autocomplete="off" spellcheck="false"></div>' +
        '<div class="lfm-cc-toggle"><button type="button" data-cc="cc">Cc</button><button type="button" data-cc="bcc">Bcc</button></div>' +
        '<div class="lfm-suggest" data-sg hidden></div></div>' +
      '<div class="lfm-row is-hidden" data-r="cc"><label>Cc</label><div class="lfm-chips" data-chips="cc"><input type="text" data-in="cc" aria-label="Cc" autocomplete="off" spellcheck="false"></div></div>' +
      '<div class="lfm-row is-hidden" data-r="bcc"><label>Bcc</label><div class="lfm-chips" data-chips="bcc"><input type="text" data-in="bcc" aria-label="Bcc" autocomplete="off" spellcheck="false"></div></div>' +
      '<div class="lfm-row"><label for="lfmSubj">Subject</label><input class="lfm-subject" id="lfmSubj" data-subj type="text" maxlength="300" autocomplete="off"></div>' +
      '<div class="lfm-editor" data-ed contenteditable="true" role="textbox" aria-multiline="true" aria-label="Message body" data-ph="Write your message…"></div>' +
      '<div class="lfm-err" data-err role="alert"><i class="bi bi-exclamation-circle-fill"></i><span></span></div>' +
      '<div class="lfm-files" data-files></div>' +
      '<div class="lfm-linkbar" data-linkbar><i class="bi bi-link-45deg"></i><input type="url" data-linkin placeholder="https://example.com" aria-label="Link address"><button type="button" class="lfm-btn pri" data-a="link-ok">Apply</button><button type="button" class="lfm-btn" data-a="link-x">Cancel</button></div>';
    var f = document.createElement('div');
    f.className = 'lfm-foot';
    f.innerHTML =
      '<button type="button" class="lfm-send" data-a="send" title="Send (Ctrl+Enter)"><span data-sendtxt>Send</span><i class="bi bi-send-fill"></i></button>' +
      '<button type="button" class="lfm-tb" data-cmd="bold" aria-label="Bold" title="Bold"><i class="bi bi-type-bold"></i></button>' +
      '<button type="button" class="lfm-tb" data-cmd="italic" aria-label="Italic" title="Italic"><i class="bi bi-type-italic"></i></button>' +
      '<button type="button" class="lfm-tb" data-cmd="underline" aria-label="Underline" title="Underline"><i class="bi bi-type-underline"></i></button>' +
      '<span class="lfm-sep"></span>' +
      '<button type="button" class="lfm-tb" data-cmd="insertUnorderedList" aria-label="Bulleted list" title="Bulleted list"><i class="bi bi-list-ul"></i></button>' +
      '<button type="button" class="lfm-tb" data-cmd="insertOrderedList" aria-label="Numbered list" title="Numbered list"><i class="bi bi-list-ol"></i></button>' +
      '<button type="button" class="lfm-tb" data-a="link" aria-label="Insert link" title="Insert link"><i class="bi bi-link-45deg"></i></button>' +
      '<button type="button" class="lfm-tb" data-cmd="removeFormat" aria-label="Clear formatting" title="Clear formatting"><i class="bi bi-eraser"></i></button>' +
      '<span class="lfm-sep"></span>' +
      '<button type="button" class="lfm-tb" data-a="attach" aria-label="Attach files" title="Attach files"><i class="bi bi-paperclip"></i></button>' +
      '<span class="lfm-status" data-status></span>' +
      '<button type="button" class="lfm-tb" data-a="discard" aria-label="Discard draft" title="Discard draft"><i class="bi bi-trash3"></i></button>' +
      '<input type="file" data-file multiple hidden>';
    S.el.appendChild(f); S.foot = f;
  }

  function buildEmpty(msg) {
    S.body.innerHTML = '<div class="lfm-empty"><span class="ic"><i class="bi bi-envelope-plus"></i></span><b>' + esc(msg ? 'Can’t open the composer' : 'Connect an email account first') + '</b>' +
      '<p>' + esc(msg || 'Link your Gmail, Yahoo, Outlook or any SMTP mailbox once, then send email to leads right from the CRM.') + '</p>' +
      (msg ? '' : '<a href="' + esc(R.hub || '#') + '"><i class="bi bi-plug"></i>Open Integrations</a>') + '</div>';
    if (S.foot) { S.foot.remove(); S.foot = null; }
  }

  /* --------------------------------------------------------------- chips ---- */
  function chipEl(key, addr) {
    var ok = EMAIL_RE.test(addr), c = document.createElement('span');
    c.className = 'lfm-chip' + (ok ? '' : ' bad'); c.setAttribute('data-addr', addr);
    c.innerHTML = '<span title="' + esc(ok ? addr : addr + ' — not a valid address') + '">' + esc(addr) + '</span><button type="button" aria-label="Remove ' + esc(addr) + '"><i class="bi bi-x-lg"></i></button>';
    c.querySelector('button').addEventListener('click', function (e) { e.stopPropagation(); S.chips[key] = S.chips[key].filter(function (x) { return x !== addr; }); c.remove(); touch(); });
    return c;
  }
  function addChips(key, raw) {
    var found = String(raw || '').match(FIND_RE) || [];
    var rest = String(raw || '').replace(FIND_RE, ' ').split(/[,;\s]+/).filter(function (x) { return x && x.indexOf('@') > -1; });
    var box = S.el.querySelector('[data-chips="' + key + '"]'), inp = box.querySelector('input'), added = 0;
    found.concat(rest).forEach(function (a) {
      a = a.trim().replace(/^[<"']+|[>"']+$/g, '').toLowerCase();
      if (!a || S.chips[key].indexOf(a) > -1) return;
      S.chips[key].push(a); box.insertBefore(chipEl(key, a), inp); added++;
    });
    if (added) { if (key !== 'to') showRow(key); closeSuggest(); touch(); }
    return added;
  }
  function commitInput(key) {
    var inp = S.el.querySelector('[data-in="' + key + '"]'), v = inp.value.trim();
    if (!v) return;
    if (addChips(key, v)) inp.value = '';
    else if (/^[^\s@]+$/.test(v) === false || v.indexOf('@') > -1) { /* leave text so the user can correct it */ }
  }
  function showRow(key) { var r = S.el.querySelector('[data-r="' + key + '"]'); if (r) r.classList.remove('is-hidden'); var t = S.el.querySelector('[data-cc="' + key + '"]'); if (t) t.style.display = 'none'; }

  /* ---------------------------------------------------- contact suggestions ---- */
  var sgTimer = null, sgSeq = 0;
  function closeSuggest() { clearTimeout(sgTimer); sgSeq++; var sg = S && S.el.querySelector('[data-sg]'); if (sg) sg.hidden = true; }   // also drops any request still in flight
  function suggest(key, q) {
    var sg = S.el.querySelector('[data-sg]');
    clearTimeout(sgTimer);
    if (!R.contacts || q.length < 2 || q.indexOf('@') > -1 && q.indexOf('.') > q.indexOf('@')) { sg.hidden = true; return; }
    sgTimer = setTimeout(function () {
      var seq = ++sgSeq;
      api(R.contacts + (R.contacts.indexOf('?') > -1 ? '&' : '?') + 'q=' + encodeURIComponent(q)).then(function (j) {
        if (seq !== sgSeq || !S) return;
        var list = ((j && j.contacts) || []).filter(function (c) { return c.email; }).slice(0, 6);
        if (!list.length) { sg.hidden = true; return; }
        sg.innerHTML = list.map(function (c, i) {
          return '<button type="button" class="lfm-sg' + (i === 0 ? ' on' : '') + '" data-email="' + esc(c.email) + '"><span class="av">' + esc(initials(c.name)) + '</span><span style="min-width:0"><b>' + esc(c.name) + '</b><small>' + esc(c.email) + (c.company && c.company.name ? ' · ' + esc(c.company.name) : '') + '</small></span></button>';
        }).join('');
        sg.hidden = false; sg.setAttribute('data-key', key);
        // keep it under the field that is being typed in
        sg.parentNode.removeChild(sg); S.el.querySelector('[data-r="' + key + '"]').appendChild(sg);
      }).catch(function () { sg.hidden = true; });
    }, 180);
  }

  /* ------------------------------------------------------------ editor ---- */
  function sigHtml(acc) { return acc && acc.signature ? '<div class="lfm-sig" data-sig>' + textToHtml(acc.signature) + '</div>' : ''; }
  function currentAccount() { var id = +S.fromId; return (accounts || []).filter(function (a) { return a.id === id; })[0] || null; }
  function swapSignature(acc) {
    var ed = S.ed, node = ed.querySelector('[data-sig]');
    if (node) node.remove();
    var h = sigHtml(acc); if (h) ed.insertAdjacentHTML('beforeend', h);
  }
  function exec(cmd) { S.ed.focus(); try { document.execCommand(cmd, false, null); } catch (e) { } refreshTb(); touch(); }
  function refreshTb() {
    if (!S || !S.foot) return;
    ['bold', 'italic', 'underline', 'insertUnorderedList', 'insertOrderedList'].forEach(function (c) {
      var b = S.foot.querySelector('[data-cmd="' + c + '"]'), on = false; try { on = document.queryCommandState(c); } catch (e) { }
      if (b) b.classList.toggle('on', !!on && document.activeElement === S.ed);
    });
  }
  var savedRange = null;
  function saveSel() { var s = getSelection(); if (s.rangeCount && S.ed.contains(s.anchorNode)) savedRange = s.getRangeAt(0).cloneRange(); }
  function restoreSel() { if (!savedRange) return; var s = getSelection(); s.removeAllRanges(); s.addRange(savedRange); }

  /* ---------------------------------------------------------- state / draft ---- */
  function bodyText() { var c = S.ed.cloneNode(true); var sg = c.querySelector('[data-sig]'); if (sg) sg.remove(); return c.textContent.replace(/\s+/g, ''); }
  function isDirty() {
    if (!S || !S.ed) return false;
    return !!(S.chips.to.length || S.chips.cc.length || S.chips.bcc.length || S.el.querySelector('[data-subj]').value.trim() || bodyText() || S.files.length);
  }
  var saveTimer = null;
  function touch() {
    if (!S) return;
    setErr('');
    clearTimeout(saveTimer);
    saveTimer = setTimeout(function () { if (S && S.ed && isDirty()) { saveDraft(); setStatus('Draft saved'); } }, 700);
  }
  function setStatus(t) { var s = S && S.el.querySelector('[data-status]'); if (s) s.textContent = t || ''; }
  function setErr(t) { var e = S && S.el.querySelector('[data-err]'); if (!e) return; e.classList.toggle('on', !!t); e.querySelector('span').textContent = t || ''; }
  function saveDraft() {
    if (!S || !S.ed) return;
    store(S.draftKey, { from: S.fromId, to: S.chips.to, cc: S.chips.cc, bcc: S.chips.bcc, subject: S.el.querySelector('[data-subj]').value, html: S.ed.innerHTML, ctx: S.ctx, ts: Date.now() });
  }
  function draftKeyFor(o) {
  var id = o.lead_id ? 'lead:' + o.lead_id
         : o.contact_id ? 'contact:' + o.contact_id
         : o.deal_id ? 'deal:' + o.deal_id
         : o.company_id ? 'company:' + o.company_id : '';
  if (!id) { var t = toArr(o.to)[0]; id = t ? 'to:' + t.toLowerCase() : 'new'; }
  return DRAFT_KEY + ':' + id;
}
function readDraft(key) { var d = store(key); return d && Date.now() - d.ts < 7 * 864e5 ? d : null; }
  /* ---------------------------------------------------------- position/drag ---- */
  function clampPos(x, y) {
    var w = S.el.offsetWidth, vw = innerWidth, vh = innerHeight;
    // keep the whole header (and its buttons) reachable: never let the window leave the screen sideways or off the top
    return { x: Math.min(Math.max(x, 0), Math.max(0, vw - w)), y: Math.min(Math.max(y, 0), Math.max(0, vh - 46)) };
  }
  function placeAt(x, y) { var p = clampPos(x, y); S.el.classList.add('is-moved'); S.el.style.left = p.x + 'px'; S.el.style.top = p.y + 'px'; return p; }
  function initDrag() {
    var h = S.el.querySelector('[data-h]');
    h.addEventListener('pointerdown', function (e) {
      if (e.button !== 0 || e.target.closest('button') || S.el.classList.contains('is-max') || innerWidth <= 640) return;
      var r = S.el.getBoundingClientRect(), dx = e.clientX - r.left, dy = e.clientY - r.top;
      h.setPointerCapture(e.pointerId); S.el.classList.add('is-dragging'); placeAt(r.left, r.top);
      function move(ev) { placeAt(ev.clientX - dx, ev.clientY - dy); }
      function up() {
        h.removeEventListener('pointermove', move); h.removeEventListener('pointerup', up); h.removeEventListener('pointercancel', up);
        S.el.classList.remove('is-dragging');
        var b = S.el.getBoundingClientRect(); store(POS_KEY, { x: b.left, y: b.top });
      }
      h.addEventListener('pointermove', move); h.addEventListener('pointerup', up); h.addEventListener('pointercancel', up);
    });
    h.addEventListener('dblclick', function (e) { if (!e.target.closest('button')) toggleMin(); });
    var pos = store(POS_KEY); if (pos && innerWidth > 640) placeAt(pos.x, pos.y);
  }
  window.addEventListener('resize', function () { if (S && S.el.classList.contains('is-moved') && !S.el.classList.contains('is-max')) { var r = S.el.getBoundingClientRect(); placeAt(r.left, r.top); } });

  function toggleMin() {
    if (!S) return;
    var m = S.el.classList.toggle('is-min'); S.el.classList.remove('is-max');
    S.el.querySelector('[data-a="min"] i').className = m ? 'bi bi-chevron-up' : 'bi bi-dash-lg';
    S.el.querySelector('[data-a="min"]').title = m ? 'Restore' : 'Minimise';
    if (m) { var r = S.el.getBoundingClientRect(); if (S.el.classList.contains('is-moved')) placeAt(r.left, r.top); }
    else setTimeout(function () { if (S && S.el.classList.contains('is-moved')) { var b = S.el.getBoundingClientRect(); placeAt(b.left, Math.min(b.top, innerHeight - S.el.offsetHeight - 8)); } }, 0);
  }
  function toggleMax() {
    if (!S) return;
    var m = S.el.classList.toggle('is-max'); S.el.classList.remove('is-min');
    S.el.querySelector('[data-a="max"] i').className = m ? 'bi bi-arrows-angle-contract' : 'bi bi-arrows-angle-expand';
  }

  /* ---------------------------------------------------------- attachments ---- */
  function renderFiles() {
    var box = S.el.querySelector('[data-files]');
    box.classList.toggle('on', S.files.length > 0);
    box.innerHTML = S.files.map(function (f, i) {
      return '<span class="lfm-file"><i class="bi t ' + fileIcon(f.name) + '"></i><span title="' + esc(f.name) + '">' + esc(f.name) + '</span><small>' + bytes(f.size) + '</small><button type="button" data-rm="' + i + '" aria-label="Remove ' + esc(f.name) + '"><i class="bi bi-x-lg"></i></button></span>';
    }).join('');
  }
  function addFiles(list) {
    var total = S.files.reduce(function (n, f) { return n + f.size; }, 0), err = '';
    Array.prototype.forEach.call(list, function (f) {
      if (S.files.length >= MAX_FILES) { err = 'You can attach up to ' + MAX_FILES + ' files.'; return; }
      if (BLOCKED.indexOf(ext(f.name)) > -1) { err = '“' + f.name + '” can’t be attached — this file type is blocked by mail providers.'; return; }
      if (f.size > MAX_FILE) { err = '“' + f.name + '” is larger than 10 MB.'; return; }
      if (total + f.size > MAX_TOTAL) { err = 'Attachments are too large — keep the total under 15 MB.'; return; }
      total += f.size; S.files.push(f);
    });
    renderFiles(); setErr(err); if (!err) touch();
  }

  /* ----------------------------------------------------------------- send ---- */
  function send() {
    if (S.sending) return;
    ['to', 'cc', 'bcc'].forEach(commitInput);
    var subj = S.el.querySelector('[data-subj]').value.trim();
    var bad = S.chips.to.concat(S.chips.cc, S.chips.bcc).filter(function (a) { return !EMAIL_RE.test(a); });
    if (!S.chips.to.length) { setErr('Add at least one recipient.'); S.el.querySelector('[data-in="to"]').focus(); return; }
    if (bad.length) { setErr('“' + bad[0] + '” is not a valid email address. Remove or fix it.'); return; }
    if (!S.fromId) { setErr('Choose which account to send from.'); return; }
    if (!bodyText() && !subj && !S.files.length) { setErr('Write a message, a subject or attach a file first.'); S.ed.focus(); return; }

    var fd = new FormData();
    fd.append('integration_id', S.fromId);
    ['to', 'cc', 'bcc'].forEach(function (k) { S.chips[k].forEach(function (a) { fd.append(k + '[]', a); }); });
    fd.append('subject', subj);
    fd.append('body', S.ed.innerHTML);
    S.files.forEach(function (f) { fd.append('attachments[]', f, f.name); });
    ['lead_id', 'contact_id', 'company_id', 'deal_id'].forEach(function (k) { if (S.ctx[k]) fd.append(k, S.ctx[k]); });

    S.sending = true; setErr('');
    var btn = S.el.querySelector('[data-a="send"]'); btn.disabled = true; btn.innerHTML = '<span class="spin"></span><span>Sending…</span>';
    setStatus('');

    api(R.send, { method: 'POST', body: fd }).then(function (j) {
      if (!S) return;
      S.sending = false;
      if (!j._ok) { btn.disabled = false; btn.innerHTML = '<span data-sendtxt>Send</span><i class="bi bi-send-fill"></i>'; setErr(j.message || 'Could not send the email.'); if (/rejected|sign-in/i.test(j.message || '')) accounts = null; return; }
      var detail = Object.assign({}, S.ctx, { message: j.message, email_id: j.email_id, to: S.chips.to.slice(), subject: subj });
      var cb = S.onSent;
      store(S.draftKey, null); destroy();
      toast(j.message || 'Email sent.', 'ok');
      accounts = null;   // sent_count / status may have changed
      window.dispatchEvent(new CustomEvent('lfmail:sent', { detail: detail }));
      if (typeof cb === 'function') { try { cb(detail); } catch (e) { console.error(e); } }
    }).catch(function () {
      if (!S) return; S.sending = false; btn.disabled = false; btn.innerHTML = '<span data-sendtxt>Send</span><i class="bi bi-send-fill"></i>';
      setErr('Network problem — your message is still here. Check your connection and try again.');
    });
  }

  /* --------------------------------------------------------------- lifecycle ---- */
  function destroy() {
    clearTimeout(saveTimer); clearTimeout(sgTimer);
    if (S && S.el) S.el.remove();
    document.removeEventListener('keydown', onKey, true);
    S = null;
  }
  function requestClose() {
    if (!S) return;
    if (S.sending) return;
    if (S.ed && isDirty()) { S.el.classList.remove('is-min'); S.el.querySelector('[data-sheet]').classList.add('on'); S.el.querySelector('[data-s="save"]').focus(); return; }
    destroy();
  }
  function onKey(e) {
    if (!S || !S.el.contains(document.activeElement) && !S.el.contains(e.target)) return;
    if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); if (S.ed) send(); }
    else if (e.key === 'Escape') {
      var sg = S.el.querySelector('[data-sg]'); var lb = S.el.querySelector('[data-linkbar]');
      if (sg && !sg.hidden) { sg.hidden = true; e.stopPropagation(); return; }
      if (lb && lb.classList.contains('on')) { lb.classList.remove('on'); e.stopPropagation(); return; }
      e.stopPropagation(); requestClose();
    }
  }

  function wire() {
    var el = S.el;
    el.addEventListener('click', function (e) {
      var a = e.target.closest('[data-a]'), cc = e.target.closest('[data-cc]'), sgb = e.target.closest('.lfm-sg'), rm = e.target.closest('[data-rm]'), sb = e.target.closest('[data-s]'), cmd = e.target.closest('[data-cmd]'), box = e.target.closest('[data-chips]');
      if (sb) {
        var w = sb.getAttribute('data-s'), sheet = el.querySelector('[data-sheet]');
        if (w === 'keep') sheet.classList.remove('on');
        if (w === 'save') { saveDraft(); destroy(); toast('Draft saved. It will be back the next time you open the composer.', 'ok'); }
        if (w === 'discard') { store(S.draftKey, null); destroy(); }
        return;
      }
      if (cmd) { exec(cmd.getAttribute('data-cmd')); return; }
      if (cc) { showRow(cc.getAttribute('data-cc')); var i = el.querySelector('[data-in="' + cc.getAttribute('data-cc') + '"]'); i && i.focus(); return; }
      if (sgb) { var key = el.querySelector('[data-sg]').getAttribute('data-key') || 'to', inp = el.querySelector('[data-in="' + key + '"]'); addChips(key, sgb.getAttribute('data-email')); inp.value = ''; el.querySelector('[data-sg]').hidden = true; inp.focus(); return; }
      if (rm) { S.files.splice(+rm.getAttribute('data-rm'), 1); renderFiles(); return; }
      if (a) {
        var act = a.getAttribute('data-a');
        if (act === 'close') requestClose();
        else if (act === 'min') toggleMin();
        else if (act === 'max') toggleMax();
        else if (act === 'send') send();
        else if (act === 'attach') el.querySelector('[data-file]').click();
        else if (act === 'discard') { if (isDirty()) { el.querySelector('[data-sheet]').classList.add('on'); } else destroy(); }
        else if (act === 'link') { saveSel(); var lb = el.querySelector('[data-linkbar]'); lb.classList.add('on'); var li = el.querySelector('[data-linkin]'); li.value = 'https://'; li.focus(); li.select(); }
        else if (act === 'link-x') { el.querySelector('[data-linkbar]').classList.remove('on'); S.ed.focus(); }
        else if (act === 'link-ok') applyLink();
        return;
      }
      if (box && !e.target.closest('.lfm-chip')) { var ii = box.querySelector('input'); ii && ii.focus(); }
    });

    el.addEventListener('keydown', function (e) {
      var inp = e.target.closest && e.target.closest('[data-in]');
      if (inp) {
        var key = inp.getAttribute('data-in'), sg = el.querySelector('[data-sg]');
        if (!sg.hidden && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
          e.preventDefault(); var items = [].slice.call(sg.querySelectorAll('.lfm-sg')), cur = items.findIndex(function (x) { return x.classList.contains('on'); });
          items.forEach(function (x) { x.classList.remove('on'); }); var n = items[(cur + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length]; n.classList.add('on'); n.scrollIntoView({ block: 'nearest' }); return;
        }
        if (e.key === 'Enter' && !sg.hidden && !e.ctrlKey && !e.metaKey) { var on = sg.querySelector('.lfm-sg.on'); if (on) { e.preventDefault(); addChips(key, on.getAttribute('data-email')); inp.value = ''; sg.hidden = true; return; } }
        if (e.key === 'Enter' && !e.ctrlKey && !e.metaKey || e.key === ',' || e.key === ';' || (e.key === ' ' && inp.value.indexOf('@') > -1)) { if (inp.value.trim()) { e.preventDefault(); commitInput(key); } else if (e.key === 'Enter') e.preventDefault(); return; }
        if (e.key === 'Backspace' && !inp.value && S.chips[key].length) { e.preventDefault(); var last = S.chips[key].pop(); var chip = inp.parentNode.querySelector('.lfm-chip:last-of-type'); var chips = inp.parentNode.querySelectorAll('.lfm-chip'); chips[chips.length - 1] && chips[chips.length - 1].remove(); inp.value = last; touch(); }
      }
      if (e.target.matches && e.target.matches('[data-linkin]') && e.key === 'Enter') { e.preventDefault(); applyLink(); }
    });
    el.addEventListener('input', function (e) {
      var inp = e.target.closest && e.target.closest('[data-in]');
      if (inp) { var v = inp.value; if (/[,;]\s*$/.test(v)) commitInput(inp.getAttribute('data-in')); else suggest(inp.getAttribute('data-in'), v.trim()); }
      touch();
    });
    el.addEventListener('focusout', function (e) {
      var inp = e.target.closest && e.target.closest('[data-in]');
      if (inp) setTimeout(function () {
        if (!S) return;
        var key = inp.getAttribute('data-in'), sg = S.el.querySelector('[data-sg]'), a = document.activeElement;
        if (sg && sg.contains(a)) return;                                    // the user is picking a suggestion
        commitInput(key);
        // only close the list that belonged to the field we just left (the next field may already be showing its own)
        if (sg && (sg.getAttribute('data-key') === key || !(a && a.closest && a.closest('[data-in]')))) sg.hidden = true;
      }, 120);
    });
    el.addEventListener('paste', function (e) {
      var inp = e.target.closest && e.target.closest('[data-in]');
      var t = (e.clipboardData || window.clipboardData).getData('text');
      if (inp) { if (FIND_RE.test(t)) { FIND_RE.lastIndex = 0; e.preventDefault(); addChips(inp.getAttribute('data-in'), t); } FIND_RE.lastIndex = 0; return; }
      if (e.target === S.ed || S.ed.contains(e.target)) {
        var files = (e.clipboardData && e.clipboardData.files) || [];
        if (files.length) { e.preventDefault(); addFiles(files); return; }
        e.preventDefault(); document.execCommand('insertHTML', false, textToHtml(t)); touch();   // plain-text paste keeps messages clean
      }
    });
    S.ed.addEventListener('keyup', refreshTb); S.ed.addEventListener('mouseup', refreshTb); S.ed.addEventListener('focus', refreshTb);
    el.querySelector('[data-file]').addEventListener('change', function (e) { addFiles(e.target.files); e.target.value = ''; });

    // drag & drop files onto the window
    var depth = 0;
    el.addEventListener('dragenter', function (e) { if (hasFiles(e)) { depth++; el.classList.add('is-over'); } });
    el.addEventListener('dragover', function (e) { if (hasFiles(e)) e.preventDefault(); });
    el.addEventListener('dragleave', function (e) { if (hasFiles(e) && --depth <= 0) { depth = 0; el.classList.remove('is-over'); } });
    el.addEventListener('drop', function (e) { if (hasFiles(e)) { e.preventDefault(); depth = 0; el.classList.remove('is-over'); addFiles(e.dataTransfer.files); } });
    function hasFiles(e) { return e.dataTransfer && [].indexOf.call(e.dataTransfer.types || [], 'Files') > -1; }
  }
  function applyLink() {
    var url = S.el.querySelector('[data-linkin]').value.trim();
    S.el.querySelector('[data-linkbar]').classList.remove('on');
    S.ed.focus(); restoreSel();
    if (!/^(https?:\/\/|mailto:|tel:)/i.test(url) || url === 'https://') return;
    var s = getSelection();
    if (s.isCollapsed) document.execCommand('insertHTML', false, '<a href="' + esc(url) + '">' + esc(url) + '</a>');
    else document.execCommand('createLink', false, url);
    touch();
  }

  /* -------------------------------------------------------------- public API ---- */
  function open(opts) {
    opts = opts || {};
    if (S) {   // already open — never overwrite someone's draft
      S.el.classList.remove('is-min');
      if (isDirty()) { S.el.classList.add('is-flash'); setTimeout(function () { S && S.el.classList.remove('is-flash'); }, 520); toast('Finish or discard the current message first.', 'err'); return; }
      destroy();
    }
    var el = build();
    S = { el: el, body: el.querySelector('[data-body]'), chips: { to: [], cc: [], bcc: [] }, files: [], ctx: {}, fromId: null, sending: false, onSent: opts.onSent, draftKey: draftKeyFor(opts) };
    ['lead_id', 'contact_id', 'company_id', 'deal_id'].forEach(function (k) { if (opts[k]) S.ctx[k] = opts[k]; });
    initDrag();
    el.addEventListener('click', function pre(e) { var b = e.target.closest('[data-a="close"],[data-a="min"],[data-a="max"]'); if (b && !S.ed) { var a = b.getAttribute('data-a'); if (a === 'close') destroy(); else if (a === 'min') toggleMin(); else toggleMax(); } });
    document.addEventListener('keydown', onKey, true);
    var mine = S;

    loadAccounts().then(function (list) {
      if (S !== mine) return;
      if (!list.length) { buildEmpty(); return; }
      buildForm(); S.ed = S.el.querySelector('[data-ed]'); wire();

      var draft = (!opts.body && !opts.html) ? readDraft(S.draftKey) : null;
      var from = opts.from || (draft && draft.from) || (list.filter(function (a) { return a.is_default && a.mine; })[0] || list.filter(function (a) { return a.mine; })[0] || list[0]).id;
      if (!list.some(function (a) { return a.id === +from; })) from = list[0].id;
      S.fromId = +from;

      var fw = el.querySelector('[data-from]');
      if (list.length === 1) {
        fw.outerHTML = '<span class="lfm-from-static" id="lfmFrom">' + esc(list[0].display_name || '') + ' <small>&lt;' + esc(list[0].email) + '&gt;</small></span>';
      } else {
        fw.outerHTML = '<select class="lfm-from" id="lfmFrom" aria-label="Send from">' + list.map(function (a) {
          return '<option value="' + a.id + '"' + (a.id === S.fromId ? ' selected' : '') + '>' + esc((a.display_name || a.email) + ' <' + a.email + '>' + (!a.mine ? ' — shared by ' + (a.owner_name || 'team') : '')) + '</option>';
        }).join('') + '</select>';
        el.querySelector('#lfmFrom').addEventListener('change', function (e) { S.fromId = +e.target.value; swapSignature(currentAccount()); touch(); });
      }

      if (draft) {
        S.ctx = draft.ctx || {}; addChips('to', (draft.to || []).join(',')); addChips('cc', (draft.cc || []).join(',')); addChips('bcc', (draft.bcc || []).join(','));
        el.querySelector('[data-subj]').value = draft.subject || ''; S.ed.innerHTML = cleanHtml(draft.html || '');
        el.querySelector('[data-ttl]').textContent = draft.subject || 'Draft message'; setStatus('Draft restored');
      } else {
        addChips('to', toArr(opts.to).join(',')); addChips('cc', toArr(opts.cc).join(',')); addChips('bcc', toArr(opts.bcc).join(','));
        el.querySelector('[data-subj]').value = opts.subject || '';
        var html = opts.html ? cleanHtml(opts.html) : (opts.body ? '<div>' + textToHtml(opts.body) + '</div>' : '<div><br></div>');
        S.ed.innerHTML = html + sigHtml(currentAccount());
        if (opts.subject) el.querySelector('[data-ttl]').textContent = opts.subject;
      }
      el.querySelector('[data-subj]').addEventListener('input', function (e) { el.querySelector('[data-ttl]').textContent = e.target.value.trim() || 'New message'; });

      // focus the first thing that still needs filling in
      if (!S.chips.to.length) el.querySelector('[data-in="to"]').focus();
      else if (!el.querySelector('[data-subj]').value) el.querySelector('[data-subj]').focus();
      else { S.ed.focus(); var r = document.createRange(); r.setStart(S.ed.firstChild || S.ed, 0); r.collapse(true); var s = getSelection(); s.removeAllRanges(); s.addRange(r); }
    }).catch(function (err) {
      if (S === mine) buildEmpty(err.message || 'Something went wrong. Please try again.');
    });
  }

  document.addEventListener('click', function (e) {
    var t = e.target.closest('[data-lf-mail]'); if (!t) return;
    e.preventDefault();
    open({
      to: t.getAttribute('data-lf-mail'), cc: t.getAttribute('data-lf-cc'), bcc: t.getAttribute('data-lf-bcc'),
      subject: t.getAttribute('data-lf-subject') || '', body: t.getAttribute('data-lf-body') || '',
      lead_id: t.getAttribute('data-lf-lead'), contact_id: t.getAttribute('data-lf-contact'),
      company_id: t.getAttribute('data-lf-company'), deal_id: t.getAttribute('data-lf-deal')
    });
  });

  window.LFMail = {
    open: open,
    close: function () { if (S) { store(S.draftKey, null); destroy(); } },
    isOpen: function () { return !!S; },
    refreshAccounts: function () { accounts = null; return loadAccounts(true); }
  };
})();