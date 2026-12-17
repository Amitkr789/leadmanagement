/* ==========================================================================
   LeadFrost — Dashboard builder (every plan)
   "Customize" mode: drag a widget to move it, drag its right edge (or use − / +) to resize it,
   keyboard: focus the grip, Arrow keys move it, Shift+Arrow Left/Right resizes it.
   Changes save automatically (lf-dashboard.js). Undo / Reset are in the bar at the top.
   Removing widgets is shown only when the plan has the "dashboards" module (LFDash.boot.can_custom).
   Pointer events, so mouse, touch and pen all work. No libraries.
   ========================================================================== */
(function () {
  "use strict";

  var D = window.LFDash;
  if (!D) return;

  var $ = function (id) { return document.getElementById(id); };
  var root = $("page-dashboard"), grid = $("dbGrid");
  if (!root || !grid) return;

  var REDUCE = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  var WIDTHS = (D.boot.widths && D.boot.widths.length) ? D.boot.widths : [3, 4, 6, 8, 12];
  var WLABEL = { 3: "25%", 4: "33%", 6: "50%", 8: "67%", 12: "100%" };
  var editing = false;
  var drag = null;

  function allowed(id) {
    var c = D.catalog[id] || { min: 3, max: 12 };
    return WIDTHS.filter(function (w) { return w >= c.min && w <= c.max; });
  }
  function widgets() { return Array.prototype.slice.call(grid.children).filter(function (w) { return w.classList.contains("db-w"); }); }
  function announce(msg) { var l = $("dbLive"); if (l) { l.textContent = ""; setTimeout(function () { l.textContent = msg; }, 20); } }
  function titleOf(el) { var c = D.catalog[el.dataset.w]; return c ? c.title : "widget"; }
  function gapPx() { var g = parseFloat(getComputedStyle(grid).columnGap); return isFinite(g) ? g : 16; }

  /* ----------------------------- chrome on every widget ----------------------------- */
  function paintChrome(el) {
    var id = el.dataset.w, w = +el.dataset.span, list = allowed(id), i = list.indexOf(w);
    var size = el.querySelector(".db-w-size");
    if (size) size.textContent = WLABEL[w] || w + "/12";
    var n = el.querySelector('[data-act="narrow"]'), wd = el.querySelector('[data-act="wider"]');
    if (n) n.disabled = i <= 0;
    if (wd) wd.disabled = i < 0 || i >= list.length - 1;
  }
  D.on("mount", function (el, item, def) {
    var c = document.createElement("div");
    c.className = "db-w-chrome";
    c.innerHTML =
      '<button type="button" class="db-w-grip" aria-label="Move ' + D.esc(def.title) + '. Use the arrow keys to reorder, Shift and arrow keys to resize." title="Drag to move">' +
      '<i class="bi bi-grip-vertical"></i><span class="db-w-name">' + D.esc(def.title) + "</span></button>" +
      '<span class="db-w-tools">' +
      '<button type="button" data-act="narrow" aria-label="Make narrower" title="Narrower"><i class="bi bi-dash-lg"></i></button>' +
      '<span class="db-w-size"></span>' +
      '<button type="button" data-act="wider" aria-label="Make wider" title="Wider"><i class="bi bi-plus-lg"></i></button>' +
      (D.boot.can_custom ? '<button type="button" data-act="remove" class="is-x" aria-label="Remove ' + D.esc(def.title) + '" title="Remove from dashboard"><i class="bi bi-x-lg"></i></button>' : "") +
      "</span>";
    el.appendChild(c);
    var rs = document.createElement("div");
    rs.className = "db-w-rs"; rs.title = "Drag to resize"; rs.setAttribute("aria-hidden", "true");
    el.appendChild(rs);
    paintChrome(el);
  });

  /* ----------------------------- edit mode ----------------------------- */
  function paintToggle() {
    var btn = $("dbCustomize"); if (!btn) return;
    btn.hidden = !D.canEdit();
    btn.setAttribute("aria-pressed", editing ? "true" : "false");
  }
  function setEditing(on) {
    if (on && !D.canEdit()) return;
    editing = !!on;
    root.classList.toggle("is-editing", editing);
    var bar = $("dbEditBar"); if (bar) bar.hidden = !editing;
    D.closePops();
    paintToggle();
    if (!editing) D.flush();
    var nm = $("dbEditName"); if (nm && D.active()) nm.textContent = D.active().name;
    announce(editing ? "Customize mode on. Drag widgets to rearrange." : "Customize mode off.");
    D.emit("editing", editing);
  }
  function paintSave(s) {
    var el = $("dbSaveState"); if (!el) return;
    var map = { saved: ["check2-circle", "All changes saved"], saving: ["arrow-repeat", "Saving…"], dirty: ["pencil", "Unsaved changes…"], error: ["exclamation-circle", "Couldn’t save — click to retry"] };
    var m = map[s] || map.saved;
    el.className = "db-savestate is-" + s;
    el.innerHTML = '<i class="bi bi-' + m[0] + '"></i>' + m[1];
    el.disabled = s !== "error";
  }
  D.on("savestate", paintSave);
  D.on("history", function (n) { var u = $("dbUndo"); if (u) u.disabled = n === 0; });
  D.on("activate", function () {
    if (editing && !D.canEdit()) setEditing(false);
    paintToggle();
    var nm = $("dbEditName"); if (nm && D.active()) nm.textContent = D.active().name;
    Array.prototype.forEach.call(widgets(), paintChrome);
  });
  D.on("ready", paintToggle);
  D.on("mounted", function () { Array.prototype.forEach.call(widgets(), paintChrome); });

  /* ----------------------------- FLIP animation for re-ordering ----------------------------- */
  function flip(change) {
    var els = widgets(), before = new Map();
    els.forEach(function (w) { before.set(w, w.getBoundingClientRect()); });
    change();
    if (REDUCE) return;
    els.forEach(function (w) {
      var a = before.get(w), b = w.getBoundingClientRect();
      var dx = a.left - b.left, dy = a.top - b.top;
      if (!dx && !dy) return;
      w.style.transition = "none"; w.style.transform = "translate(" + dx + "px," + dy + "px)";
      requestAnimationFrame(function () {
        w.style.transition = "transform .18s cubic-bezier(.2,.7,.2,1)"; w.style.transform = "";
        setTimeout(function () { w.style.transition = ""; }, 220);
      });
    });
  }

  /* ----------------------------- drag to move ----------------------------- */
  function stopDrag() {
    document.removeEventListener("pointermove", onMove);
    document.removeEventListener("pointerup", onUp);
    document.removeEventListener("pointercancel", onCancel);
    document.removeEventListener("keydown", onKey, true);
    cancelAnimationFrame(drag && drag.raf || 0);
    if (drag && drag.ghost) drag.ghost.remove();
    if (drag && drag.el) drag.el.classList.remove("is-dragging", "is-resizing");
    root.classList.remove("is-dragging-any");
    document.body.style.userSelect = ""; document.body.style.cursor = "";
    drag = null;
  }
  function startDrag(e, el) {
    drag = { mode: "move", el: el, sx: e.clientX, sy: e.clientY, started: false, px: e.clientX, py: e.clientY, vy: 0, lastMove: 0, origNext: el.nextElementSibling, startIds: widgets().map(function (w) { return w.dataset.w; }) };
    document.addEventListener("pointermove", onMove);
    document.addEventListener("pointerup", onUp);
    document.addEventListener("pointercancel", onCancel);
    document.addEventListener("keydown", onKey, true);
  }
  function beginMove() {
    var r = drag.el.getBoundingClientRect();
    var g = document.createElement("div");
    g.className = "db-drag-ghost";
    g.innerHTML = '<i class="bi bi-' + D.esc((D.catalog[drag.el.dataset.w] || {}).icon || "grip-vertical") + '"></i><span>' + D.esc(titleOf(drag.el)) + "</span>";
    document.body.appendChild(g);
    drag.ghost = g; drag.gw = g.offsetWidth; drag.gh = g.offsetHeight;
    drag.started = true;
    drag.el.classList.add("is-dragging");
    root.classList.add("is-dragging-any");
    document.body.style.userSelect = "none"; document.body.style.cursor = "grabbing";
    drag.offX = Math.min(drag.sx - r.left, drag.gw - 14); drag.offY = Math.min(drag.sy - r.top, drag.gh / 2);
    scrollLoop();
  }
  function placeGhost() { drag.ghost.style.transform = "translate(" + (drag.px - drag.offX) + "px," + (drag.py - drag.offY) + "px)"; }
  function onMove(e) {
    if (!drag) return;
    drag.px = e.clientX; drag.py = e.clientY;
    if (!drag.started) {
      if (Math.abs(e.clientX - drag.sx) + Math.abs(e.clientY - drag.sy) < 5) return;
      beginMove();
    }
    placeGhost();
    var edge = 90, vh = window.innerHeight;
    drag.vy = e.clientY < edge ? -Math.ceil((edge - e.clientY) / 6) : e.clientY > vh - edge ? Math.ceil((e.clientY - (vh - edge)) / 6) : 0;
    retarget();
  }
  function scrollLoop() {
    if (!drag) return;
    if (drag.vy) window.scrollBy(0, drag.vy);
    if (drag.started) retarget();                                       // also settles a fast move that ended inside the throttle window
    drag.raf = requestAnimationFrame(scrollLoop);
  }
  /* Where a widget really sits in the grid, ignoring the FLIP transform that is animating it (hit-testing a moving box makes the drop flicker). */
  function slotRect(w) {
    var g = grid.getBoundingClientRect(), x = g.left + w.offsetLeft, y = g.top + w.offsetTop;
    return { left: x, top: y, right: x + w.offsetWidth, bottom: y + w.offsetHeight, width: w.offsetWidth, height: w.offsetHeight };
  }
  function retarget() {
    var now = Date.now();
    if (now - drag.lastMove < 70) return;
    var px = drag.px, py = drag.py, me = drag.el, mr = slotRect(me);
    if (px >= mr.left && px <= mr.right && py >= mr.top && py <= mr.bottom) return; // hovering its own slot
    var gw = grid.getBoundingClientRect().width, best = null, bestD = Infinity, inside = null;
    widgets().forEach(function (w) {
      if (w === me) return;
      var r = slotRect(w);
      if (px >= r.left && px <= r.right && py >= r.top && py <= r.bottom) inside = w;
      var dx = px - (r.left + r.width / 2), dy = py - (r.top + r.height / 2), d = dx * dx + dy * dy * 1.6;
      if (d < bestD) { bestD = d; best = w; }
    });
    var t = inside || best; if (!t) return;
    var r = slotRect(t);
    var stacked = r.width > gw * 0.8;                                  // full-width rows: decide by height, otherwise by side
    var after = stacked ? py > r.top + r.height / 2 : px > r.left + r.width / 2;
    var ref = after ? t.nextElementSibling : t;
    if (ref === me) ref = me.nextElementSibling;
    if (ref === me.nextElementSibling) return;                          // already there
    drag.lastMove = now;
    flip(function () { grid.insertBefore(me, ref); });
  }
  function finishMove(commit) {
    var el = drag.el, started = drag.started, startIds = drag.startIds, origNext = drag.origNext;
    if (!commit && started) { grid.insertBefore(el, origNext); }
    stopDrag();
    if (!started || !commit) return;
    var ids = widgets().map(function (w) { return w.dataset.w; });
    if (D.reorder(ids)) announce(titleOf(el) + " moved to position " + (ids.indexOf(el.dataset.w) + 1) + " of " + ids.length);
    else if (JSON.stringify(ids) !== JSON.stringify(startIds)) D.remount();
  }
  function onUp() { if (drag && drag.mode === "move") finishMove(true); else if (drag && drag.mode === "resize") finishResize(true); }
  function onCancel() { if (drag && drag.mode === "move") finishMove(false); else if (drag && drag.mode === "resize") finishResize(false); }
  function onKey(e) { if (e.key === "Escape" && drag) { e.preventDefault(); e.stopPropagation(); onCancel(); } }

  /* ----------------------------- drag to resize ----------------------------- */
  function startResize(e, el) {
    drag = { mode: "resize", el: el, id: el.dataset.w, startW: +el.dataset.span, w: +el.dataset.span, started: true };
    el.classList.add("is-resizing");
    root.classList.add("is-dragging-any");
    document.body.style.userSelect = "none"; document.body.style.cursor = "ew-resize";
    document.addEventListener("pointermove", onResizeMove);
    document.addEventListener("pointerup", onUp);
    document.addEventListener("pointercancel", onCancel);
    document.addEventListener("keydown", onKey, true);
  }
  function onResizeMove(e) {
    if (!drag || drag.mode !== "resize") return;
    var gr = grid.getBoundingClientRect(), gap = gapPx(), col = (gr.width - 11 * gap) / 12;
    var left = drag.el.getBoundingClientRect().left;
    var span = Math.round((e.clientX - left + gap) / (col + gap));
    var list = allowed(drag.id), best = list[0], bd = 99;
    list.forEach(function (w) { var d = Math.abs(w - span); if (d < bd) { bd = d; best = w; } });
    if (best !== drag.w) { drag.w = best; D.resize(drag.id, best, true); paintChrome(drag.el); }
  }
  function finishResize(commit) {
    var el = drag.el, id = drag.id, w = drag.w, start = drag.startW;
    document.removeEventListener("pointermove", onResizeMove);
    if (!commit) { D.resize(id, start, true); paintChrome(el); }
    stopDrag();
    if (commit && w !== start) { D.resize(id, w, false); paintChrome(el); announce(titleOf(el) + " is now " + (WLABEL[w] || w) + " wide"); }
  }

  /* ----------------------------- events on the grid ----------------------------- */
  grid.addEventListener("pointerdown", function (e) {
    if (!editing || (e.button !== undefined && e.button !== 0) || drag) return;
    var rs = e.target.closest(".db-w-rs");
    if (rs) { e.preventDefault(); startResize(e, rs.closest(".db-w")); return; }
    var chrome = e.target.closest(".db-w-chrome");
    if (chrome && !e.target.closest(".db-w-tools")) { e.preventDefault(); startDrag(e, chrome.closest(".db-w")); return; }
    // the widget body ignores the pointer while editing, so a press anywhere on the card lands on .db-w itself
    var w = e.target.classList && e.target.classList.contains("db-w") ? e.target : null;
    if (w) { e.preventDefault(); startDrag(e, w); }
  });
  grid.addEventListener("click", function (e) {
    var b = e.target.closest(".db-w-tools [data-act]");
    if (!b || !editing) return;
    var el = b.closest(".db-w"), id = el.dataset.w, act = b.dataset.act;
    if (act === "remove") { D.remove(id); announce(titleOf(el) + " removed. Press Undo to bring it back."); return; }
    stepWidth(el, act === "wider" ? 1 : -1);
  });
  function stepWidth(el, dir) {
    var list = allowed(el.dataset.w), i = list.indexOf(+el.dataset.span), n = list[i + dir];
    if (n == null) return;
    D.resize(el.dataset.w, n, false); paintChrome(el); announce(titleOf(el) + " is now " + (WLABEL[n] || n) + " wide");
  }
  grid.addEventListener("keydown", function (e) {
    var grip = e.target.closest && e.target.closest(".db-w-grip");
    if (!grip || !editing) return;
    var el = grip.closest(".db-w"), k = e.key;
    if (e.shiftKey && (k === "ArrowRight" || k === "ArrowLeft")) { e.preventDefault(); stepWidth(el, k === "ArrowRight" ? 1 : -1); return; }
    var dir = (k === "ArrowLeft" || k === "ArrowUp") ? -1 : (k === "ArrowRight" || k === "ArrowDown") ? 1 : 0;
    if (!dir) return;
    e.preventDefault();
    var list = widgets(), i = list.indexOf(el), j = i + dir;
    if (j < 0 || j >= list.length) return;
    flip(function () { grid.insertBefore(el, dir < 0 ? list[j] : list[j].nextElementSibling); });
    var ids = widgets().map(function (w) { return w.dataset.w; });
    D.reorder(ids);
    grip.focus();
    announce(titleOf(el) + " moved to position " + (j + 1) + " of " + list.length);
  });
  // links inside widgets must not navigate while editing
  grid.addEventListener("click", function (e) { if (editing && e.target.closest(".db-w-body a")) e.preventDefault(); }, true);

  /* ----------------------------- header + bar buttons ----------------------------- */
  function bind() {
    var c = $("dbCustomize"); if (c) c.addEventListener("click", function () { setEditing(!editing); });
    var done = $("dbDone"); if (done) done.addEventListener("click", function () { setEditing(false); });
    var u = $("dbUndo"); if (u) u.addEventListener("click", function () { if (D.undo()) announce("Undone"); });
    var s = $("dbSaveState"); if (s) s.addEventListener("click", function () { D.flush(); });
    var r = $("dbResetLayout"); if (r) r.addEventListener("click", askReset);
    D.on("reset-request", askReset);
    D.on("start-editing", function () { setEditing(true); });
    document.addEventListener("keydown", function (e) { if (e.key === "Escape" && editing && !drag && !document.querySelector(".db-modal, .db-lib.is-open")) setEditing(false); });
    paintSave(root.dataset.save || "saved");
    if (u) u.disabled = true;
  }
  function askReset() {
    var d = D.active(); if (!d || !d.mine) return;
    D.modal({ title: "Reset this dashboard?", body: "<p>Widgets go back to the standard set, in the standard order. This can’t be undone.</p>", ok: "Reset dashboard", danger: true }).then(function (ok) {
      if (!ok) return;
      D.api("POST", "/" + d.id + "/reset").then(function (j) {
        d.layout = j.dashboard.layout;
        D.resetLayout(j.dashboard.layout);
        D.toast("Dashboard reset to the standard widgets.");
      }).catch(function (e) { D.toast(e.message, "err"); });
    });
  }

  D.setEditing = setEditing;
  D.isEditing = function () { return editing; };
  bind();
})();