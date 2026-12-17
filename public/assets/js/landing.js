/* LeadFrost landing page — nav, hero story, product tabs. No dependencies. */
(function () {
  "use strict";
  var $ = function (id) { return document.getElementById(id); };
  var REDUCE = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  var inr = function (n) { return "₹" + Math.round(n).toLocaleString("en-IN"); };
  
  /* ----------------------------- nav ----------------------------- */
  var nav = $("nav"), burger = $("burger");
  function onScroll() { nav.classList.toggle("is-scrolled", window.scrollY > 8); }
  window.addEventListener("scroll", onScroll, { passive: true }); onScroll();
  function setMenu(open) { nav.classList.toggle("is-open", open); burger.setAttribute("aria-expanded", open ? "true" : "false"); burger.setAttribute("aria-label", open ? "Close menu" : "Open menu"); burger.firstElementChild.className = "bi " + (open ? "bi-x-lg" : "bi-list"); }
  burger.addEventListener("click", function () { setMenu(!nav.classList.contains("is-open")); });
  $("navLinks").addEventListener("click", function (e) { if (e.target.closest("a")) setMenu(false); });
  document.addEventListener("keydown", function (e) { if (e.key === "Escape" && nav.classList.contains("is-open")) { setMenu(false); burger.focus(); } });

  /* ----------------------------- hero story ----------------------------- */
  var board = $("board"), ping = $("ping"), toast = $("stageToast"), toastText = $("stageToastText");
  var initialCols = board.querySelector(".lf-cols").innerHTML;
  var timers = [];
  function later(fn, ms) { timers.push(setTimeout(fn, ms)); }
  function col(name) { return board.querySelector('[data-col="' + name + '"]'); }
  function paintTotals() {
    Array.prototype.forEach.call(board.querySelectorAll(".lf-col"), function (c) {
      var cards = c.querySelectorAll(".lf-card"), sum = 0;
      Array.prototype.forEach.call(cards, function (k) { sum += +k.dataset.val || 0; });
      c.querySelector("[data-count]").textContent = cards.length;
      c.querySelector("[data-sum]").textContent = cards.length ? inr(sum) : "";
    });
  }
  function move(card, to, prepend) {
    var host = col(to).querySelector("[data-cards]");
    var first = card.getBoundingClientRect();
    card.dataset.temp = to;
    if (prepend && host.firstChild) host.insertBefore(card, host.firstChild); else host.appendChild(card);
    paintTotals();
    if (REDUCE || !card.animate) return;
    var last = card.getBoundingClientRect();
    card.animate([{ transform: "translate(" + (first.left - last.left) + "px," + (first.top - last.top) + "px)" }, { transform: "none" }], { duration: 650, easing: "cubic-bezier(.2,.8,.2,1)" });
  }
  function makeNeha() {
    var a = document.createElement("article");
    a.className = "lf-card is-new"; a.dataset.temp = "cold"; a.dataset.val = "240000"; a.id = "nehaCard";
    a.innerHTML = '<b>Neha Singh</b><span>Rooftop solar 5 kW</span><span class="lf-src"><i class="bi bi-megaphone-fill"></i>Meta lead ad</span><footer><em>₹2,40,000</em><i class="lf-av">AV</i></footer>';
    return a;
  }
  function reset() {
    timers.forEach(clearTimeout); timers = [];
    board.querySelector(".lf-cols").innerHTML = initialCols;
    ping.classList.remove("is-on"); toast.classList.remove("is-on");
    paintTotals();
  }
  function play() {
    reset();
    if (REDUCE) { var n = makeNeha(); n.classList.remove("is-new"); col("hot").querySelector("[data-cards]").insertBefore(n, col("hot").querySelector("[data-cards]").firstChild); n.dataset.temp = "hot"; paintTotals(); return; }
    later(function () { ping.classList.add("is-on"); }, 900);
    later(function () { col("cold").querySelector("[data-cards]").insertBefore(makeNeha(), col("cold").querySelector("[data-cards]").firstChild); paintTotals(); }, 2300);
    later(function () { ping.classList.remove("is-on"); }, 4300);
    later(function () { move($("nehaCard"), "warm", true); }, 4900);
    later(function () { toastText.textContent = "Follow-up set for 4:30 pm"; toast.classList.add("is-on"); }, 6200);
    later(function () { move($("nehaCard"), "hot", true); }, 7000);
    later(function () { toast.classList.remove("is-on"); }, 9500);
  }
  $("replay").addEventListener("click", play);
  paintTotals(); play();

  /* ----------------------------- product tabs ----------------------------- */
  var tabs = Array.prototype.slice.call(document.querySelectorAll("#tabs [role=tab]"));
  function selectTab(t, focus) {
    tabs.forEach(function (x) {
      var on = x === t;
      x.setAttribute("aria-selected", on ? "true" : "false"); x.tabIndex = on ? 0 : -1;
      $(x.getAttribute("aria-controls")).hidden = !on;
    });
    if (focus) t.focus();
    if (t.scrollIntoView && t.parentNode.scrollWidth > t.parentNode.clientWidth) t.scrollIntoView({ inline: "center", block: "nearest" });
  }
  tabs.forEach(function (t, i) {
    t.addEventListener("click", function () { selectTab(t); });
    t.addEventListener("keydown", function (e) {
      var j = e.key === "ArrowRight" ? (i + 1) % tabs.length : e.key === "ArrowLeft" ? (i - 1 + tabs.length) % tabs.length : e.key === "Home" ? 0 : e.key === "End" ? tabs.length - 1 : -1;
      if (j < 0) return; e.preventDefault(); selectTab(tabs[j], true);
    });
  });
})();