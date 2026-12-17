/* ==========================================================================
   LeadFrost — Custom dashboards (loaded ONLY when the plan has the "dashboards" module)
   • dashboard switcher + manage menu: new, rename, duplicate, share with the workspace, set as default, reset, delete
   • widget library (add any widget — including the ones that are not on the standard dashboard)
   Everything is saved through DashboardLayoutController; the server re-checks the plan on every call.
   ========================================================================== */
(function () {
  "use strict";

  var D = window.LFDash;
  if (!D || !D.boot || !D.boot.can_custom) return;

  var $ = function (id) { return document.getElementById(id); };
  var esc = D.esc;
  var root = $("page-dashboard");
  var slot = $("dbSwitchSlot");
  var limits = D.boot.limits || { dashboards: 15, name: 60 };
  var GROUP_ORDER = ["Key metrics", "Charts", "Productivity", "Leads", "Marketing", "Billing", "Chat", "Team"];

  function list() { return D.dashboards(); }
  function mineCount() { return list().filter(function (d) { return d.mine; }).length; }
  function replaceDash(next) {
    var l = list().map(function (d) { return d.id === next.id ? next : d; });
    D.setDashboards(l);
  }

  /* ----------------------------- switcher ----------------------------- */
  function buildSwitcher() {
    if (!slot) return;
    slot.innerHTML =
      '<div class="db-pop-wrap db-switch-wrap"><button type="button" class="db-switch" id="dbSwitchBtn" aria-haspopup="true" aria-expanded="false" title="Switch dashboard">' +
      '<i class="bi bi-columns-gap"></i><span id="dbSwitchName"></span><i class="bi bi-chevron-down db-caret"></i></button>' +
      '<div class="db-pop is-left db-switch-pop" id="dbSwitchPop" role="menu"></div></div>' +
      '<div class="db-pop-wrap"><button type="button" class="db-btn is-icon db-manage-btn" id="dbManageBtn" aria-haspopup="true" aria-expanded="false" aria-label="Dashboard options" title="Dashboard options"><i class="bi bi-three-dots"></i></button>' +
      '<div class="db-pop is-left" id="dbManagePop" role="menu"></div></div><span id="dbShareChip"></span>';
    D.bindPop("dbSwitchBtn", "dbSwitchPop");
    D.bindPop("dbManageBtn", "dbManagePop");
    $("dbSwitchPop").addEventListener("click", function (e) {
      var b = e.target.closest("[data-id]");
      if (b) { D.closePops(); D.activate(+b.dataset.id); return; }
      if (e.target.closest("[data-new]")) { D.closePops(); createDialog(); }
    });
    $("dbManagePop").addEventListener("click", function (e) {
      var b = e.target.closest("[data-act]"); if (!b || b.disabled) return;
      D.closePops(); actions[b.dataset.act] && actions[b.dataset.act]();
    });
  }

  function item(d, act) {
    return '<button type="button" class="it' + (act ? " is-on" : "") + '" data-id="' + d.id + '" role="menuitem"><i class="bi bi-' + (d.mine ? "speedometer2" : "people") + '"></i>' +
      '<span class="nm">' + esc(d.name) + "</span>" + (d.is_default ? '<i class="bi bi-star-fill db-star" title="Opens first"></i>' : "") + (d.is_shared && d.mine ? '<i class="bi bi-people db-tag" title="Shared with your team"></i>' : "") + "</button>";
  }
  function paintSwitcher() {
    if (!slot) return;
    var a = D.active(), all = list(), mine = all.filter(function (d) { return d.mine; }), shared = all.filter(function (d) { return !d.mine; });
    $("dbSwitchName").textContent = a ? a.name : "Dashboard";
    var html = '<div class="db-pop-h">My dashboards</div>' + mine.map(function (d) { return item(d, a && d.id === a.id); }).join("");
    if (shared.length) html += '<div class="sep"></div><div class="db-pop-h">Shared with you</div>' + shared.map(function (d) { return item(d, a && d.id === a.id).replace("</button>", '<span class="db-by">' + esc(d.owner || "") + "</span></button>"); }).join("");
    html += '<div class="sep"></div><button type="button" class="it" data-new="1"><i class="bi bi-plus-lg"></i><span class="nm">New dashboard</span></button>';
    $("dbSwitchPop").innerHTML = html;

    var m = [];
    if (a && a.mine) {
      m.push('<button type="button" class="it" data-act="rename"><i class="bi bi-pencil"></i>Rename</button>');
      m.push('<button type="button" class="it" data-act="duplicate"><i class="bi bi-copy"></i>Duplicate</button>');
      m.push('<button type="button" class="it" data-act="share"><i class="bi bi-' + (a.is_shared ? "person-lock" : "people") + '"></i>' + (a.is_shared ? "Stop sharing" : "Share with team (view only)") + "</button>");
      m.push('<button type="button" class="it" data-act="default"' + (a.is_default ? " disabled" : "") + '><i class="bi bi-star"></i>' + (a.is_default ? "Opens first ✓" : "Open this one first") + "</button>");
      m.push('<div class="sep"></div><button type="button" class="it" data-act="reset"><i class="bi bi-arrow-counterclockwise"></i>Reset layout</button>');
      if (!a.is_primary) m.push('<button type="button" class="it is-danger" data-act="delete"><i class="bi bi-trash3"></i>Delete dashboard</button>');
    } else if (a) {
      m.push('<button type="button" class="it" data-act="duplicate"><i class="bi bi-copy"></i>Duplicate to edit</button>');
    }
    $("dbManagePop").innerHTML = m.join("");

    var chip = $("dbShareChip");
    chip.innerHTML = a && !a.mine ? '<span class="db-chip"><i class="bi bi-eye"></i>Shared by ' + esc(a.owner || "a teammate") + " · view only</span>" : "";
  }

  /* ----------------------------- actions ----------------------------- */
  function nameField(value) {
    return '<label class="db-field"><span>Name</span><input type="text" id="dbNameIn" maxlength="' + limits.name + '" value="' + esc(value || "") + '" autocomplete="off"></label>';
  }
  function nameCheck(v) { return v && v.name && v.name.trim() ? "" : "Give the dashboard a name."; }
  function guard(p) { return p.catch(function (e) { D.toast(e.message || "Something went wrong.", "err"); throw e; }); }

  function createDialog() {
    if (mineCount() >= limits.dashboards) { D.toast("You can have up to " + limits.dashboards + " dashboards. Delete one to create another.", "err"); return; }
    var a = D.active();
    D.modal({
      title: "New dashboard",
      body: nameField("") +
        '<fieldset class="db-field"><span>Start with</span>' +
        '<label class="db-radio"><input type="radio" name="dbTpl" value="blank" checked><b>Blank</b><small>Pick every widget yourself</small></label>' +
        '<label class="db-radio"><input type="radio" name="dbTpl" value="default"><b>Standard widgets</b><small>The usual dashboard, ready to rearrange</small></label>' +
        (a ? '<label class="db-radio"><input type="radio" name="dbTpl" value="copy"><b>Copy of “' + esc(a.name) + "”</b><small>Same widgets and sizes</small></label>" : "") + "</fieldset>",
      ok: "Create dashboard",
      collect: function (w) { return { name: w.querySelector("#dbNameIn").value, tpl: (w.querySelector('input[name="dbTpl"]:checked') || {}).value }; },
      validate: nameCheck,
    }).then(function (v) {
      if (!v) return;
      var body = { name: v.name.trim() };
      if (v.tpl === "copy" && a) body.copy_from = a.id; else body.template = v.tpl === "default" ? "default" : "blank";
      guard(D.api("POST", "", body)).then(function (j) {
        D.setDashboards(list().concat([j.dashboard]));
        D.activate(j.dashboard.id);
        D.toast("“" + j.dashboard.name + "” created.");
        if (v.tpl === "blank") { D.emit("start-editing"); setTimeout(openLib, 150); }
      }).catch(function () {});
    });
  }

  var actions = {
    rename: function () {
      var a = D.active(); if (!a || !a.mine) return;
      D.modal({ title: "Rename dashboard", body: nameField(a.name), ok: "Save", collect: function (w) { return { name: w.querySelector("#dbNameIn").value }; }, validate: nameCheck }).then(function (v) {
        if (!v || v.name.trim() === a.name) return;
        guard(D.api("PATCH", "/" + a.id, { name: v.name.trim() })).then(function (j) { a.name = j.dashboard.name; D.setDashboards(list()); D.toast("Renamed."); }).catch(function () {});
      });
    },
    duplicate: function () {
      var a = D.active(); if (!a) return;
      if (mineCount() >= limits.dashboards) { D.toast("You can have up to " + limits.dashboards + " dashboards. Delete one first.", "err"); return; }
      var base = ("Copy of " + a.name).slice(0, limits.name);
      D.modal({ title: "Duplicate dashboard", body: nameField(base), ok: "Duplicate", collect: function (w) { return { name: w.querySelector("#dbNameIn").value }; }, validate: nameCheck }).then(function (v) {
        if (!v) return;
        guard(D.api("POST", "", { name: v.name.trim(), copy_from: a.id })).then(function (j) {
          D.setDashboards(list().concat([j.dashboard])); D.activate(j.dashboard.id); D.toast("Duplicated — it’s yours to edit.");
        }).catch(function () {});
      });
    },
    share: function () {
      var a = D.active(); if (!a || !a.mine) return;
      var next = !a.is_shared;
      guard(D.api("PATCH", "/" + a.id, { is_shared: next })).then(function (j) {
        a.is_shared = j.dashboard.is_shared; D.setDashboards(list());
        D.toast(a.is_shared ? "Shared — teammates can view (not edit) this dashboard." : "No longer shared.");
      }).catch(function () {});
    },
    "default": function () {
      var a = D.active(); if (!a || !a.mine) return;
      guard(D.api("POST", "/" + a.id + "/default")).then(function () {
        list().forEach(function (d) { if (d.mine) d.is_default = d.id === a.id; });
        D.setDashboards(list()); D.toast("This dashboard will open first.");
      }).catch(function () {});
    },
    reset: function () { D.emit("reset-request"); },
    "delete": function () {
      var a = D.active(); if (!a || !a.mine || a.is_primary) return;
      D.modal({ title: "Delete “" + a.name + "”?", body: "<p>The dashboard and its layout will be removed" + (a.is_shared ? ", and teammates will lose access to it" : "") + ". This can’t be undone.</p>", ok: "Delete", danger: true }).then(function (ok) {
        if (!ok) return;
        guard(D.api("DELETE", "/" + a.id)).then(function (j) {
          var rest = list().filter(function (d) { return d.id !== a.id; });
          rest.forEach(function (d) { if (d.mine) d.is_default = d.id === j.active; });
          D.setDashboards(rest); D.activate(j.active || rest[0].id); D.toast("Dashboard deleted.");
        }).catch(function () {});
      });
    },
  };

  /* ----------------------------- widget library ----------------------------- */
  var lib = null, libPrev = null;
  function buildLib() {
    lib = document.createElement("aside");
    lib.className = "db-lib"; lib.id = "dbLib"; lib.setAttribute("aria-label", "Widget library"); lib.setAttribute("role", "dialog"); lib.setAttribute("aria-hidden", "true");
    lib.innerHTML = '<div class="db-lib-head"><div><h3>Add widgets</h3><p>Choose what appears on this dashboard.</p></div><button type="button" class="db-btn is-icon" data-close aria-label="Close"><i class="bi bi-x-lg"></i></button></div>' +
      '<div class="db-lib-search"><i class="bi bi-search"></i><input type="search" id="dbLibQ" placeholder="Search widgets" aria-label="Search widgets" autocomplete="off"></div>' +
      '<div class="db-lib-list" id="dbLibList"></div>';
    document.body.appendChild(lib);
    var scrim = document.createElement("div"); scrim.className = "db-lib-scrim"; scrim.id = "dbLibScrim"; document.body.appendChild(scrim);
    scrim.addEventListener("click", closeLib);
    lib.querySelector("[data-close]").addEventListener("click", closeLib);
    $("dbLibQ").addEventListener("input", paintLib);
    lib.addEventListener("keydown", function (e) { if (e.key === "Escape") { e.stopPropagation(); closeLib(); } });
    $("dbLibList").addEventListener("click", function (e) {
      var b = e.target.closest("[data-add]"); if (!b || b.disabled) return;
      var el = D.add(b.dataset.add);
      if (el) {
        paintLib();
        el.classList.add("is-new"); setTimeout(function () { el.classList.remove("is-new"); }, 1600);
        el.scrollIntoView({ behavior: window.matchMedia("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth", block: "center" });
        D.toast("“" + (D.catalog[b.dataset.add] || {}).title + "” added.");
      }
    });
  }
  function paintLib() {
    var q = ($("dbLibQ").value || "").trim().toLowerCase(), has = {};
    D.layout().forEach(function (i) { has[i.id] = true; });
    var groups = {};
    Object.keys(D.catalog).forEach(function (id) {
      var c = D.catalog[id];
      if (q && (c.title + " " + c.desc + " " + c.group).toLowerCase().indexOf(q) < 0) return;
      (groups[c.group] = groups[c.group] || []).push(c);
    });
    var names = Object.keys(groups).sort(function (a, b) { var x = GROUP_ORDER.indexOf(a), y = GROUP_ORDER.indexOf(b); return (x < 0 ? 99 : x) - (y < 0 ? 99 : y); });
    var wl = { 3: "Small", 4: "Small", 6: "Medium", 8: "Large", 12: "Full width" };
    $("dbLibList").innerHTML = names.length ? names.map(function (g) {
      return '<div class="db-lib-group"><h4>' + esc(g) + "</h4>" + groups[g].map(function (c) {
        var on = !!has[c.id];
        return '<div class="db-lib-item' + (on ? " is-on" : "") + '"><span class="ic"><i class="bi bi-' + esc(c.icon) + '"></i></span><div class="tx"><b>' + esc(c.title) + "</b><span>" + esc(c.desc) + "</span><em>" + (wl[c.w] || "") + "</em></div>" +
          '<button type="button" class="db-btn ' + (on ? "" : "is-primary") + '" data-add="' + esc(c.id) + '"' + (on ? " disabled" : "") + ">" + (on ? '<i class="bi bi-check2"></i>Added' : '<i class="bi bi-plus-lg"></i>Add') + "</button></div>";
      }).join("") + "</div>";
    }).join("") : '<div class="db-empty"><i class="bi bi-search"></i><b>No widget matches “' + esc(q) + "”</b></div>";
  }
  function openLib() {
    var a = D.active(); if (!a || !a.mine) return;
    if (!D.isEditing()) D.emit("start-editing");
    if (!lib) buildLib();
    libPrev = document.activeElement;
    $("dbLibQ").value = ""; paintLib();
    lib.classList.add("is-open"); $("dbLibScrim").classList.add("is-on"); lib.setAttribute("aria-hidden", "false");
    setTimeout(function () { $("dbLibQ").focus(); }, 60);
  }
  function closeLib() {
    if (!lib) return;
    lib.classList.remove("is-open"); $("dbLibScrim").classList.remove("is-on"); lib.setAttribute("aria-hidden", "true");
    if (libPrev && libPrev.focus && document.contains(libPrev)) libPrev.focus();
  }

  /* ----------------------------- edit bar: "Add widget" ----------------------------- */
  function buildAddButton() {
    var extra = $("dbEditExtra"); if (!extra) return;
    extra.innerHTML = '<button type="button" class="db-btn is-primary" id="dbAddWidget"><i class="bi bi-plus-lg"></i>Add widget</button>';
    $("dbAddWidget").addEventListener("click", openLib);
  }

  D.on("dashboards", paintSwitcher);
  D.on("activate", function () { paintSwitcher(); if (lib && lib.classList.contains("is-open")) paintLib(); });
  D.on("change", function () { if (lib && lib.classList.contains("is-open")) paintLib(); });
  D.on("editing", function (on) { if (!on) closeLib(); });
  D.on("open-library", openLib);
  D.on("mounted", function () { if (lib && lib.classList.contains("is-open")) paintLib(); });

  buildSwitcher(); buildAddButton(); paintSwitcher();
  root.classList.add("has-custom");
})();