<!-- ===================== SIDEBAR ===================== -->
 {{-- ==========================================================================
     SIDEBAR (HubSpot-style) — pinned pages, live search, collapsible groups,
     icon-rail mode, scroll fades, live badges, mobile drawer.

     Usage (layouts/app.blade.php):  replace the whole  <aside class="sidebar"> … </aside>
     and the  <div class="sidebar-backdrop"> …  with:   @include('layouts.partials.sidebar')

     Add / remove pages in the $sbGroups array below — nothing else needs editing.
     ========================================================================== --}}
@php
    $sbUser     = auth('admin')->user();
    $sbSuper    = $sbUser && $sbUser->isSuperAdmin();
    $sbInitials = strtoupper(collect(explode(' ', trim($sbUser->name)))->filter()->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->join(''));
    $sbRole     = \Illuminate\Support\Str::headline((string) $sbUser->role);

    $acEmail   = (string) ($sbUser->email ?? '');
    $acSupport = config('app.support_email');
    $acDocs    = config('app.help_url');
    $acOnProf  = request()->routeIs('admin.profile');

    // Workspace (tenant) shown in the header. Never lets a missing table/relation break the page.
    // $sbTenant is kept for the plan gating and the plan card below.
    $sbTenant = null;
    $ws = null;
    try {
        $tid = $sbUser->tenant_id ?? null;
        if ($tid && class_exists(\App\Models\Tenant::class)) {
            $t = \App\Models\Tenant::with('plan')->find($tid);
            if ($t) {
                $sbTenant = $t;
                $status = (string) $t->status;
                $days   = $t->trial_ends_at ? (int) round(now()->startOfDay()->diffInDays($t->trial_ends_at->copy()->startOfDay(), false)) : null;
                $tone   = 'ok';
                if ($t->isExpired() || $t->isSuspended()) { $label = 'Inactive'; $tone = 'bad'; }
                elseif ($status === 'trial') { $label = $days === null ? 'Free trial' : ($days <= 0 ? 'Trial ends today' : 'Trial · ' . $days . ($days === 1 ? ' day' : ' days') . ' left'); $tone = ($days !== null && $days <= 3) ? 'warn' : 'ok'; }
                else { $label = $t->plan?->name ? $t->plan->name . ' plan' : 'Active'; }
                $limit = $t->seatLimit();
                $ws = [
                    'name' => $t->name ?: 'Your workspace', 'label' => $label, 'tone' => $tone,
                    'plan' => $t->plan?->name, 'seats' => $t->seatsUsed() . ($limit ? ' / ' . $limit : ''),
                    'ends' => $status === 'trial' ? $t->trial_ends_at : $t->subscription_ends_at,
                    'endsLabel' => $status === 'trial' ? 'Trial ends' : 'Renews / ends',
                ];
            }
        }
    } catch (\Throwable $e) { $ws = null; }
    $wsInitial = $ws ? mb_strtoupper(mb_substr(trim($ws['name']), 0, 1)) : '';

    // The company's plan decides which pages show. An admin with no company is never restricted here
    // (the EnsureModuleAccess middleware is what really protects the URLs).
    $sbGate = $sbTenant !== null && method_exists($sbTenant, 'enabledModules');
    $sbMods = $sbGate ? $sbTenant->enabledModules() : [];

    // key    = stable id used for pins / badges.        exact = highlight only on this exact path.
    // module = module key the plan must contain (no key = always shown).   super = super admins only.
    // kw     = extra words the sidebar search understands.
    $sbGroups = [
        ['key' => 'home', 'label' => 'Home', 'plain' => true, 'items' => [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'grid-1x2', 'href' => url('admin'), 'exact' => true, 'kw' => 'home overview stats'],
        ]],
        ['key' => 'crm', 'label' => 'CRM', 'items' => [
            ['key' => 'leads',     'label' => 'Leads',     'icon' => 'person-lines-fill', 'href' => url('admin/leads'),     'module' => 'leads',     'kw' => 'pipeline prospects enquiries'],
            ['key' => 'deals',     'label' => 'Deals',     'icon' => 'briefcase',         'href' => url('admin/deals'),     'module' => 'deals',     'kw' => 'opportunities sales'],
            ['key' => 'contacts',  'label' => 'Contacts',  'icon' => 'people',            'href' => url('admin/contacts'),  'module' => 'contacts',  'kw' => 'people customers clients'],
            ['key' => 'companies', 'label' => 'Companies', 'icon' => 'building',          'href' => url('admin/companies'), 'module' => 'companies', 'kw' => 'organisations accounts gst'],
            ['key' => 'tickets',   'label' => 'Support tickets', 'icon' => 'life-preserver', 'href' => url('admin/tickets'), 'module' => 'support_tickets', 'kw' => 'helpdesk complaints issues support', 'super' => true],
        ]],
        ['key' => 'work', 'label' => 'Productivity', 'items' => [
            ['key' => 'chat',      'label' => 'Chat Room', 'icon' => 'chat-dots',     'href' => url('admin/chat'),      'module' => 'chat',  'kw' => 'whatsapp inbox messages'],
            ['key' => 'reminders', 'label' => 'Reminders', 'icon' => 'bell',          'href' => url('admin/reminders'), 'module' => 'tasks', 'kw' => 'alarms follow up'],
            ['key' => 'tasks',     'label' => 'Tasks',     'icon' => 'check2-square', 'href' => url('admin/tasks'),     'module' => 'tasks', 'kw' => 'todo to-do work'],
            [
    'key' => 'integrations',
    'label' => 'Integrations',
    'icon' => 'plug',
    'href' => url('admin/integrations'),
    'kw' => 'gmail yahoo outlook email smtp connect apps mailbox',
    'super' => true,
],
        ]],
        ['key' => 'ai', 'label' => 'Manage AI', 'super' => true, 'items' => [
            ['key' => 'kb',    'label' => 'Knowledge Base', 'icon' => 'journal-text', 'href' => url('admin/knowledge-base'),   'module' => 'knowledge_base', 'kw' => 'documents training answers'],
            ['key' => 'aiset', 'label' => 'AI settings',    'icon' => 'sliders',      'href' => url('admin/chatbot-settings'), 'module' => 'ai_chatbot',     'kw' => 'chatbot bot prompt'],
        ]],
        ['key' => 'account', 'label' => 'Account', 'super' => true, 'items' => [
            ['key' => 'plan', 'label' => 'Plan & billing', 'icon' => 'credit-card-2-front', 'href' => url('admin/plan'), 'kw' => 'subscription upgrade renew pay razorpay invoice'],
        ]],
    ];

    // Drop what this user may not see: super-admin-only pages and modules the plan does not include.
    $sbGroups = collect($sbGroups)
        ->filter(fn ($g) => !($g['super'] ?? false) || $sbSuper)
        ->map(function ($g) use ($sbSuper, $sbGate, $sbMods) {
            $g['items'] = collect($g['items'])
                ->filter(fn ($i) => !($i['super'] ?? false) || $sbSuper)
                ->filter(fn ($i) => empty($i['module']) || !$sbGate || in_array($i['module'], $sbMods, true))
                ->values()->all();
            return $g;
        })
        ->filter(fn ($g) => count($g['items']))
        ->values()->all();
@endphp


<script>
  /* Apply the saved "icon rail" state before first paint so the page never jumps. */
  (function () {
    try {
      var s = JSON.parse(localStorage.getItem('lf.sidebar.v1.' + @json($sbUser->id)) || '{}');
      if (s.rail) document.body.classList.add('sb-rail');
    } catch (e) { /* storage blocked */ }
  })();
</script>

<style>
  /* ---- shell ---- */
  .sidebar { width: 248px; }
  .sidebar [hidden] { display: none !important; }
  body.sb-lock { overflow: hidden; }
  body:not(.sb-ready) .sidebar, body:not(.sb-ready) .main-col { transition: none !important; }
  .main-col { transition: margin-left .2s ease; }
  .sidebar { transition: transform .25s ease, width .2s ease; }

  .sb-top { display: flex; align-items: center; gap: 6px; padding: 18px 12px 12px 18px; }
  .sb-brand { display: flex; align-items: center; gap: 10px; color: #fff; text-decoration: none; min-width: 0; flex: 1; border-radius: 10px; outline: 0; }
  .sb-brand:focus-visible { box-shadow: 0 0 0 2px rgba(129,140,248,.8); }
  .sb-brand .mark { width: 32px; height: 32px; border-radius: 9px; background: linear-gradient(135deg, var(--primary-light), #818CF8); display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 15px; flex-shrink: 0; }
  .sb-brand .name { font-weight: 700; font-size: 16.5px; line-height: 1.1; white-space: nowrap; }
  .sb-brand .name small { display: block; font-size: 10.5px; font-weight: 500; color: var(--sidebar-text); letter-spacing: .06em; margin-top: 3px; }
.sb-brand .sb-logo-full { display: block; width: 100%; max-width: 168px; height: auto; }
.sb-brand .sb-logo-icon { display: none; width: 40px; height: 40px; }



  .sb-iconbtn { width: 30px; height: 30px; border-radius: 8px; border: 0; background: transparent; color: #7E84A3; display: inline-flex; align-items: center; justify-content: center; font-size: 14px; flex-shrink: 0; outline: 0; transition: background .12s, color .12s; }
  .sb-iconbtn:hover { background: rgba(255,255,255,.09); color: #fff; }
  .sb-iconbtn:focus-visible { box-shadow: 0 0 0 2px rgba(129,140,248,.8); }

  /* ---- search ---- */
  .sb-search { position: relative; margin: 2px 14px 8px; }
  .sb-search input { width: 100%; height: 36px; border-radius: 9px; background: rgba(255,255,255,.06); border: 1px solid rgba(255,255,255,.08); color: #fff; font-size: 13px; padding: 0 52px 0 34px; outline: 0; transition: background .12s, border-color .12s, box-shadow .12s; }
  .sb-search input::placeholder { color: #6B7090; }
  .sb-search input:focus { background: rgba(255,255,255,.09); border-color: var(--primary-light); box-shadow: 0 0 0 3px var(--primary-rgb); }
  .sb-search > .bi-search { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #6B7090; font-size: 13px; pointer-events: none; }
  .sb-search kbd { position: absolute; right: 8px; top: 50%; transform: translateY(-50%); font: 600 10.5px/1 inherit; background: rgba(255,255,255,.08); color: #8C92B0; border-radius: 5px; padding: 3px 6px; pointer-events: none; }
  .sb-search .sb-clear { position: absolute; right: 5px; top: 50%; transform: translateY(-50%); width: 26px; height: 26px; display: none; font-size: 11px; }
  .sb-search.has-q kbd { display: none; }
  .sb-search.has-q .sb-clear { display: inline-flex; }
  .sb-search-rail { display: none; position: absolute; inset: 0; border: 0; background: transparent; cursor: pointer; border-radius: 9px; }

  /* ---- scroll area ---- */
  .sb-navwrap { position: relative; flex: 1; min-height: 0; }
  .sb-scroll { height: 100%; overflow-y: auto; overscroll-behavior: contain; padding: 2px 10px 18px; scrollbar-width: thin; scrollbar-color: transparent transparent; }
  .sb-navwrap:hover .sb-scroll { scrollbar-color: rgba(255,255,255,.2) transparent; }
  .sb-scroll::-webkit-scrollbar { width: 8px; }
  .sb-scroll::-webkit-scrollbar-thumb { background: transparent; border-radius: 8px; border: 2px solid var(--sidebar-bg); }
  .sb-navwrap:hover .sb-scroll::-webkit-scrollbar-thumb { background: rgba(255,255,255,.2); }
  .sb-fade { position: absolute; left: 0; right: 0; height: 26px; pointer-events: none; opacity: 0; transition: opacity .15s; z-index: 2; }
  .sb-fade.top { top: 0; background: linear-gradient(var(--sidebar-bg), rgba(21,25,46,0)); }
  .sb-fade.bottom { bottom: 0; background: linear-gradient(rgba(21,25,46,0), var(--sidebar-bg)); }
  .sb-navwrap.can-up .sb-fade.top, .sb-navwrap.can-down .sb-fade.bottom { opacity: 1; }

  /* ---- groups ---- */
  .sb-group, .sb-pinned { margin-top: 6px; }
  .sb-group.plain { margin-top: 0; }
  .sb-head { display: flex; align-items: center; gap: 6px; width: 100%; border: 0; background: transparent; color: #5F6585; font-size: 10.5px; text-transform: uppercase; letter-spacing: .08em; font-weight: 700; padding: 10px 10px 6px; text-align: left; border-radius: 6px; outline: 0; }
  button.sb-head { cursor: pointer; }
  button.sb-head:hover { color: #9BA0BD; }
  button.sb-head:focus-visible { box-shadow: inset 0 0 0 2px rgba(129,140,248,.8); }
  .sb-head .bi-chevron-down { margin-left: auto; font-size: 10px; transition: transform .18s; }
  .sb-group.closed .sb-head .bi-chevron-down { transform: rotate(-90deg); }
  .sb-pinned .sb-head { color: #D9A441; cursor: default; }
  .sb-pinned .sb-head .n { margin-left: auto; font-weight: 700; color: #7E84A3; letter-spacing: 0; }
  .sb-collapse { display: grid; grid-template-rows: 1fr; transition: grid-template-rows .2s ease; }
  .sb-collapse > .sb-list { overflow: hidden; min-height: 0; }
  .sb-group.closed .sb-collapse { grid-template-rows: 0fr; }
  .sb-group.closed .sb-collapse > .sb-list { visibility: hidden; transition: visibility 0s .2s; }

  /* ---- items ---- */
  .sb-item { position: relative; margin-bottom: 2px; }
  .sb-link { display: flex; align-items: center; gap: 11px; padding: 8px 38px 8px 11px; border-radius: 8px; color: var(--sidebar-text); font-size: 13.5px; font-weight: 500; text-decoration: none; position: relative; outline: 0; transition: background .12s, color .12s; }
  .sb-link > i { font-size: 16px; width: 18px; text-align: center; flex-shrink: 0; }
  .sb-label { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; min-width: 0; }
  .sb-label mark { padding: 0; background: transparent; color: #C7D2FE; font-weight: 700; text-decoration: underline; text-decoration-color: rgba(165,180,252,.55); text-underline-offset: 3px; }
  .sb-crumb { display: none; margin-left: auto; font-size: 10.5px; color: #6B7090; padding-left: 8px; white-space: nowrap; }
  .sb-link:hover, .sb-item:focus-within .sb-link { background: rgba(255,255,255,.05); color: #fff; }
  .sb-link:focus-visible { box-shadow: inset 0 0 0 2px rgba(129,140,248,.8); }
  .sb-link.active { background: var(--sidebar-bg-active); color: #fff; }
  .sb-link.active > i { color: var(--primary-light); }
  .sb-link.active::before { content: ''; position: absolute; left: -10px; top: 8px; bottom: 8px; width: 3px; border-radius: 0 4px 4px 0; background: var(--primary-light); }
  .sb-link.kb { background: rgba(99,102,241,.24); color: #fff; }

  .sb-pin { position: absolute; right: 6px; top: 50%; transform: translateY(-50%); width: 26px; height: 26px; border: 0; background: transparent; border-radius: 7px; color: #7E84A3; opacity: 0; display: inline-flex; align-items: center; justify-content: center; font-size: 13px; outline: 0; transition: opacity .12s, background .12s, color .12s; }
  .sb-item:hover .sb-pin, .sb-item:focus-within .sb-pin, .sb-pin:focus-visible { opacity: 1; }
  .sb-pin:hover { background: rgba(255,255,255,.1); color: #fff; }
  .sb-pin:focus-visible { box-shadow: 0 0 0 2px rgba(129,140,248,.8); }
  .sb-pin[aria-pressed="true"] { color: #FBBF24; }
  @media (hover: none) { .sb-pin { opacity: .6; } }

  .sb-badge { position: absolute; right: 10px; top: 50%; transform: translateY(-50%); min-width: 18px; height: 18px; padding: 0 6px; border-radius: 999px; background: rgba(255,255,255,.12); color: #D5D9EE; font-size: 10.5px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; transition: opacity .12s; pointer-events: none; }
  .sb-badge.danger { background: var(--danger); color: #fff; }
  .sb-item:hover .sb-badge, .sb-item:focus-within .sb-badge { opacity: 0; }

  .sb-grip { position: absolute; left: -9px; top: 50%; transform: translateY(-50%); color: #555B7C; font-size: 12px; opacity: 0; pointer-events: none; }
  .sb-pinned .sb-item { cursor: grab; }
  .sb-pinned .sb-item:hover .sb-grip { opacity: 1; }
  .sb-item.dragging { opacity: .35; }
  .sb-item.drop-before { box-shadow: 0 -2px 0 0 var(--primary-light); }
  .sb-item.drop-after { box-shadow: 0 2px 0 0 var(--primary-light); }

  .sb-hint { display: flex; gap: 8px; align-items: flex-start; margin: 2px 2px 6px; padding: 10px 10px 10px 12px; border: 1px dashed rgba(255,255,255,.15); border-radius: 10px; color: #8C92B0; font-size: 12px; line-height: 1.45; }
  .sb-hint .bi-pin-angle-fill { color: #FBBF24; margin-top: 1px; }
  .sb-hint .sb-iconbtn { width: 22px; height: 22px; font-size: 10px; margin: -2px -2px 0 auto; }

  .sb-empty { display: none; text-align: center; padding: 28px 14px; color: #8C92B0; font-size: 12.5px; line-height: 1.5; }
  .sb-empty b { display: block; color: #fff; font-size: 13.5px; margin-bottom: 3px; }
  .sb-empty i { font-size: 22px; display: block; margin-bottom: 8px; color: #555B7C; }
  .sidebar.sb-searching.sb-noresult .sb-empty { display: block; }

  /* search mode: flat list of matches */
  .sidebar.sb-searching .sb-pinned { display: none; }
  .sidebar.sb-searching .sb-head .bi-chevron-down { display: none; }
  .sidebar.sb-searching .sb-group.closed .sb-collapse { grid-template-rows: 1fr; }
  .sidebar.sb-searching .sb-group.closed .sb-collapse > .sb-list { visibility: visible; }
  .sidebar.sb-searching .sb-crumb { display: block; }
  .sidebar.sb-searching .sb-group.plain .sb-head { display: none; }

  /* ---- footer ---- */
  .sb-footer { padding: 10px 12px; border-top: 1px solid rgba(255,255,255,.07); display: flex; align-items: center; gap: 4px; }
  .sb-user { display: flex; align-items: center; gap: 10px; padding: 7px 8px; border-radius: 9px; color: #fff; text-decoration: none; flex: 1; min-width: 0; outline: 0; }
  .sb-user:hover { background: rgba(255,255,255,.05); color: #fff; }
  .sb-user:focus-visible { box-shadow: 0 0 0 2px rgba(129,140,248,.8); }
  .sb-user .info { line-height: 1.25; overflow: hidden; min-width: 0; }
  .sb-user .uname { font-size: 13px; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .sb-user .urole { font-size: 11px; color: var(--sidebar-text); }

  /* ---- tooltip (icon rail) ---- */
  .sb-tip { position: fixed; z-index: 3000; background: #0F1224; color: #fff; font-size: 12.5px; font-weight: 600; padding: 6px 10px; border-radius: 7px; box-shadow: 0 6px 18px rgba(0,0,0,.3); pointer-events: none; opacity: 0; transition: opacity .1s; white-space: nowrap; }
  .sb-tip.show { opacity: 1; }

  /* ---- icon rail (desktop only) ---- */
  @media (min-width: 992px) {
    body.sb-rail .sidebar { width: 72px; }
    body.sb-rail .main-col { margin-left: 72px; }
    body.sb-rail .sb-top { flex-direction: column; padding: 16px 0 6px; gap: 8px; }
    body.sb-rail .sb-brand { flex: none; }
    body.sb-rail .sb-brand .sb-logo-full { display: none; }
body.sb-rail .sb-brand .sb-logo-icon { display: block; }
    body.sb-rail .sb-brand .name, body.sb-rail .sb-label, body.sb-rail .sb-crumb, body.sb-rail .sb-pin, body.sb-rail .sb-grip,
    body.sb-rail .sb-hint, body.sb-rail .sb-search input, body.sb-rail .sb-search kbd, body.sb-rail .sb-search .sb-clear,
    body.sb-rail .sb-user .info, body.sb-rail .sb-pinned .sb-head .n, body.sb-rail .sb-head .bi-chevron-down { display: none; }
    body.sb-rail .sb-search { margin: 2px 14px 6px; height: 40px; border-radius: 10px; background: rgba(255,255,255,.06); }
    body.sb-rail .sb-search > .bi-search { left: 50%; transform: translate(-50%, -50%); font-size: 15px; color: #9BA0BD; }
    body.sb-rail .sb-search-rail { display: block; }
    body.sb-rail .sb-scroll { padding-left: 12px; padding-right: 12px; }
    body.sb-rail .sb-head { font-size: 0; height: 1px; padding: 0; margin: 12px 10px 8px; background: rgba(255,255,255,.09); pointer-events: none; }
    body.sb-rail .sb-group.plain .sb-head { display: none; }
    body.sb-rail .sb-pinned .sb-head > i { display: none; }
    body.sb-rail .sb-group.closed .sb-collapse { grid-template-rows: 1fr; }
    body.sb-rail .sb-group.closed .sb-collapse > .sb-list { visibility: visible; }
    body.sb-rail .sb-link { justify-content: center; padding: 10px 0; }
    body.sb-rail .sb-link > i { font-size: 18px; }
    body.sb-rail .sb-link.active::before { left: -12px; }
    body.sb-rail .sb-badge { right: 8px; top: 6px; transform: none; min-width: 9px; height: 9px; padding: 0; font-size: 0; opacity: 1 !important; border: 2px solid var(--sidebar-bg); box-sizing: content-box; }
    body.sb-rail .sb-pinned .sb-item { cursor: pointer; }
    body.sb-rail .sb-footer { flex-direction: column; padding: 10px 0; }
    body.sb-rail .sb-user { flex: none; padding: 6px; }
  }

  /* ---- mobile drawer ---- */
  @media (max-width: 991.98px) {
    .sidebar { width: 284px; max-width: 86vw; }
    .sb-rail-btn { display: none; }
    .sb-pin { opacity: .6; }
  }
  @media (prefers-reduced-motion: reduce) {
    .sidebar, .main-col, .sb-collapse, .sb-head .bi-chevron-down, .sb-fade, .sb-link, .sb-pin, .sb-tip { transition: none !important; }
  }
</style>
<aside class="sidebar" id="sidebar" aria-label="Main navigation">
  <div class="sb-top">
   <a class="sb-brand" href="{{ url('admin') }}" aria-label="LeadFrost">
  <img class="sb-logo-full" src="{{ asset('assets/images/leadfrost-logo-white.svg') }}" alt="LeadFrost" width="168" height="38">
  <img class="sb-logo-icon" src="{{ asset('assets/images/leadfrost-icon.svg') }}" alt="LeadFrost" width="40" height="40">
</a>
    <button type="button" class="sb-iconbtn sb-rail-btn" id="sbRail" aria-pressed="false" aria-label="Collapse sidebar" data-tip="Collapse sidebar ( [ )"><i class="bi bi-chevron-double-left"></i></button>
  </div>

  <div class="sb-search" id="sbSearchBox" role="search">
    <i class="bi bi-search" aria-hidden="true"></i>
    <input type="text" id="sbSearch" placeholder="Search pages" autocomplete="off" spellcheck="false" aria-label="Search pages">
    <kbd aria-hidden="true">Ctrl K</kbd>
    <button type="button" class="sb-iconbtn sb-clear" id="sbClear" aria-label="Clear search"><i class="bi bi-x-lg"></i></button>
    <button type="button" class="sb-search-rail" id="sbSearchRail" aria-label="Search pages" data-tip="Search pages"></button>
  </div>

  <nav class="sb-navwrap" id="sbNavWrap" aria-label="Pages">
    <div class="sb-scroll" id="sbScroll">

      <section class="sb-pinned" id="sbPinned" hidden>
        <div class="sb-head"><i class="bi bi-pin-angle-fill" aria-hidden="true"></i><span>Pinned</span><span class="n" id="sbPinCount"></span></div>
        <div class="sb-list" id="sbPinnedList"></div>
        <div class="sb-hint" id="sbHint" hidden>
          <i class="bi bi-pin-angle-fill" aria-hidden="true"></i>
          <span>Hover any page and click the pin to keep it here. Drag to reorder.</span>
          <button type="button" class="sb-iconbtn" id="sbHintClose" aria-label="Dismiss tip"><i class="bi bi-x-lg"></i></button>
        </div>
      </section>

      @foreach($sbGroups as $g)
        <section class="sb-group {{ !empty($g['plain']) ? 'plain' : '' }}" data-group="{{ $g['key'] }}" data-glabel="{{ $g['label'] }}">
          @if(empty($g['plain']))
            <button type="button" class="sb-head" data-toggle="{{ $g['key'] }}" aria-expanded="true" aria-controls="sbg-{{ $g['key'] }}">
              <span>{{ $g['label'] }}</span><i class="bi bi-chevron-down" aria-hidden="true"></i>
            </button>
          @else
            <div class="sb-head"><span>{{ $g['label'] }}</span></div>
          @endif
          <div class="sb-collapse"><div class="sb-list" id="sbg-{{ $g['key'] }}">
            @foreach($g['items'] as $it)
              <div class="sb-item" data-key="{{ $it['key'] }}" data-label="{{ $it['label'] }}" data-kw="{{ $it['kw'] ?? '' }}" data-icon="{{ $it['icon'] }}" @if(!empty($it['exact'])) data-exact="1" @endif>
                <a class="sb-link" href="{{ $it['href'] }}" data-tip="{{ $it['label'] }}">
                  <i class="bi bi-{{ $it['icon'] }}" aria-hidden="true"></i>
                  <span class="sb-label">{{ $it['label'] }}</span>
                  <span class="sb-crumb">{{ $g['label'] }}</span>
                  <span class="sb-badge" hidden></span>
                </a>
                <button type="button" class="sb-pin" aria-pressed="false" aria-label="Pin {{ $it['label'] }}" title="Pin to top"><i class="bi bi-pin-angle" aria-hidden="true"></i></button>
              </div>
            @endforeach
          </div></div>
        </section>
      @endforeach

      <div class="sb-empty" id="sbEmpty" role="status">
        <i class="bi bi-search" aria-hidden="true"></i>
        <b>No pages found</b>
        Try another word, e.g. “lead”, “invoice” or “people”.
      </div>
    </div>
    <div class="sb-fade top" aria-hidden="true"></div>
    <div class="sb-fade bottom" aria-hidden="true"></div>
  </nav>

  <div class="sb-footer">
    <a class="sb-user" href="{{ route('admin.profile') }}" data-tip="{{ $sbUser->name }}">
      <div class="avatar avatar-sm">{{ $sbInitials }}</div>
      <div class="info">
        <div class="uname">{{ $sbUser->name }}</div>
        <div class="urole">{{ $sbRole }}</div>
      </div>
    </a>
    <button type="button" class="sb-iconbtn" id="sbLogout" aria-label="Sign out" data-tip="Sign out"><i class="bi bi-box-arrow-right"></i></button>
  </div>

  <div class="visually-hidden" id="sbLive" aria-live="polite"></div>
</aside>

<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
<div class="sb-tip" id="sbTip" role="tooltip"></div>
  <!-- ===================== MAIN ===================== -->
  <div class="main-col">

    <!-- Topbar -->
    <header class="topbar">
      <button class="btn-hamburger" id="hamburgerBtn" aria-label="Open menu"><i class="bi bi-list fs-5"></i></button>

      @if ($ws)
      {{-- Which workspace (company) am I in? --}}
      <div class="dropdown ws-wrap">
        <button type="button" class="ws-chip" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Workspace: {{ $ws['name'] }}">
          <span class="ws-mark" aria-hidden="true">{{ $wsInitial }}</span>
          <span class="ws-txt"><b>{{ $ws['name'] }}</b><small><i class="ws-dot {{ $ws['tone'] }}"></i>{{ $ws['label'] }}</small></span>
          <i class="bi bi-chevron-down ws-caret" aria-hidden="true"></i>
        </button>
        <div class="dropdown-menu ws-menu">
          <div class="ws-menu-head">
            <span class="ws-mark lg" aria-hidden="true">{{ $wsInitial }}</span>
            <div><b>{{ $ws['name'] }}</b><small>Your workspace</small></div>
          </div>
          <dl class="ws-facts">
            <div><dt>Status</dt><dd><i class="ws-dot {{ $ws['tone'] }}"></i>{{ $ws['label'] }}</dd></div>
            @if ($ws['plan'])<div><dt>Plan</dt><dd>{{ $ws['plan'] }}</dd></div>@endif
            <div><dt>Seats used</dt><dd>{{ $ws['seats'] }}</dd></div>
            @if ($ws['ends'])<div><dt>{{ $ws['endsLabel'] }}</dt><dd>{{ $ws['ends']->format('d M Y') }}</dd></div>@endif
            <div><dt>Signed in as</dt><dd>{{ $sbUser->name }} · {{ $sbRole }}</dd></div>
          </dl>
        </div>
      </div>
      @endif

      <!-- <div class="topbar-search">
        <i class="bi bi-search"></i>
        <input type="text" class="form-control" placeholder="Search leads, contacts, deals...">
      </div> -->

      <div class="topbar-actions">
        {{-- Notification center: reminders + tasks, read / unread. Driven by public/assets/js/lf-notifications.js --}}
        <div class="dropdown nc">
          <button class="icon-btn nc-bell" id="ncBtn" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-label="Notifications" title="Notifications">
            <i class="bi bi-bell fs-5"></i>
            <span class="notif-badge" id="ncBadge" hidden>0</span>
          </button>
          <div class="dropdown-menu dropdown-menu-end nc-panel" id="ncPanel" aria-label="Notifications">
            <div class="nc-head">
              <div><h6>Notifications</h6><small id="ncSub">All caught up</small></div>
              <button type="button" class="nc-link" id="ncReadAll"><i class="bi bi-check2-all"></i>Mark all as read</button>
            </div>
            <div class="nc-tabs" id="ncTabs" role="tablist">
              <button type="button" role="tab" data-tab="all" class="on" aria-selected="true">All<span class="n" hidden>0</span></button>
              <button type="button" role="tab" data-tab="reminders" aria-selected="false">Reminders<span class="n" hidden>0</span></button>
              <button type="button" role="tab" data-tab="tasks" aria-selected="false">Tasks<span class="n" hidden>0</span></button>
            </div>
            <div class="nc-filter">
              <label class="nc-switch"><input type="checkbox" id="ncUnreadOnly"><span class="track" aria-hidden="true"></span>Unread only</label>
              <button type="button" class="nc-mute" id="ncMute" aria-label="Toggle alarm sound"><i class="bi bi-volume-up"></i></button>
            </div>
            <div class="nc-list" id="ncList" role="list"><div class="nc-empty"><span class="ic"><i class="bi bi-bell"></i></span><b>Loading…</b></div></div>
            <div class="nc-foot">
              <a href="{{ url('admin/reminders') }}"><i class="bi bi-alarm"></i>All reminders</a>
              <a href="{{ url('admin/tasks') }}"><i class="bi bi-check2-square"></i>All tasks</a>
            </div>
          </div>
        </div>

        <button class="icon-btn d-none d-md-flex" data-bs-toggle="tooltip" title="Help" aria-label="Help"><i class="bi bi-question-circle fs-5"></i></button>
    <div class="dropdown">
  <button type="button" class="acct-trigger" id="acctBtn" data-bs-toggle="dropdown" aria-expanded="false" aria-haspopup="true" aria-label="Account menu for {{ $sbUser->name }}">
    <span class="acct-av sm" aria-hidden="true">{{ $sbInitials }}<i class="acct-on"></i></span>
    <span class="acct-who d-none d-lg-flex"><b>{{ $sbUser->name }}</b><small>{{ $sbRole }}</small></span>
    <i class="bi bi-chevron-down acct-chev d-none d-sm-inline" aria-hidden="true"></i>
  </button>

  <div class="dropdown-menu dropdown-menu-end acct-menu acct-account" aria-labelledby="acctBtn">

    <div class="acct-card">
      <span class="acct-av lg" aria-hidden="true">{{ $sbInitials }}<i class="acct-on"></i></span>
      <div class="acct-id">
        <b title="{{ $sbUser->name }}">{{ $sbUser->name }}</b>
        @if ($acEmail)<small title="{{ $acEmail }}">{{ $acEmail }}</small>@endif
        <span class="acct-role"><i class="bi bi-{{ $sbSuper ? 'shield-check' : 'person-badge' }}" aria-hidden="true"></i>{{ $sbRole }}</span>
      </div>
    </div>

    @if ($ws)
    <div class="acct-ws">
      <div class="acct-ws-top">
        <span class="acct-ws-mark" aria-hidden="true">{{ $wsInitial }}</span>
        <div class="acct-ws-name"><b>{{ $ws['name'] }}</b><small>Workspace</small></div>
        <span class="acct-pill {{ $ws['tone'] }}"><i class="acct-dot"></i>{{ $ws['label'] }}</span>
      </div>
      <div class="acct-stats">
        @if ($ws['plan'])<div><small>Plan</small><b>{{ $ws['plan'] }}</b></div>@endif
        <div><small>Seats used</small><b>{{ $ws['seats'] }}</b></div>
        @if ($ws['ends'])<div><small>{{ $ws['endsLabel'] }}</small><b>{{ $ws['ends']->format('d M Y') }}</b></div>@endif
      </div>
    </div>
    @endif

    <div class="acct-list">
      <a class="dropdown-item acct-item {{ $acOnProf ? 'is-current' : '' }}" href="{{ route('admin.profile') }}" @if($acOnProf) aria-current="page" @endif>
        <span class="acct-tile"><i class="bi bi-person" aria-hidden="true"></i></span>
        <span class="acct-txt"><b>My profile</b><small>Name, password and preferences</small></span>
      </a>
      @if ($sbSuper)
      <a class="dropdown-item acct-item" href="{{ route('admin.register') }}">
        <span class="acct-tile"><i class="bi bi-gear" aria-hidden="true"></i></span>
        <span class="acct-txt"><b>Settings</b><small>Team members and workspace</small></span>
      </a>
      @endif
      <button type="button" class="dropdown-item acct-item" data-open-shortcuts>
        <span class="acct-tile"><i class="bi bi-keyboard" aria-hidden="true"></i></span>
        <span class="acct-txt"><b>Keyboard shortcuts</b><small>Press ? anywhere</small></span>
        <kbd class="acct-kbd">?</kbd>
      </button>
    </div>

    <div class="acct-foot">
      <form id="logoutForm" method="POST" action="{{ route('admin.logout') }}" class="d-none">@csrf</form>
      <a class="dropdown-item acct-item acct-out" href="{{ route('admin.logout') }}" id="logoutBtn">
        <span class="acct-tile"><i class="bi bi-box-arrow-right" aria-hidden="true"></i></span>
        <span class="acct-txt"><b>Sign out</b></span>
      </a>
    </div>
  </div>
</div>
      </div>
    </header>

    <style>
      /* ---------- workspace chip ---------- */
      .topbar .ws-wrap { flex-shrink: 1; min-width: 0; }
      .ws-chip { display: flex; align-items: center; gap: 9px; max-width: 270px; min-width: 0; border: 1px solid var(--border); background: #fff; border-radius: 12px; padding: 5px 10px 5px 6px; text-align: left; transition: border-color .12s, box-shadow .12s; }
      .ws-chip:hover, .ws-chip[aria-expanded="true"] { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(var(--primary-rgb), .1); }
      .ws-mark { width: 30px; height: 30px; border-radius: 9px; background: linear-gradient(135deg, var(--primary)); color: #fff; font-weight: 800; font-size: 13px; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
      .ws-mark.lg { width: 40px; height: 40px; border-radius: 11px; font-size: 16px; }
      .ws-txt { display: flex; flex-direction: column; line-height: 1.15; min-width: 0; }
      .ws-txt b { font-size: 13px; font-weight: 700; color: var(--text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
      .ws-txt small { display: flex; align-items: center; gap: 5px; font-size: 11px; color: var(--text-muted); white-space: nowrap; }
      .ws-caret { font-size: 10px; color: var(--text-muted); flex-shrink: 0; }
      .ws-dot { width: 7px; height: 7px; border-radius: 50%; background: #16A34A; display: inline-block; flex-shrink: 0; }
      .ws-dot.warn { background: #F59E0B; } .ws-dot.bad { background: var(--danger); }
      .ws-menu { width: 300px; padding: 0; border-radius: 14px; overflow: hidden; border-color: var(--border); box-shadow: 0 16px 40px rgba(20, 24, 60, .16); }
      .ws-menu-head { display: flex; align-items: center; gap: 12px; padding: 14px 16px; background: var(--primary-50); border-bottom: 1px solid var(--border); }
      .ws-menu-head b { display: block; font-size: 14.5px; line-height: 1.2; word-break: break-word; }
      .ws-menu-head small { color: var(--text-muted); font-size: 12px; }
      .ws-facts { margin: 0; padding: 6px 16px 10px; }
      .ws-facts > div { display: flex; justify-content: space-between; gap: 14px; padding: 8px 0; border-bottom: 1px solid #F0F1F6; font-size: 13px; }
      .ws-facts > div:last-child { border-bottom: 0; }
      .ws-facts dt { font-weight: 500; color: var(--text-muted); }
      .ws-facts dd { margin: 0; font-weight: 600; text-align: right; display: flex; align-items: center; gap: 6px; justify-content: flex-end; min-width: 0; word-break: break-word; }
      @media (max-width: 767.98px) { 
        /*.ws-txt small { display: none; } */
        .ws-chip { max-width: 170px; } }
      @media (max-width: 479.98px) {
       /*.ws-txt, .ws-caret { display: none; } */
       .ws-chip { padding: 4px; } }

      /* ---------- notification bell + panel ---------- */
      .icon-btn { position: relative; }
      .notif-badge { position: absolute; top: 1px; right: 1px; min-width: 1px; height: 17px; padding: 0 5px; background: var(--danger); color: #fff; border-radius: 20px; font-size: 10px; font-weight: 800; display: flex; align-items: center; justify-content: center; line-height: 1; border: 2px solid #fff; box-sizing: content-box; }
      .notif-badge[hidden] { display: none !important; }
      .nc-panel { width: 420px; max-width: calc(100vw - 16px); padding: 0; border: 1px solid var(--border); border-radius: 16px; box-shadow: 0 20px 50px rgba(20, 24, 60, .2); overflow: hidden; }
      .nc-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 14px 16px 8px; }
      .nc-head h6 { margin: 0; font-size: 16px; font-weight: 800; letter-spacing: -.01em; }
      .nc-head small { color: var(--text-muted); font-size: 12px; }
      .nc-link { border: 0; background: transparent; color: var(--primary); font-weight: 700; font-size: 12.5px; padding: 5px 8px; border-radius: 8px; display: inline-flex; gap: 5px; align-items: center; }
      .nc-link:hover:not(:disabled) { background: var(--primary-50); }
      .nc-link:disabled { color: #A7ABC2; cursor: default; }
      .nc-tabs { display: flex; gap: 2px; padding: 0 12px; border-bottom: 1px solid var(--border); }
      .nc-tabs button { position: relative; border: 0; background: transparent; padding: 9px 10px 11px; font-size: 13px; font-weight: 600; color: var(--text-muted); display: inline-flex; align-items: center; gap: 6px; }
      .nc-tabs button:hover { color: var(--text); }
      .nc-tabs button.on { color: var(--primary); }
      .nc-tabs button.on::after { content: ""; position: absolute; left: 8px; right: 8px; bottom: -1px; height: 2.5px; border-radius: 2px; background: var(--primary); }
      .nc-tabs .n { min-width: 18px; height: 18px; padding: 0 5px; border-radius: 99px; background: var(--danger); color: #fff; font-size: 10.5px; font-weight: 800; display: inline-flex; align-items: center; justify-content: center; }
      .nc-tabs .n[hidden] { display: none; }
      .nc-filter { display: flex; align-items: center; justify-content: space-between; padding: 8px 16px; background: #FAFBFE; border-bottom: 1px solid #F0F1F6; }
      .nc-switch { display: inline-flex; align-items: center; gap: 8px; font-size: 12.5px; font-weight: 600; color: var(--text-muted); cursor: pointer; margin: 0; }
      .nc-switch input { position: absolute; opacity: 0; width: 0; height: 0; }
      .nc-switch .track { width: 30px; height: 17px; border-radius: 99px; background: #CDD1E4; position: relative; transition: background .15s; }
      .nc-switch .track::after { content: ""; position: absolute; top: 2px; left: 2px; width: 13px; height: 13px; border-radius: 50%; background: #fff; transition: transform .15s; box-shadow: 0 1px 2px rgba(0, 0, 0, .2); }
      .nc-switch input:checked + .track { background: var(--primary); }
      .nc-switch input:checked + .track::after { transform: translateX(13px); }
      .nc-switch input:focus-visible + .track { box-shadow: 0 0 0 3px rgba(var(--primary-rgb), .25); }
      .nc-mute { border: 0; background: transparent; width: 28px; height: 28px; border-radius: 8px; color: var(--text-muted); display: inline-flex; align-items: center; justify-content: center; }
      .nc-mute:hover { background: #EEF0F8; color: var(--text); }
      .nc-list { max-height: min(62vh, 470px); overflow-y: auto; overscroll-behavior: contain; }
      .nc-sec { display: flex; align-items: center; gap: 8px; padding: 12px 16px 6px; font-size: 11px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: var(--text-muted); }
      .nc-sec em { font-style: normal; background: #EEF0F8; color: var(--text-muted); border-radius: 99px; padding: 1px 7px; font-size: 10.5px; }
      .nc-sec.quiet { padding-top: 14px; border-top: 1px solid #F0F1F6; margin-top: 4px; }
      .nc-item { position: relative; display: flex; align-items: flex-start; gap: 10px; padding: 12px 12px 12px 22px; border-bottom: 1px solid #F3F4F9; transition: background .12s; }
      .nc-item:hover { background: #F8F9FD; }
      .nc-item.unread { background: rgba(var(--primary-rgb), .045); }
      .nc-item.unread:hover { background: rgba(var(--primary-rgb), .08); }
      .nc-item.soft { opacity: .82; }
      .nc-dot { position: absolute; left: 8px; top: 24px; width: 8px; height: 8px; border-radius: 50%; background: transparent; }
      .nc-item.unread .nc-dot { background: var(--primary); }
      .nc-av { width: 38px; height: 38px; border-radius: 50%; flex-shrink: 0; display: inline-flex; align-items: center; justify-content: center; font-weight: 800; font-size: 13px; }
      .nc-av.t0 { background: #E0E7FF; color: #3730A3; } .nc-av.t1 { background: #FCE7F3; color: #9D174D; } .nc-av.t2 { background: #DCFCE7; color: #166534; }
      .nc-av.t3 { background: #FEF3C7; color: #92400E; } .nc-av.t4 { background: #CFFAFE; color: #155E75; } .nc-av.t5 { background: #EDE9FE; color: #5B21B6; }
      .nc-av.task { background: #E0F2FE; color: #0369A1; font-size: 17px; }
      .nc-main { flex: 1; min-width: 0; }
      .nc-body { cursor: pointer; border-radius: 8px; outline: 0; }
      .nc-body:focus-visible { box-shadow: 0 0 0 2px rgba(var(--primary-rgb), .4); }
      .nc-top { display: flex; align-items: baseline; justify-content: space-between; gap: 8px; }
      .nc-name { font-size: 13.5px; font-weight: 700; color: var(--text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
      .nc-item.unread .nc-name { font-weight: 800; }
      .nc-time { font-size: 11.5px; color: var(--text-muted); white-space: nowrap; flex-shrink: 0; }
      .nc-note { font-size: 13px; color: #4B5069; margin-top: 1px; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; word-break: break-word; }
      .nc-meta { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; }
      .nc-chip { display: inline-flex; align-items: center; gap: 5px; border-radius: 99px; padding: 2px 9px; font-size: 11.5px; font-weight: 700; background: #EEF0F8; color: #5A5F7D; }
      .nc-chip.due { background: var(--danger-bg); color: var(--danger); }
      .nc-chip.apt { background: var(--primary-50); color: var(--primary); }
      .nc-acts { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 9px; }
      .nc-btn { display: inline-flex; align-items: center; gap: 5px; border: 1px solid var(--border); background: #fff; color: var(--text); border-radius: 8px; padding: 4px 10px; font-size: 12px; font-weight: 700; transition: all .12s; }
      .nc-btn:hover { border-color: var(--primary); color: var(--primary); }
      .nc-btn.primary { background: var(--primary); border-color: var(--primary); color: #fff; }
      .nc-btn.primary:hover { filter: brightness(1.08); color: #fff; }
      .nc-btn.on { border-color: var(--primary); color: var(--primary); background: var(--primary-50); }
      .nc-snz { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; padding: 8px; border-radius: 10px; background: #F3F5FC; }
      .nc-snz button { border: 1px solid var(--border); background: #fff; border-radius: 99px; padding: 3px 11px; font-size: 12px; font-weight: 600; color: var(--text); }
      .nc-snz button:hover { border-color: var(--primary); color: var(--primary); }
      .nc-snz button.quiet { background: transparent; border-color: transparent; color: var(--text-muted); margin-left: auto; }
      .nc-snz button.quiet:hover { color: var(--danger); }
      .nc-read { border: 0; background: transparent; width: 28px; height: 28px; border-radius: 50%; color: #B3B8D0; display: inline-flex; align-items: center; justify-content: center; font-size: 17px; flex-shrink: 0; margin-top: 1px; transition: all .12s; }
      .nc-read:hover { background: #E8EBF8; color: var(--primary); }
      .nc-read.is-read { color: #22A06B; }
      .nc-empty { display: flex; flex-direction: column; align-items: center; text-align: center; gap: 4px; padding: 38px 28px; }
      .nc-empty .ic { width: 52px; height: 52px; border-radius: 50%; background: var(--primary-50); color: var(--primary); display: inline-flex; align-items: center; justify-content: center; font-size: 22px; margin-bottom: 8px; }
      .nc-empty b { font-size: 14.5px; }
      .nc-empty small { color: var(--text-muted); font-size: 12.5px; max-width: 250px; }
      .nc-foot { display: flex; justify-content: space-between; padding: 10px 16px; border-top: 1px solid var(--border); background: #FAFBFE; }
      .nc-foot a { color: var(--primary); text-decoration: none; font-weight: 700; font-size: 12.5px; display: inline-flex; gap: 6px; align-items: center; }
      .nc-foot a:hover { text-decoration: underline; }
      @media (max-width: 575.98px) {
        .nc-panel { position: fixed !important; inset: 62px 8px auto 8px !important; width: auto; transform: none !important; }
        .nc-list { max-height: calc(100vh - 290px); }
      }

      /* ---------- "Reminder due" popup ---------- */
      .lf-alarm .modal-dialog { max-width: 480px; }
      .lf-alarm .modal-content { border: 0; border-radius: 20px; overflow: hidden; box-shadow: 0 24px 70px rgba(20, 24, 60, .35); }
      .lf-alarm-head { display: flex; align-items: center; gap: 12px; padding: 16px 16px 14px 20px; background: linear-gradient(135deg, var(--primary), var(--primary-light)); color: #fff; }
      .lf-alarm-head .ring { width: 42px; height: 42px; border-radius: 50%; background: rgba(255, 255, 255, .2); display: inline-flex; align-items: center; justify-content: center; font-size: 19px; animation: lfRing 1.6s ease-in-out infinite; transform-origin: 50% 12%; }
      .lf-alarm-head .ttl { flex: 1; min-width: 0; }
      .lf-alarm-head h5 { margin: 0; font-size: 17px; font-weight: 800; }
      .lf-alarm-head small { opacity: .85; font-size: 12.5px; }
      .lf-iconbtn { border: 0; background: rgba(255, 255, 255, .16); color: #fff; width: 32px; height: 32px; border-radius: 9px; display: inline-flex; align-items: center; justify-content: center; }
      .lf-iconbtn:hover { background: rgba(255, 255, 255, .3); }
      @keyframes lfRing { 0%, 60%, 100% { transform: rotate(0); } 10% { transform: rotate(14deg); } 20% { transform: rotate(-12deg); } 30% { transform: rotate(9deg); } 40% { transform: rotate(-6deg); } 50% { transform: rotate(3deg); } }
      @media (prefers-reduced-motion: reduce) { .lf-alarm-head .ring { animation: none; } }
      .lf-alarm-body { padding: 14px 16px 4px; max-height: 52vh; overflow-y: auto; }
      .lf-acard { display: flex; gap: 12px; padding: 14px; border: 1px solid var(--border); border-radius: 14px; margin-bottom: 10px; background: #fff; }
      .lf-acard .nc-av { width: 42px; height: 42px; font-size: 14px; }
      .lf-acard .mid { flex: 1; min-width: 0; }
      .lf-acard .top { display: flex; justify-content: space-between; gap: 8px; align-items: baseline; }
      .lf-acard .top b { font-size: 15px; font-weight: 800; }
      .lf-acard .top span { font-size: 12px; color: var(--danger); font-weight: 700; white-space: nowrap; }
      .lf-acard .note { font-size: 13.5px; color: #4B5069; margin-top: 2px; word-break: break-word; }
      .lf-acard .acts { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 11px; }
      .lf-acard .nc-btn { padding: 6px 12px; font-size: 12.5px; }
      .lf-alarm-foot { display: flex; justify-content: flex-end; gap: 8px; padding: 10px 16px 16px; }
      @media (max-width: 575.98px) { .lf-alarm-foot .btn { flex: 1; } }
      /* ---------- trigger ---------- */
  .acct-trigger { display: inline-flex; align-items: center; gap: 9px; border: 1px solid transparent; background: transparent; border-radius: 12px; padding: 4px 8px 4px 4px; color: var(--text); outline: 0; transition: background .12s, border-color .12s, box-shadow .12s; }
  .acct-trigger:hover { background: var(--bg); }
  .acct-trigger[aria-expanded="true"] { background: var(--primary-50); border-color: var(--primary-100); }
  .acct-trigger:focus-visible { box-shadow: 0 0 0 3px rgba(var(--primary-rgb), .3); }
  .acct-who { flex-direction: column; line-height: 1.15; text-align: left; min-width: 0; }
  .acct-who b { font-size: 13px; font-weight: 700; max-width: 140px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .acct-who small { font-size: 11px; color: var(--text-muted); }
  .acct-chev { font-size: 10px; color: var(--text-muted); transition: transform .18s; }
  .acct-trigger[aria-expanded="true"] .acct-chev { transform: rotate(180deg); }

  /* ---------- avatar ---------- */
  .acct-av { position: relative; flex-shrink: 0; display: inline-flex; align-items: center; justify-content: center; color: #fff; font-weight: 800; letter-spacing: .02em; background: linear-gradient(135deg, var(--primary), var(--primary-light)); box-shadow: inset 0 0 0 1px rgba(255,255,255,.25); }
  .acct-av.sm { width: 34px; height: 34px; border-radius: 50%; font-size: 12.5px; }
  .acct-av.lg { width: 54px; height: 54px; border-radius: 16px; font-size: 19px; }
  .acct-on { position: absolute; right: -1px; bottom: -1px; width: 10px; height: 10px; border-radius: 50%; background: var(--success); border: 2px solid #fff; box-sizing: content-box; }
  .acct-av.sm .acct-on { right: -2px; bottom: -2px; }

  /* ---------- menu shell ---------- */
  .acct-menu { padding: 0; border: 1px solid var(--border); border-radius: 14px; box-shadow: var(--shadow-lg); overflow: hidden; margin-top: 8px !important; }
  .acct-menu.show { animation: acctIn .14s ease-out; }
  @keyframes acctIn { from { opacity: 0; transform: translateY(-4px) scale(.985); } to { opacity: 1; transform: none; } }
  .acct-account { width: 330px; max-width: calc(100vw - 16px); }
  .acct-help { width: 310px; max-width: calc(100vw - 16px); }

  /* ---------- account header ---------- */
  .acct-card { display: flex; align-items: center; gap: 14px; padding: 18px 18px 16px; background: linear-gradient(180deg, var(--primary-50), #fff); }
  .acct-id { min-width: 0; display: flex; flex-direction: column; gap: 2px; }
  .acct-id b { font-size: 15.5px; font-weight: 800; color: var(--text); line-height: 1.2; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .acct-id small { font-size: 12.5px; color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .acct-role { align-self: flex-start; margin-top: 5px; display: inline-flex; align-items: center; gap: 5px; padding: 2px 9px; border-radius: 99px; background: #fff; border: 1px solid var(--primary-100); color: #B4400F; font-size: 11.5px; font-weight: 700; }

  /* ---------- workspace card ---------- */
  .acct-ws { margin: 0 12px 6px; padding: 12px; border: 1px solid var(--border); border-radius: 12px; background: #fff; }
  .acct-ws-top { display: flex; align-items: center; gap: 10px; }
  .acct-ws-mark { width: 32px; height: 32px; border-radius: 9px; background: var(--sidebar-bg); color: #fff; font-weight: 800; font-size: 13px; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
  .acct-ws-name { min-width: 0; flex: 1; line-height: 1.2; }
  .acct-ws-name b { display: block; font-size: 13px; font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .acct-ws-name small { font-size: 11.5px; color: var(--text-muted); }
  .acct-pill { display: inline-flex; align-items: center; gap: 6px; flex-shrink: 0; padding: 3px 9px; border-radius: 99px; font-size: 11.5px; font-weight: 700; background: var(--success-bg); color: #116B34; }
  .acct-pill .acct-dot { width: 6px; height: 6px; border-radius: 50%; background: var(--success); }
  .acct-pill.warn { background: var(--warning-bg); color: #8F4A05; } .acct-pill.warn .acct-dot { background: var(--warning); }
  .acct-pill.bad { background: var(--danger-bg); color: #A51B1B; } .acct-pill.bad .acct-dot { background: var(--danger); }
  .acct-stats { display: flex; gap: 6px; margin-top: 11px; padding-top: 11px; border-top: 1px dashed var(--border); }
  .acct-stats > div { flex: 1; min-width: 0; line-height: 1.25; }
  .acct-stats small { display: block; font-size: 11px; color: var(--text-muted); }
  .acct-stats b { display: block; font-size: 12.5px; font-weight: 700; color: var(--text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

  /* ---------- rows ---------- */
  .acct-list { padding: 6px; }
  .acct-item { display: flex; align-items: center; gap: 12px; width: 100%; padding: 8px 10px; border: 0; border-radius: 10px; background: transparent; color: var(--text); text-align: left; white-space: normal; outline: 0; transition: background .1s; }
  .acct-item:hover, .acct-item:focus { background: var(--bg); color: var(--text); }
  .acct-item:focus-visible { box-shadow: inset 0 0 0 2px rgba(var(--primary-rgb), .45); }
  .acct-item:active { background: #EAF0F6; color: var(--text); }
  .acct-item.is-current { background: var(--primary-50); }
  .acct-tile { width: 34px; height: 34px; border-radius: 9px; background: var(--bg); color: var(--text); display: inline-flex; align-items: center; justify-content: center; font-size: 16px; flex-shrink: 0; transition: background .1s, color .1s; }
  .acct-item:hover .acct-tile, .acct-item:focus .acct-tile { background: #fff; box-shadow: 0 0 0 1px var(--border); color: var(--primary); }
  .acct-item.is-current .acct-tile { background: #fff; color: var(--primary); box-shadow: 0 0 0 1px var(--primary-100); }
  .acct-txt { display: flex; flex-direction: column; min-width: 0; flex: 1; line-height: 1.25; }
  .acct-txt b { font-size: 13.5px; font-weight: 600; }
  .acct-txt small { font-size: 12px; color: var(--text-muted); }
  .acct-ext { font-size: 11px; color: var(--text-muted); }
  .acct-kbd, .acct-sc kbd { font: 600 11px/1 inherit; font-family: inherit; min-width: 22px; height: 22px; padding: 0 7px; display: inline-flex; align-items: center; justify-content: center; border-radius: 6px; background: #fff; color: var(--text); border: 1px solid var(--border); border-bottom-width: 2px; box-shadow: none; }

  .acct-foot { padding: 6px; border-top: 1px solid var(--border); background: #FBFCFD; }
  .acct-out .acct-tile { background: var(--danger-bg); color: var(--danger); }
  .acct-out .acct-txt b { color: var(--danger); }
  .acct-out:hover, .acct-out:focus { background: var(--danger-bg); }
  .acct-out:hover .acct-tile, .acct-out:focus .acct-tile { background: #fff; color: var(--danger); box-shadow: 0 0 0 1px #F5C2C2; }

  /* ---------- help ---------- */
  .acct-help-head { display: flex; align-items: center; gap: 12px; padding: 14px 16px; background: linear-gradient(180deg, var(--primary-50), #fff); border-bottom: 1px solid var(--border); }
  .acct-help-head b, .acct-mh h5 { display: block; font-size: 14.5px; font-weight: 800; margin: 0; color: var(--text); }
  .acct-help-head small, .acct-mh small { color: var(--text-muted); font-size: 12px; }
  .acct-help-ic { width: 38px; height: 38px; border-radius: 11px; background: var(--primary); color: #fff; display: inline-flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0; }

  /* ---------- shortcuts modal ---------- */
  .acct-modal .modal-dialog { max-width: 440px; }
  .acct-modal .modal-content { border: 0; border-radius: 16px; overflow: hidden; box-shadow: var(--shadow-lg); }
  .acct-mh { display: flex; align-items: center; gap: 12px; padding: 16px 16px 14px 18px; background: linear-gradient(180deg, var(--primary-50), #fff); border-bottom: 1px solid var(--border); }
  .acct-mh > div { flex: 1; min-width: 0; }
  .acct-x { width: 32px; height: 32px; border: 0; border-radius: 9px; background: transparent; color: var(--text-muted); display: inline-flex; align-items: center; justify-content: center; outline: 0; }
  .acct-x:hover { background: var(--bg); color: var(--text); }
  .acct-x:focus-visible { box-shadow: 0 0 0 3px rgba(var(--primary-rgb), .3); }
  .acct-mb { padding: 6px 18px 16px; max-height: 70vh; overflow-y: auto; }
  .acct-sc-group { margin-top: 14px; padding-bottom: 6px; font-size: 11px; font-weight: 800; letter-spacing: .07em; text-transform: uppercase; color: var(--text-muted); }
  .acct-sc { display: flex; align-items: center; justify-content: space-between; gap: 14px; padding: 8px 0; font-size: 13.5px; color: var(--text); border-bottom: 1px solid #EEF1F5; }
  .acct-sc:last-child { border-bottom: 0; }
  .acct-sc .keys { display: inline-flex; gap: 4px; flex-shrink: 0; }

  @media (prefers-reduced-motion: reduce) { .acct-menu.show { animation: none; } .acct-chev, .acct-item, .acct-tile { transition: none; } }
    </style>

<script>
(function () {
  "use strict";
  var UID = @json($sbUser->id);
  var LOGOUT_URL = @json(route('admin.logout'));
  var STORE = "lf.sidebar.v1." + UID, SCROLL_KEY = "lf.sidebar.scroll";

  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var esc = function (s) { return String(s == null ? "" : s).replace(/[&<>"']/g, function (c) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]; }); };

  var side = $("#sidebar"), scroller = $("#sbScroll"), wrap = $("#sbNavWrap"), search = $("#sbSearch"), searchBox = $("#sbSearchBox");
  var pinnedSec = $("#sbPinned"), pinnedList = $("#sbPinnedList"), hint = $("#sbHint"), live = $("#sbLive"), tip = $("#sbTip");
  var isDesktop = function () { return window.innerWidth >= 992; };

  /* ---------------- state ---------------- */
  var st = (function () {
    try {
      var o = JSON.parse(localStorage.getItem(STORE) || "{}");
      return { pins: Array.isArray(o.pins) ? o.pins : [], closed: Array.isArray(o.closed) ? o.closed : [], rail: !!o.rail, hint: o.hint !== false };
    } catch (e) { return { pins: [], closed: [], rail: false, hint: true }; }
  })();
  function save() { try { localStorage.setItem(STORE, JSON.stringify(st)); } catch (e) { /* ignore */ } }
  function announce(msg) { live.textContent = ""; setTimeout(function () { live.textContent = msg; }, 30); }

  /* ---------------- items ---------------- */
  var items = {}, order = [];
  $$(".sb-group .sb-item").forEach(function (el) {
    var a = $(".sb-link", el), g = el.closest(".sb-group");
    items[el.dataset.key] = { key: el.dataset.key, label: el.dataset.label, kw: el.dataset.kw || "", icon: el.dataset.icon, exact: !!el.dataset.exact,
      href: a.href, path: new URL(a.href, location.href).pathname.replace(/\/+$/, "") || "/", group: g.dataset.glabel, groupEl: g, el: el };
    order.push(el.dataset.key);
  });
  st.pins = st.pins.filter(function (k, i, a) { return items[k] && a.indexOf(k) === i; });

  /* ---------------- active page ---------------- */
  var activeKey = null;
  function markActive() {
    var path = location.pathname.replace(/\/+$/, "") || "/", best = 0;
    activeKey = null;
    order.forEach(function (k) {
      var it = items[k], p = it.path, score = 0;
      if (it.exact) score = path === p ? 1000 : 0;
      else if (path === p || path.indexOf(p + "/") === 0) score = p.length;
      if (score > best) { best = score; activeKey = k; }
    });
    $$(".sb-link").forEach(function (a) {
      var on = !!activeKey && a.closest(".sb-item").dataset.key === activeKey;
      a.classList.toggle("active", on);
      if (on) a.setAttribute("aria-current", "page"); else a.removeAttribute("aria-current");
    });
  }

  /* ---------------- badges ---------------- */
  var badges = {};
  function paintBadges() {
    $$(".sb-item").forEach(function (el) {
      var b = $(".sb-badge", el), d = badges[el.dataset.key];
      if (!b) return;
      if (d && d.n > 0) { b.hidden = false; b.textContent = d.n > 99 ? "99+" : String(d.n); b.className = "sb-badge" + (d.tone ? " " + d.tone : ""); }
      else { b.hidden = true; b.textContent = ""; }
    });
  }
  function setBadge(key, n, tone) { badges[key] = { n: parseInt(n, 10) || 0, tone: tone || "" }; paintBadges(); }
  // Mirror the counters the topbar bells already maintain (reminders + tasks).
  function mirror(id, key) {
    var el = document.getElementById(id);
    if (!el) return;
    var read = function () {
      var t = (el.textContent || "").trim(), hidden = getComputedStyle(el).display === "none";
      var n = parseInt(t, 10);
      setBadge(key, hidden || !t ? 0 : (isNaN(n) ? 1 : n), "danger");
    };
    new MutationObserver(read).observe(el, { childList: true, characterData: true, subtree: true, attributes: true, attributeFilter: ["style", "class"] });
    read();
  }

  /* ---------------- pins ---------------- */
  function renderPinned() {
    pinnedList.innerHTML = st.pins.map(function (k) {
      var it = items[k];
      return '<div class="sb-item" data-key="' + esc(k) + '" draggable="true">' +
        '<i class="bi bi-grip-vertical sb-grip" aria-hidden="true"></i>' +
        '<a class="sb-link" href="' + esc(it.href) + '" data-tip="' + esc(it.label) + '"><i class="bi bi-' + esc(it.icon) + '" aria-hidden="true"></i><span class="sb-label">' + esc(it.label) + '</span><span class="sb-badge" hidden></span></a>' +
        '<button type="button" class="sb-pin" aria-pressed="true" aria-label="Unpin ' + esc(it.label) + '" title="Unpin"><i class="bi bi-pin-angle-fill" aria-hidden="true"></i></button></div>';
    }).join("");
    var showHint = st.hint && !st.pins.length;
    hint.hidden = !showHint;
    pinnedSec.hidden = !(st.pins.length || showHint);
    $("#sbPinCount").textContent = st.pins.length ? String(st.pins.length) : "";
    order.forEach(function (k) {
      var b = $(".sb-pin", items[k].el), on = st.pins.indexOf(k) >= 0;
      b.setAttribute("aria-pressed", on ? "true" : "false");
      b.setAttribute("aria-label", (on ? "Unpin " : "Pin ") + items[k].label);
      b.title = on ? "Unpin" : "Pin to top";
      b.innerHTML = '<i class="bi bi-pin-angle' + (on ? "-fill" : "") + '" aria-hidden="true"></i>';
    });
    markActive(); paintBadges(); updateFades();
  }
  function togglePin(key) {
    var i = st.pins.indexOf(key);
    if (i >= 0) { st.pins.splice(i, 1); announce(items[key].label + " unpinned"); }
    else { st.pins.push(key); st.hint = false; announce(items[key].label + " pinned"); }
    save(); renderPinned();
  }
  function movePin(key, targetKey, before) {
    var a = st.pins.filter(function (k) { return k !== key; });
    var at = a.indexOf(targetKey);
    if (at < 0) return;
    a.splice(before ? at : at + 1, 0, key);
    st.pins = a; save(); renderPinned();
  }

  /* drag & drop reorder (pinned list) */
  var dragKey = null;
  function clearMarks() { $$(".drop-before,.drop-after,.dragging", pinnedList).forEach(function (e) { e.classList.remove("drop-before", "drop-after", "dragging"); }); }
  pinnedList.addEventListener("dragstart", function (e) {
    var it = e.target.closest && e.target.closest(".sb-item");
    if (!it || document.body.classList.contains("sb-rail")) { e.preventDefault(); return; }
    dragKey = it.dataset.key;
    e.dataTransfer.effectAllowed = "move";
    try { e.dataTransfer.setData("text/plain", dragKey); } catch (er) { /* ignore */ }
    setTimeout(function () { it.classList.add("dragging"); }, 0);
  });
  pinnedList.addEventListener("dragover", function (e) {
    if (!dragKey) return;
    e.preventDefault();
    var it = e.target.closest(".sb-item");
    $$(".drop-before,.drop-after", pinnedList).forEach(function (x) { x.classList.remove("drop-before", "drop-after"); });
    if (!it || it.dataset.key === dragKey) return;
    var r = it.getBoundingClientRect();
    it.classList.add(e.clientY < r.top + r.height / 2 ? "drop-before" : "drop-after");
  });
  pinnedList.addEventListener("drop", function (e) {
    if (!dragKey) return;
    e.preventDefault();
    var it = e.target.closest(".sb-item"), k = dragKey;
    dragKey = null;
    if (!it || it.dataset.key === k) { clearMarks(); return; }
    var r = it.getBoundingClientRect();
    movePin(k, it.dataset.key, e.clientY < r.top + r.height / 2);
  });
  pinnedList.addEventListener("dragend", function () { dragKey = null; clearMarks(); });
  // keyboard reorder: Alt + ↑ / ↓ on a pinned link
  pinnedList.addEventListener("keydown", function (e) {
    if (!e.altKey || (e.key !== "ArrowUp" && e.key !== "ArrowDown")) return;
    var it = e.target.closest(".sb-item");
    if (!it) return;
    e.preventDefault();
    var k = it.dataset.key, i = st.pins.indexOf(k), j = e.key === "ArrowUp" ? i - 1 : i + 1;
    if (j < 0 || j >= st.pins.length) return;
    movePin(k, st.pins[j], e.key === "ArrowUp");
    var again = $('.sb-item[data-key="' + k + '"] .sb-link', pinnedList);
    if (again) again.focus();
    announce(items[k].label + " moved to position " + (j + 1));
  });

  scroller.addEventListener("click", function (e) {
    var pin = e.target.closest(".sb-pin");
    if (pin) { e.preventDefault(); togglePin(pin.closest(".sb-item").dataset.key); return; }
    var head = e.target.closest("[data-toggle]");
    if (head && !side.classList.contains("sb-searching")) { toggleGroup(head.dataset.toggle); return; }
    if (e.target.closest(".sb-link")) { rememberScroll(); if (!isDesktop()) closeMobile(); }
  });
  $("#sbHintClose").addEventListener("click", function () { st.hint = false; save(); renderPinned(); });

  /* ---------------- groups ---------------- */
  function applyGroups() {
    $$(".sb-group[data-group]").forEach(function (g) {
      var key = g.dataset.group, btn = $("[data-toggle]", g);
      if (!btn) return;
      var hasActive = !!activeKey && items[activeKey].groupEl === g;
      var closed = st.closed.indexOf(key) >= 0 && !hasActive;
      g.classList.toggle("closed", closed);
      btn.setAttribute("aria-expanded", closed ? "false" : "true");
    });
    updateFades();
  }
  function toggleGroup(key) {
    var i = st.closed.indexOf(key);
    if (i >= 0) st.closed.splice(i, 1); else st.closed.push(key);
    save(); applyGroups();
    setTimeout(updateFades, 230);
  }

  /* ---------------- search ---------------- */
  var kbIndex = -1, kbLinks = [];
  function highlight(label, tokens) {
    var low = label.toLowerCase(), mask = new Array(label.length), any = false;
    tokens.forEach(function (t) { var at = low.indexOf(t); if (at >= 0) { any = true; for (var i = at; i < at + t.length; i++) mask[i] = true; } });
    if (!any) return esc(label);
    var out = "", open = false;
    for (var i = 0; i < label.length; i++) {
      if (mask[i] && !open) { out += "<mark>"; open = true; }
      if (!mask[i] && open) { out += "</mark>"; open = false; }
      out += esc(label[i]);
    }
    return out + (open ? "</mark>" : "");
  }
  function setKb(i) {
    $$(".sb-link.kb").forEach(function (a) { a.classList.remove("kb"); });
    kbIndex = i;
    var a = kbLinks[i];
    if (a) { a.classList.add("kb"); keepVisible(a); }
  }
  function applySearch() {
    var q = search.value.trim().toLowerCase(), tokens = q ? q.split(/\s+/) : [];
    side.classList.toggle("sb-searching", !!q);
    searchBox.classList.toggle("has-q", !!q);
    var shown = 0;
    order.forEach(function (k) {
      var it = items[k], hay = (it.label + " " + it.kw + " " + it.group).toLowerCase();
      var hit = !tokens.length || tokens.every(function (t) { return hay.indexOf(t) >= 0; });
      it.el.hidden = !hit;
      $(".sb-label", it.el).innerHTML = tokens.length ? highlight(it.label, tokens) : esc(it.label);
      if (hit) shown++;
    });
    $$(".sb-group").forEach(function (g) { g.hidden = !$(".sb-item:not([hidden])", g); });
    side.classList.toggle("sb-noresult", !!q && shown === 0);
    kbLinks = q ? order.filter(function (k) { return !items[k].el.hidden; }).map(function (k) { return $(".sb-link", items[k].el); }) : [];
    setKb(kbLinks.length ? 0 : -1);
    scroller.scrollTop = 0;
    updateFades();
  }
  search.addEventListener("input", applySearch);
  search.addEventListener("keydown", function (e) {
    if (e.key === "ArrowDown" || e.key === "ArrowUp") {
      if (!kbLinks.length) return;
      e.preventDefault();
      setKb((kbIndex + (e.key === "ArrowDown" ? 1 : -1) + kbLinks.length) % kbLinks.length);
    } else if (e.key === "Enter") {
      if (kbLinks[kbIndex]) { e.preventDefault(); rememberScroll(); location.href = kbLinks[kbIndex].href; }
    } else if (e.key === "Escape") {
      e.stopPropagation();
      if (search.value) { search.value = ""; applySearch(); } else search.blur();
    }
  });
  $("#sbClear").addEventListener("click", function () { search.value = ""; applySearch(); search.focus(); });

  function focusSearch() {
    if (isDesktop() && document.body.classList.contains("sb-rail")) setRail(false);
    if (!isDesktop()) openMobile();
    search.focus(); search.select();
  }
  $("#sbSearchRail").addEventListener("click", focusSearch);
  document.addEventListener("keydown", function (e) {
    var tag = ((document.activeElement || {}).tagName || "").toLowerCase();
    var typing = tag === "input" || tag === "textarea" || tag === "select" || (document.activeElement && document.activeElement.isContentEditable);
    if ((e.ctrlKey || e.metaKey) && !e.altKey && !e.shiftKey && (e.key === "k" || e.key === "K")) { e.preventDefault(); focusSearch(); return; }
    if (e.key === "[" && !typing && !e.ctrlKey && !e.metaKey && !e.altKey && isDesktop() && !document.querySelector(".modal.show, .offcanvas.show")) { e.preventDefault(); setRail(!st.rail); }
    if (e.key === "Escape" && side.classList.contains("show")) closeMobile();
  });

  /* ---------------- rail (collapsed) ---------------- */
  var railBtn = $("#sbRail");
  function setRail(on) {
    st.rail = !!on; save();
    document.body.classList.toggle("sb-rail", st.rail);
    railBtn.setAttribute("aria-pressed", st.rail ? "true" : "false");
    railBtn.setAttribute("aria-label", st.rail ? "Expand sidebar" : "Collapse sidebar");
    railBtn.dataset.tip = st.rail ? "Expand sidebar ( [ )" : "Collapse sidebar ( [ )";
    railBtn.innerHTML = '<i class="bi bi-chevron-double-' + (st.rail ? "right" : "left") + '"></i>';
    hideTip();
    setTimeout(updateFades, 230);
  }
  railBtn.addEventListener("click", function () { setRail(!st.rail); });

  /* tooltips while in rail mode */
  function showTip(el) {
    if (!(document.body.classList.contains("sb-rail") && isDesktop())) return;
    var t = el.getAttribute("data-tip");
    if (!t) return;
    tip.textContent = t;
    var r = el.getBoundingClientRect();
    tip.style.left = (r.right + 10) + "px";
    tip.style.top = (r.top + r.height / 2 - tip.offsetHeight / 2) + "px";
    tip.classList.add("show");
  }
  function hideTip() { tip.classList.remove("show"); }
  side.addEventListener("mouseover", function (e) { var el = e.target.closest("[data-tip]"); if (el) showTip(el); else hideTip(); });
  side.addEventListener("mouseleave", hideTip);
  side.addEventListener("focusin", function (e) { var el = e.target.closest("[data-tip]"); if (el) showTip(el); });
  side.addEventListener("focusout", hideTip);
  scroller.addEventListener("scroll", hideTip, { passive: true });

  /* ---------------- scroll: fades, memory, reveal ---------------- */
  var raf = 0;
  function updateFades() {
    cancelAnimationFrame(raf);
    raf = requestAnimationFrame(function () {
      wrap.classList.toggle("can-up", scroller.scrollTop > 2);
      wrap.classList.toggle("can-down", scroller.scrollTop + scroller.clientHeight < scroller.scrollHeight - 2);
    });
  }
  function rememberScroll() { try { sessionStorage.setItem(SCROLL_KEY, String(scroller.scrollTop)); } catch (e) { /* ignore */ } }
  var saveT;
  scroller.addEventListener("scroll", function () { updateFades(); clearTimeout(saveT); saveT = setTimeout(rememberScroll, 120); }, { passive: true });
  window.addEventListener("pagehide", rememberScroll);
  window.addEventListener("resize", updateFades);
  if (window.ResizeObserver) new ResizeObserver(updateFades).observe(scroller);

  function keepVisible(a) {
    var r = a.getBoundingClientRect(), s = scroller.getBoundingClientRect();
    if (r.top < s.top + 26) scroller.scrollTop -= (s.top + 26 - r.top);
    else if (r.bottom > s.bottom - 26) scroller.scrollTop += (r.bottom - s.bottom + 26);
  }
  function restoreScroll() {
    var y = 0;
    try { y = parseFloat(sessionStorage.getItem(SCROLL_KEY)) || 0; } catch (e) { /* ignore */ }
    scroller.scrollTop = y;
    var a = $(".sb-group .sb-link.active");
    if (a) keepVisible(a);
  }

  /* ---------------- mobile drawer ---------------- */
  var backdrop = $("#sidebarBackdrop"), lastFocus = null;
  function openMobile() { lastFocus = document.activeElement; side.classList.add("show"); if (backdrop) backdrop.classList.add("show"); document.body.classList.add("sb-lock"); }
  function closeMobile() {
    side.classList.remove("show"); if (backdrop) backdrop.classList.remove("show"); document.body.classList.remove("sb-lock");
    if (lastFocus && lastFocus.focus && lastFocus.id === "hamburgerBtn") lastFocus.focus();
  }
  // Capture phase: take over the hamburger / backdrop from any older sidebar script on the page.
  document.addEventListener("click", function (e) {
    if (e.target.closest("#hamburgerBtn")) { e.stopImmediatePropagation(); e.preventDefault(); side.classList.contains("show") ? closeMobile() : openMobile(); return; }
    if (e.target.closest("#sidebarBackdrop")) { e.stopImmediatePropagation(); closeMobile(); }
  }, true);
  window.addEventListener("resize", function () { if (isDesktop() && side.classList.contains("show")) closeMobile(); });
  var tx = null;
  side.addEventListener("touchstart", function (e) { tx = e.touches[0].clientX; }, { passive: true });
  side.addEventListener("touchmove", function (e) { if (tx !== null && e.touches[0].clientX - tx < -70) { tx = null; closeMobile(); } }, { passive: true });

  /* ---------------- sign out ---------------- */
  $("#sbLogout").addEventListener("click", function () {
    var f = document.getElementById("logoutForm");
    if (f) f.submit(); else location.href = LOGOUT_URL;
  });

  /* ---------------- boot ---------------- */
  markActive();
  applyGroups();
  renderPinned();
  setRail(st.rail);
  restoreScroll();
  updateFades();
  var wired = false;
  function wire() {
    if (wired) return;
    wired = true;
    // Badges come from the notification center (public/assets/js/lf-notifications.js).
    window.addEventListener("lf:notif-counts", function (e) { setBadge("reminders", e.detail.reminders, "danger"); setBadge("tasks", e.detail.tasks, "danger"); });
    if (window.LFNotifications) { var c = window.LFNotifications.counts(); setBadge("reminders", c.reminders, "danger"); setBadge("tasks", c.tasks, "danger"); }
    requestAnimationFrame(function () { document.body.classList.add("sb-ready"); });
  }
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", wire); else wire();

  // Small public API, e.g.  LeadFlowSidebar.setBadge('leads', 5)
  window.LeadFlowSidebar = {
    setBadge: setBadge,
    pin: function (k) { if (items[k] && st.pins.indexOf(k) < 0) togglePin(k); },
    unpin: function (k) { if (st.pins.indexOf(k) >= 0) togglePin(k); },
    isPinned: function (k) { return st.pins.indexOf(k) >= 0; },
  };
})();


</script>