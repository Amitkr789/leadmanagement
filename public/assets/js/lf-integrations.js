/* ==========================================================================
   LeadFlow — Integrations hub (pages/integrations.blade.php).
   Loaded ONLY on that page and only when the plan includes the "integrations" module.

   The app list now comes from MODULES: every module flagged "Show in Integrations hub" in the console
   arrives as CFG.boot.catalog, with its category, brand colours, connector and availability
   (live / beta / coming_soon) and whether the company's plan includes it.
   ========================================================================== */
(function () {
  'use strict';
  var CFG = window.LF_INTEG; if (!CFG) return;
  var BASE = CFG.routes.base;
  var BOOT = CFG.boot || {};
  var ME = BOOT.me || {};
  var providers = BOOT.providers || [];
  var accounts = BOOT.accounts || [];
  var catalog = BOOT.catalog || [];          // [{key,name,tagline,icon,bg,fg,category,provider,status,in_plan}]
  var CAT_META = BOOT.categories || [];      // [{key,label,icon}]
  var UPGRADE = BOOT.upgradeUrl || null;     // only given to super admins

  /* colours used when a module has none, and for connected-account rows */
  var STYLE = {
    gmail:        { bg: '#FDECEA', fg: '#D93025', icon: 'envelope-fill' },
    yahoo:        { bg: '#F1E9FF', fg: '#6001D2', icon: 'envelope-paper-fill' },
    outlook:      { bg: '#E3F0FC', fg: '#0A64C8', icon: 'envelope-open-fill' },
    microsoft365: { bg: '#FFF1E5', fg: '#D2530A', icon: 'building' },
    zoho:         { bg: '#E8F6EE', fg: '#1B8A4B', icon: 'envelope-at-fill' },
    custom:       { bg: '#EEF0F8', fg: '#4338CA', icon: 'hdd-network' }
  };

  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return [].slice.call((r || document).querySelectorAll(s)); };
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var state = { tab: 'browse', cat: 'all', q: '', drawer: null, current: null };

  /* ------------------------------------------------------------- helpers ---- */
  function toast(msg, kind) {
    var o = $('.ig-toast'); if (o) o.remove();
    var t = document.createElement('div'); t.className = 'ig-toast ' + (kind || 'ok'); t.setAttribute('role', 'status');
    t.innerHTML = '<i class="bi ' + (kind === 'err' ? 'bi-exclamation-circle-fill' : 'bi-check-circle-fill') + '"></i><span>' + esc(msg) + '</span>';
    document.body.appendChild(t); setTimeout(function () { t.remove(); }, 4200);
  }
  function api(url, method, body) {
    var o = { method: method || 'GET', credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') || {}).content || CFG.csrf } };
    if (body !== undefined) { o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(body); }
    return fetch(url, o).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        if (r.status === 419) j.message = 'Your session expired. Reload the page and sign in again.';
        if (r.status === 429) j.message = 'Too many attempts. Wait a minute and try again.';
        if (r.status === 403 && j.code === 'module_locked') j.message = 'Your plan no longer includes Integrations.';
        if (!r.ok && !j.message) j.message = 'Something went wrong (' + r.status + ').';
        j._ok = r.ok && j.success !== false; return j;
      });
    }).catch(function () { return { _ok: false, message: 'Network problem. Check your connection and try again.' }; });
  }
  function ago(iso) {
    if (!iso) return 'Never';
    var s = Math.max(0, (Date.now() - new Date(iso).getTime()) / 1000);
    if (s < 60) return 'Just now'; if (s < 3600) return Math.floor(s / 60) + ' min ago'; if (s < 86400) return Math.floor(s / 3600) + ' h ago';
    if (s < 86400 * 30) return Math.floor(s / 86400) + ' d ago';
    return new Date(iso).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
  }
  function dateFmt(iso) { return iso ? new Date(iso).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' }) : '—'; }
  function provider(k) { return providers.filter(function (p) { return p.key === k; })[0] || { name: k, key: k, steps: [] }; }
  function cap(s) { s = String(s || ''); return s.charAt(0).toUpperCase() + s.slice(1); }
  function iconOf(i) { return String(i || 'bi-puzzle').replace(/^bi-/, ''); }
  function byId(id) { return accounts.filter(function (a) { return a.id === id; })[0]; }
  function setBusy(btn, busy, label) { if (!btn) return; if (busy) { btn.dataset.l = btn.innerHTML; btn.disabled = true; btn.innerHTML = '<span class="ig-spin' + (btn.classList.contains('pri') ? '' : ' dark') + '"></span> ' + (label || ''); } else { btn.disabled = false; btn.innerHTML = btn.dataset.l || btn.innerHTML; } }

  /* ----------------------------------------------------- catalog helpers ---- */
  function catMeta(k) { return CAT_META.filter(function (c) { return c.key === k; })[0]; }
  function catLabel(k) { var c = catMeta(k); return c ? c.label : cap(k); }
  function handlerOf(a) { return a.provider ? providers.filter(function (p) { return p.key === a.provider; })[0] : null; }

  /* style for a connector key: the module that owns it first, then the built-in fallback */
  function styleFor(providerKey) {
    var a = catalog.filter(function (x) { return x.provider === providerKey; })[0];
    if (a) return { bg: a.bg, fg: a.fg, icon: iconOf(a.icon) };
    return STYLE[providerKey] || STYLE.custom;
  }
  function tileHtml(s, size) {
    return '<span class="ig-tile" style="background:' + s.bg + ';color:' + s.fg + (size ? ';width:' + size + 'px;height:' + size + 'px;font-size:' + Math.round(size * .46) + 'px' : '') + '"><i class="bi bi-' + s.icon + '"></i></span>';
  }
  function tile(providerKey, size) { return tileHtml(styleFor(providerKey), size); }
  function tileApp(a, size) { return tileHtml({ bg: a.bg, fg: a.fg, icon: iconOf(a.icon) }, size); }

  /* lower number = shown first: connectable, in plan without connector, locked, coming soon */
  function rank(a) {
    if (a.status === 'coming_soon') return 3;
    if (!a.in_plan) return 2;
    return handlerOf(a) ? 0 : 1;
  }
  function soonApps() { return catalog.filter(function (a) { return a.status === 'coming_soon'; }); }
  function tabCats() {
    var base = [{ k: 'all', l: 'All apps', i: 'grid' }];
    if (!catalog.length) return base.concat([{ k: 'email', l: 'Email', i: 'envelope' }]);
    var seen = {}; catalog.forEach(function (a) { seen[a.category] = true; });
    var list = CAT_META.filter(function (c) { return seen[c.key]; }).map(function (c) { return { k: c.key, l: c.label, i: c.icon }; });
    Object.keys(seen).forEach(function (k) { if (!list.some(function (c) { return c.k === k; })) list.push({ k: k, l: cap(k), i: 'grid' }); });
    var n = soonApps().length;
    if (n) list.push({ k: 'soon', l: 'Coming soon', i: 'hourglass-split', n: n });
    return base.concat(list);
  }

  /* ------------------------------------------------------------ top level ---- */
  function counts() {
    var bad = accounts.filter(function (a) { return a.status !== 'connected'; }).length;
    var c = $('#igCount'); if (c) { c.classList.toggle('d-none', !accounts.length); c.textContent = accounts.length + ' connected'; }
    var n = $('#igTabN'); if (n) { n.textContent = accounts.length; n.className = 'n' + (bad ? ' bad' : accounts.length ? ' ok' : ''); }
  }
  function setTab(t) {
    state.tab = t;
    $$('.ig-tab').forEach(function (b) { b.classList.toggle('active', b.dataset.tab === t); });
    $('#igBrowse').classList.toggle('d-none', t !== 'browse'); $('#igConnected').classList.toggle('d-none', t !== 'connected');
    render();
  }
  function render() { counts(); if (state.tab === 'browse') renderBrowse(); else renderConnected(); }

  /* one app card, in the state its module is in */
  function appCard(a) {
    var h = handlerOf(a), n = a.provider ? accounts.filter(function (x) { return x.provider === a.provider; }).length : 0;
    var head = '<div class="top">' + tileApp(a) + '<div><h3>' + esc(a.name) + '</h3><span class="by">' + esc(catLabel(a.category)) + '</span></div></div><p>' + esc(a.tagline || '') + '</p>';

    if (a.status === 'coming_soon') {
      return '<div class="ig-card soon">' + head + '<div class="foot"><span class="ig-pill">Coming soon</span>' +
        (a.in_plan ? '<span class="ig-pill ok"><i class="bi bi-check2"></i>In your plan</span>' : '<span></span>') + '</div></div>';
    }
    if (!a.in_plan) {
      return '<div class="ig-card soon locked">' + head + '<div class="foot"><span class="ig-pill warn"><i class="bi bi-lock-fill"></i>Not in your plan</span>' +
        (UPGRADE ? '<a class="ig-btn" href="' + esc(UPGRADE) + '#plans">Upgrade</a>' : '<span></span>') + '</div></div>';
    }
    if (!h) {
      return '<div class="ig-card soon">' + head + '<div class="foot"><span class="ig-pill"><i class="bi bi-tools"></i>Setup pending</span><span></span></div></div>';
    }
    return '<div class="ig-card live" tabindex="0" role="button" data-connect="' + esc(a.provider) + '" aria-label="Connect ' + esc(a.name) + '">' + head +
      '<div class="foot"><span class="d-flex gap-1 flex-wrap">' + (n ? '<span class="ig-pill ok"><span class="dot"></span>' + n + ' connected</span>' : '') +
      (a.status === 'beta' ? '<span class="ig-pill pri">Beta</span>' : '') + '</span>' +
      '<span class="ig-btn' + (n ? '' : ' pri') + '"><i class="bi bi-plus-lg"></i>' + (n ? 'Add another' : 'Connect') + '</span></div></div>';
  }

  function renderBrowse() {
    var q = state.q.toLowerCase(), h = '', cats = tabCats(), shown = 0;
    h += '<div class="ig-cats" role="tablist">' + cats.map(function (c) {
      return '<button type="button" class="ig-cat' + (state.cat === c.k ? ' active' : '') + '" data-cat="' + c.k + '"><i class="bi bi-' + c.i + '"></i>' + esc(c.l) + (c.n ? ' <b style="opacity:.75">' + c.n + '</b>' : '') + '</button>';
    }).join('') + '</div>';

    function match(a) { return !q || (a.name + ' ' + (a.tagline || '') + ' ' + catLabel(a.category)).toLowerCase().indexOf(q) > -1; }

    if (catalog.length) {
      /* 1) apps that are live or in beta, grouped by category (connectable first, locked after) */
      if (state.cat !== 'soon') {
        var keys = state.cat === 'all' ? cats.filter(function (c) { return c.k !== 'all' && c.k !== 'soon'; }).map(function (c) { return c.k; }) : [state.cat];
        keys.forEach(function (ck) {
          var apps = catalog.map(function (a, i) { return { a: a, i: i }; }).filter(function (x) {
            return x.a.status !== 'coming_soon' && x.a.category === ck && match(x.a);
          }).sort(function (x, y) { return rank(x.a) - rank(y.a) || x.i - y.i; }).map(function (x) { return x.a; });
          if (!apps.length) return;
          shown += apps.length;
          h += '<div class="ig-sec">' + esc(catLabel(ck)) + '</div><div class="ig-grid">' + apps.map(appCard).join('') + '</div>';
        });
      }
      /* 2) everything marked "Coming soon" in the console, in one clear section */
      var soon = soonApps().filter(function (a) { return (state.cat === 'all' || state.cat === 'soon' || a.category === state.cat) && match(a); });
      if (soon.length) {
        shown += soon.length;
        h += '<div class="ig-sec"><i class="bi bi-hourglass-split"></i>Coming soon <span class="ig-pill" style="padding:2px 9px">' + soon.length + '</span></div>' +
          '<p class="ig-soon-note">We are building these. Apps already in your plan switch on automatically the day they go live.</p>' +
          '<div class="ig-grid">' + soon.map(appCard).join('') + '</div>';
      }
    } else {
      /* no module is flagged for the hub yet: show the connectors that exist in code (old behaviour) */
      var live = providers.filter(function (p) { return (state.cat === 'all' || state.cat === 'email') && (!q || (p.name + ' ' + p.tagline + ' email smtp').toLowerCase().indexOf(q) > -1); });
      if (live.length) {
        shown += live.length;
        h += '<div class="ig-sec">Email</div><div class="ig-grid">' + live.map(function (p) {
          var n = accounts.filter(function (a) { return a.provider === p.key; }).length;
          if (p.locked) {
            return '<div class="ig-card soon locked"><div class="top">' + tile(p.key) + '<div><h3>' + esc(p.name) + '</h3><span class="by">Email · SMTP</span></div></div><p>' + esc(p.tagline) + '</p><div class="foot"><span class="ig-pill warn"><i class="bi bi-lock-fill"></i>Not in your plan</span><span></span></div></div>';
          }
          return '<div class="ig-card live" tabindex="0" role="button" data-connect="' + p.key + '" aria-label="Connect ' + esc(p.name) + '"><div class="top">' + tile(p.key) + '<div><h3>' + esc(p.name) + '</h3><span class="by">Email · SMTP</span></div></div>' +
            '<p>' + esc(p.tagline) + '</p><div class="foot">' + (n ? '<span class="ig-pill ok"><span class="dot"></span>' + n + ' connected</span>' : '<span></span>') +
            '<span class="ig-btn' + (n ? '' : ' pri') + '"><i class="bi bi-plus-lg"></i>' + (n ? 'Add another' : 'Connect') + '</span></div></div>';
        }).join('') + '</div>';
      }
    }
    if (!shown) h += '<div class="ig-empty"><span class="ic"><i class="bi bi-search"></i></span><b>No apps match “' + esc(state.q) + '”</b><p>Try a different name, or clear the search.</p></div>';
    $('#igBrowse').innerHTML = h;
  }

  function renderConnected() {
    var q = state.q.toLowerCase();
    var list = accounts.filter(function (a) { return !q || (a.email + ' ' + (a.display_name || '') + ' ' + provider(a.provider).name).toLowerCase().indexOf(q) > -1; });
    if (!accounts.length) {
      $('#igConnected').innerHTML = '<div class="ig-empty"><span class="ic"><i class="bi bi-plug"></i></span><b>No accounts connected yet</b><p>Connect your Gmail, Yahoo, Outlook or any SMTP mailbox and start emailing leads from the CRM.</p><button type="button" class="ig-btn pri" data-goto="browse"><i class="bi bi-grid"></i>Browse apps</button></div>'; return;
    }
    if (!list.length) { $('#igConnected').innerHTML = '<div class="ig-empty"><span class="ic"><i class="bi bi-search"></i></span><b>No accounts match “' + esc(state.q) + '”</b></div>'; return; }
    $('#igConnected').innerHTML = '<div class="ig-list">' + list.map(function (a) {
      var pills = '';
      if (a.status !== 'connected') pills += '<span class="ig-pill bad"><span class="dot"></span>Needs attention</span>'; else pills += '<span class="ig-pill ok"><span class="dot"></span>Connected</span>';
      if (a.is_default) pills += '<span class="ig-pill pri"><i class="bi bi-star-fill"></i>Default</span>';
      if (a.is_shared) pills += '<span class="ig-pill warn"><i class="bi bi-people-fill"></i>Shared</span>';
      return '<button type="button" class="ig-row" data-manage="' + a.id + '">' + tile(a.provider) + '<div class="main"><b>' + esc(a.email) + '</b><small>' + esc(provider(a.provider).name) + ' · ' + esc(a.display_name || '') + (a.mine === false ? ' · by ' + esc(a.owner_name || 'a teammate') : '') + '</small></div>' +
        '<div class="pills">' + pills + '</div><div class="stat"><b>' + a.sent_count + '</b><small>sent</small></div><i class="bi bi-chevron-right chev"></i></button>';
    }).join('') + '</div>';
  }

  /* --------------------------------------------------------------- drawer ---- */
  function drawer() { if (!state.drawer) state.drawer = new bootstrap.Offcanvas($('#igDrawer')); return state.drawer; }
  function eyeBtn() { return '<button type="button" data-eye aria-label="Show or hide password"><i class="bi bi-eye"></i></button>'; }

  function openConnect(key) {
    var p = provider(key), custom = key === 'custom';
    state.current = { mode: 'connect', key: key };
    $('#igDrawerHead').innerHTML = tile(key, 44) + '<div style="min-width:0"><h2 id="igDrawerTitle">Connect ' + esc(p.name) + '</h2><small>' + esc(p.tagline) + '</small></div>';
    $('#igDrawerBody').innerHTML =
      '<div class="ig-dbody">' +
        '<div class="ig-alert" id="igErr" role="alert"><i class="bi bi-exclamation-circle-fill"></i><span></span></div>' +
        '<div class="ig-steps"><b><i class="bi bi-info-circle-fill"></i>Before you connect</b><ol>' + (p.steps || []).map(function (s) { return '<li>' + esc(s) + '</li>'; }).join('') + '</ol>' +
          (p.help_url ? '<a href="' + esc(p.help_url) + '" target="_blank" rel="noopener noreferrer">' + esc(p.help_label || 'Open help') + ' <i class="bi bi-box-arrow-up-right"></i></a>' : '') + '</div>' +
        '<div class="ig-f"><label for="igEmail">Email address *</label><input class="form-control" id="igEmail" type="email" autocomplete="off" placeholder="you@' + (key === 'gmail' ? 'gmail.com' : key === 'yahoo' ? 'yahoo.com' : 'company.com') + '"></div>' +
        '<div class="ig-f"><label for="igPass">' + esc(p.password || 'Password') + ' *</label><div class="ig-pw"><input class="form-control" id="igPass" type="password" autocomplete="new-password" placeholder="Paste it here">' + eyeBtn() + '</div><div class="hint">Stored encrypted. It is never shown again, not even to you.</div></div>' +
        '<div class="ig-f"><label for="igName">Sender name</label><input class="form-control" id="igName" value="' + esc(ME.name || '') + '" autocomplete="off"><div class="hint">Recipients see this next to your address.</div></div>' +
        '<details class="ig-adv"' + (custom ? ' open' : '') + '><summary><i class="bi bi-chevron-right"></i>' + (custom ? 'Server settings' : 'Advanced server settings') + '</summary>' +
          '<div class="row g-2"><div class="col-8 ig-f"><label for="igHost">SMTP host' + (custom ? ' *' : '') + '</label><input class="form-control" id="igHost" value="' + esc(p.host || '') + '" placeholder="smtp.yourdomain.com" autocomplete="off"></div>' +
          '<div class="col-4 ig-f"><label for="igPort">Port</label><input class="form-control" id="igPort" type="number" value="' + (p.port || 587) + '"></div>' +
          '<div class="col-6 ig-f"><label for="igEnc">Encryption</label><select class="form-select" id="igEnc"><option value="tls"' + (p.encryption === 'tls' ? ' selected' : '') + '>STARTTLS (587)</option><option value="ssl"' + (p.encryption === 'ssl' ? ' selected' : '') + '>SSL / TLS (465)</option></select></div>' +
          '<div class="col-6 ig-f"><label for="igUser">Username</label><input class="form-control" id="igUser" placeholder="Same as email" autocomplete="off"></div></div></details>' +
        '<div class="ig-switch"><input class="form-check-input" type="checkbox" id="igShared"><label for="igShared" style="margin:0"><b>Share with my team</b><small>Teammates can send from this address. Only you can change or remove it.</small></label></div>' +
        '<div class="ig-switch"><input class="form-check-input" type="checkbox" id="igDefault"' + (accounts.some(function (a) { return a.mine; }) ? '' : ' checked disabled') + '><label for="igDefault" style="margin:0"><b>Use as my default sender</b><small>Pre-selected whenever you write a new email.</small></label></div>' +
        '<div class="ig-secure"><i class="bi bi-shield-lock-fill"></i><span>We sign in once to check the details. Nothing is saved unless the check succeeds.</span></div>' +
      '</div>' +
      '<div class="ig-dfoot"><button type="button" class="ig-btn" data-bs-dismiss="offcanvas">Cancel</button><button type="button" class="ig-btn pri" id="igGo"><i class="bi bi-plug-fill"></i>Test &amp; connect</button></div>';
    drawer().show(); setTimeout(function () { var e = $('#igEmail'); e && e.focus(); }, 350);
  }

  function showErr(msg) { var e = $('#igErr'); if (!e) return; e.classList.toggle('on', !!msg); e.classList.remove('ok'); e.querySelector('span').textContent = msg || ''; if (msg) e.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }

  function doConnect() {
    var b = $('#igGo'), key = state.current.key;
    var body = {
      provider: key, email: $('#igEmail').value.trim(), password: $('#igPass').value, display_name: $('#igName').value.trim(),
      host: $('#igHost').value.trim(), port: parseInt($('#igPort').value, 10) || null, encryption: $('#igEnc').value, username: $('#igUser').value.trim() || null,
      is_shared: $('#igShared').checked, make_default: $('#igDefault').checked
    };
    if (!body.email) { showErr('Enter your email address.'); $('#igEmail').focus(); return; }
    if (!body.password) { showErr('Enter the ' + (provider(key).password || 'password').toLowerCase() + '.'); $('#igPass').focus(); return; }
    if (key === 'custom' && !body.host) { showErr('Enter your SMTP server.'); $('#igHost').focus(); return; }
    showErr(''); setBusy(b, true, 'Checking…');
    api(CFG.routes.store, 'POST', body).then(function (j) {
      setBusy(b, false);
      if (!j._ok) { showErr(j.message); return; }
      accounts = accounts.concat([j.integration]); if (j.integration.is_default) accounts.forEach(function (a) { if (a.mine && a.id !== j.integration.id) a.is_default = false; });
      drawer().hide(); toast(j.message || 'Connected.'); setTab('connected');
      if (window.LFMail) window.LFMail.refreshAccounts();
    });
  }

  /* ------------------------------------------------------------- manage ---- */
  function openManage(id, tab) {
    var a = byId(id); if (!a) return;
    state.current = { mode: 'manage', id: id, tab: tab || 'settings' };
    var p = provider(a.provider);
    $('#igDrawerHead').innerHTML = tile(a.provider, 44) + '<div style="min-width:0"><h2 id="igDrawerTitle">' + esc(a.email) + '</h2><small>' + esc(p.name) + (a.mine === false ? ' · connected by ' + esc(a.owner_name || 'a teammate') : '') + '</small></div>';
    var tabs = '<div class="ig-dtabs" role="tablist"><button type="button" data-mt="settings" class="' + (state.current.tab === 'settings' ? 'active' : '') + '">Settings</button>' + (a.can_manage ? '<button type="button" data-mt="activity" class="' + (state.current.tab === 'activity' ? 'active' : '') + '">Activity</button>' : '') + '</div>';
    $('#igDrawerBody').innerHTML = tabs + '<div id="igMBody" style="display:flex;flex-direction:column;flex:1;min-height:0"></div>';
    drawer().show(); renderManageTab();
  }

  function renderManageTab() {
    var a = byId(state.current.id); if (!a) return;
    $$('[data-mt]').forEach(function (b) { b.classList.toggle('active', b.dataset.mt === state.current.tab); });
    var box = $('#igMBody'), p = provider(a.provider), can = a.can_manage;
    if (state.current.tab === 'activity') {
      box.innerHTML = '<div class="ig-dbody" id="igAct"><div class="text-center py-4"><span class="ig-spin dark"></span></div></div>';
      api(BASE + '/' + a.id + '/emails').then(function (j) {
        var el = $('#igAct'); if (!el) return;
        if (!j._ok) { el.innerHTML = '<div class="ig-alert on"><i class="bi bi-exclamation-circle-fill"></i><span>' + esc(j.message) + '</span></div>'; return; }
        if (!j.emails.length) { el.innerHTML = '<div class="ig-empty" style="border:0;padding:30px 10px"><span class="ic"><i class="bi bi-send"></i></span><b>No emails sent yet</b><p>Emails you send from this account will be listed here.</p></div>'; return; }
        el.innerHTML = j.emails.map(function (m) {
          return '<div class="ig-mail ' + (m.status === 'failed' ? 'failed' : '') + '"><span class="ic"><i class="bi bi-' + (m.status === 'failed' ? 'x-lg' : 'check2') + '"></i></span><div style="min-width:0"><b>' + esc(m.subject) + '</b><small>To ' + esc((m.to || []).join(', ')) + '</small><small>' + (m.status === 'failed' ? esc(m.error || 'Failed to send') : esc(ago(m.sent_at)) + (m.by ? ' · by ' + esc(m.by) : '') + (m.files ? ' · ' + m.files + ' file' + (m.files > 1 ? 's' : '') : '')) + '</small></div></div>';
        }).join('');
      });
      return;
    }
    var dis = can ? '' : ' disabled';
    box.innerHTML =
      '<div class="ig-dbody">' +
        '<div class="ig-alert' + (a.status !== 'connected' ? ' on' : '') + '" id="igErr" role="alert"><i class="bi bi-exclamation-circle-fill"></i><span>' + esc(a.last_error || 'This account needs attention.') + (can ? ' Update the password below to reconnect.' : '') + '</span></div>' +
        '<div class="ig-stats"><div class="ig-stat"><small>Emails sent</small><b>' + a.sent_count + '</b></div><div class="ig-stat"><small>Last used</small><b>' + esc(ago(a.last_used_at)) + '</b></div><div class="ig-stat"><small>Connected</small><b>' + esc(dateFmt(a.connected_at)) + '</b></div></div>' +
        '<div class="ig-pill ' + (a.status === 'connected' ? 'ok' : 'bad') + '" style="margin-bottom:6px"><span class="dot"></span>' + (a.status === 'connected' ? 'Connected' : 'Needs attention') + '</div> ' + (a.is_default ? '<span class="ig-pill pri"><i class="bi bi-star-fill"></i>Your default</span>' : '') +
        (can ? '<div class="ig-actions"><button type="button" class="ig-btn" data-act="test"><i class="bi bi-arrow-repeat"></i>Test connection</button><button type="button" class="ig-btn" data-act="testsend"><i class="bi bi-send"></i>Send test email</button>' + (a.mine && !a.is_default ? '<button type="button" class="ig-btn" data-act="default"><i class="bi bi-star"></i>Make default</button>' : '') + '</div>' : '') +
        '<div class="ig-f"><label for="igName">Sender name</label><input class="form-control" id="igName" value="' + esc(a.display_name || '') + '"' + dis + '></div>' +
        '<div class="ig-f"><label for="igSig">Signature</label><textarea class="form-control" id="igSig" rows="4" maxlength="2000" placeholder="Best regards,&#10;Your name · Company · Phone"' + dis + '>' + esc(a.signature || '') + '</textarea><div class="hint">Added at the bottom of every new email. You can edit it per email.</div></div>' +
        '<div class="ig-switch"><input class="form-check-input" type="checkbox" id="igShared"' + (a.is_shared ? ' checked' : '') + dis + '><label for="igShared" style="margin:0"><b>Share with my team</b><small>Teammates can send from this address. Only you and super admins can change it.</small></label></div>' +
        (can ? '<details class="ig-adv" id="igCred"' + (a.status !== 'connected' ? ' open' : '') + '><summary><i class="bi bi-chevron-right"></i>Update password / server</summary>' +
          '<div class="ig-f"><label for="igPass">New ' + esc((p.password || 'password').toLowerCase()) + '</label><div class="ig-pw"><input class="form-control" id="igPass" type="password" autocomplete="new-password" placeholder="Leave empty to keep the current one">' + eyeBtn() + '</div></div>' +
          '<div class="row g-2"><div class="col-8 ig-f"><label for="igHost">SMTP host</label><input class="form-control" id="igHost" value="' + esc(a.host || '') + '"></div><div class="col-4 ig-f"><label for="igPort">Port</label><input class="form-control" id="igPort" type="number" value="' + esc(a.port || '') + '"></div>' +
          '<div class="col-6 ig-f"><label for="igEnc">Encryption</label><select class="form-select" id="igEnc"><option value="tls"' + (a.encryption === 'tls' ? ' selected' : '') + '>STARTTLS (587)</option><option value="ssl"' + (a.encryption === 'ssl' ? ' selected' : '') + '>SSL / TLS (465)</option></select></div></div></details>' : '') +
        (can ? '<div class="ig-danger"><div><b>Disconnect this account</b><small>Removes the saved password. Past emails stay in the activity log.</small></div><button type="button" class="ig-btn dng" data-act="remove"><i class="bi bi-trash3"></i>Disconnect</button></div>' : '<div class="ig-secure"><i class="bi bi-lock-fill"></i><span>Only ' + esc(a.owner_name || 'the owner') + ' or a super admin can change this account.</span></div>') +
      '</div>' +
      (can ? '<div class="ig-dfoot"><button type="button" class="ig-btn" data-bs-dismiss="offcanvas">Close</button><button type="button" class="ig-btn pri" data-act="save"><i class="bi bi-check2"></i>Save changes</button></div>' : '');
  }

  function refreshAccount(j) {
    if (j && j.integration) { accounts = accounts.map(function (x) { return x.id === j.integration.id ? j.integration : x; }); }
    if (j && j.accounts) accounts = j.accounts;
    counts();
  }

  function manageAct(act, btn) {
    var a = byId(state.current.id); if (!a) return;
    if (act === 'test') { setBusy(btn, true, 'Testing…'); api(BASE + '/' + a.id + '/test', 'POST').then(function (j) { refreshAccount(j); setBusy(btn, false); renderManageTab(); if (j._ok) toast('Connection is working.'); else showErr(j.message); render(); }); }
    else if (act === 'testsend') { setBusy(btn, true, 'Sending…'); api(BASE + '/' + a.id + '/test-send', 'POST').then(function (j) { setBusy(btn, false); if (j._ok) toast(j.message); else { showErr(j.message); toast(j.message, 'err'); } }); }
    else if (act === 'default') { setBusy(btn, true, ''); api(BASE + '/' + a.id + '/default', 'POST').then(function (j) { if (j._ok) { refreshAccount(j); toast(j.message); renderManageTab(); render(); if (window.LFMail) window.LFMail.refreshAccounts(); } else { setBusy(btn, false); showErr(j.message); } }); }
    else if (act === 'remove') {
      if (btn.dataset.sure !== '1') { btn.dataset.sure = '1'; btn.innerHTML = '<i class="bi bi-exclamation-triangle"></i>Click again to confirm'; setTimeout(function () { if (btn.isConnected) { btn.dataset.sure = ''; btn.innerHTML = '<i class="bi bi-trash3"></i>Disconnect'; } }, 4000); return; }
      setBusy(btn, true, 'Removing…');
      api(BASE + '/' + a.id, 'DELETE').then(function (j) { if (j._ok) { refreshAccount(j); drawer().hide(); toast(j.message); render(); if (window.LFMail) window.LFMail.refreshAccounts(); } else { setBusy(btn, false); showErr(j.message); } });
    }
    else if (act === 'save') {
      var body = { display_name: $('#igName').value.trim(), signature: $('#igSig').value, is_shared: $('#igShared').checked };
      var pw = $('#igPass') && $('#igPass').value;
      if (pw) { body.password = pw; body.host = $('#igHost').value.trim(); body.port = parseInt($('#igPort').value, 10) || null; body.encryption = $('#igEnc').value; }
      else if ($('#igHost') && ($('#igHost').value.trim() !== (a.host || '') || +$('#igPort').value !== +a.port || $('#igEnc').value !== a.encryption)) { body.host = $('#igHost').value.trim(); body.port = parseInt($('#igPort').value, 10) || null; body.encryption = $('#igEnc').value; }
      setBusy(btn, true, pw ? 'Verifying…' : 'Saving…');
      api(BASE + '/' + a.id, 'PATCH', body).then(function (j) { setBusy(btn, false); if (j._ok) { refreshAccount(j); toast(j.message); renderManageTab(); render(); if (window.LFMail) window.LFMail.refreshAccounts(); } else showErr(j.message); });
    }
  }

  /* ---------------------------------------------------------------- init ---- */
  function init() {
    var wrap = $('#igWrap'); if (!wrap) return;
    if (!document.getElementById('igSoonCss')) {
      var css = document.createElement('style'); css.id = 'igSoonCss';
      css.textContent = '.ig-soon-note{margin:-4px 0 12px;font-size:12.5px;color:var(--text-muted)}.ig-sec .bi{font-size:13px}';
      document.head.appendChild(css);
    }
    wrap.addEventListener('click', function (e) {
      var t;
      if ((t = e.target.closest('[data-cat]'))) { state.cat = t.dataset.cat; render(); }
      else if ((t = e.target.closest('[data-connect]'))) openConnect(t.dataset.connect);
      else if ((t = e.target.closest('[data-manage]'))) openManage(+t.dataset.manage);
      else if ((t = e.target.closest('[data-goto]'))) setTab(t.dataset.goto);
      else if ((t = e.target.closest('.ig-tab'))) setTab(t.dataset.tab);
    });
    wrap.addEventListener('keydown', function (e) { var t = e.target.closest('[data-connect]'); if (t && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); openConnect(t.dataset.connect); } });
    $('#igDrawer').addEventListener('click', function (e) {
      var t;
      if ((t = e.target.closest('[data-eye]'))) { var i = t.parentNode.querySelector('input'); i.type = i.type === 'password' ? 'text' : 'password'; t.innerHTML = '<i class="bi bi-eye' + (i.type === 'text' ? '-slash' : '') + '"></i>'; }
      else if ((t = e.target.closest('[data-mt]'))) { state.current.tab = t.dataset.mt; renderManageTab(); }
      else if ((t = e.target.closest('[data-act]'))) manageAct(t.dataset.act, t);
      else if (e.target.closest('#igGo')) doConnect();
    });
    $('#igDrawer').addEventListener('keydown', function (e) { if (e.key === 'Enter' && state.current && state.current.mode === 'connect' && e.target.matches('input')) { e.preventDefault(); doConnect(); } });
    var s = $('#igSearch'); s.addEventListener('input', function () { state.q = s.value.trim(); render(); });
    document.addEventListener('keydown', function (e) { if (e.key === '/' && !/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName)) { e.preventDefault(); s.focus(); } });
    // deep link:  /admin/integrations#connected
    if (location.hash === '#connected') setTab('connected'); else render();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();