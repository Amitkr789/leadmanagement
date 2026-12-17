@extends('layouts.app')
@section('title', 'Integrations | LeadFrost')

@section('content')
@php
    // Where the "Upgrade" button goes when the plan does not include the module.
    $igUser = auth('admin')->user();
$igBoot = array_merge((array) ($boot ?? []), [
    'catalog'    => \App\Support\IntegrationCatalog::for($igUser?->tenant),
    'categories' => \App\Support\IntegrationCatalog::categories(),
    'upgradeUrl' => $igUser?->isSuperAdmin() ? url('admin/plan') : null,
]);
    $upgradeUrl = url('admin/billing');
@endphp

<style>
  /* ==========================================================================
     Integrations hub (.ig-*) — uses the tokens from assets/css/style.css
     ========================================================================== */
  .ig-wrap { max-width: 1180px; }
  .ig-head { display: flex; align-items: flex-end; gap: 14px; flex-wrap: wrap; margin-bottom: 14px; }
  .ig-head .grow { flex: 1; min-width: 220px; }
  .ig-head h1 { font-size: 24px; margin: 0; display: flex; align-items: center; gap: 10px; }
  .ig-head h1 .cnt { font-size: 12.5px; font-weight: 700; color: var(--success); background: var(--success-bg); border-radius: 999px; padding: 4px 11px; letter-spacing: 0; }
  .ig-head p { margin: 4px 0 0; color: var(--text-muted); font-size: 13.5px; }
  .ig-search { position: relative; width: 300px; max-width: 100%; }
  .ig-search i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-muted); pointer-events: none; }
  .ig-search input.form-control, #igSearch.form-control { padding-left: 38px !important; }

  .ig-tabs { display: flex; gap: 4px; border-bottom: 1px solid var(--border); margin-bottom: 18px; overflow-x: auto; scrollbar-width: none; }
  .ig-tab { border: 0; background: transparent; padding: 10px 14px; font-size: 13.5px; font-weight: 600; color: var(--text-muted); white-space: nowrap; border-bottom: 2px solid transparent; margin-bottom: -1px; display: inline-flex; align-items: center; gap: 8px; }
  .ig-tab:hover { color: var(--text); }
  .ig-tab.active { color: var(--primary); border-bottom-color: var(--primary); }
  .ig-tab .n { font-size: 11px; font-weight: 700; background: #EEF0F7; color: var(--text-muted); border-radius: 999px; padding: 2px 8px; }
  .ig-tab.active .n { background: var(--primary-50); color: var(--primary); }
  .ig-tab .n.ok { background: var(--success-bg); color: var(--success); }
  .ig-tab .n.bad { background: var(--danger-bg); color: var(--danger); }

  .ig-cats { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 18px; }
  .ig-cat { border: 1px solid var(--border); background: var(--card-bg); border-radius: 999px; padding: 7px 14px; font-size: 13px; font-weight: 600; color: var(--text); display: inline-flex; align-items: center; gap: 7px; transition: all .12s; }
  .ig-cat:hover { background: var(--primary-50); border-color: var(--primary-100); }
  .ig-cat.active { background: var(--primary); border-color: var(--primary); color: #fff; }
  .ig-sec { font-size: 11.5px; font-weight: 800; letter-spacing: .07em; text-transform: uppercase; color: var(--text-muted); margin: 6px 0 12px; display: flex; align-items: center; gap: 8px; }
  .ig-sec::after { content: ""; flex: 1; height: 1px; background: var(--border); }

  /* ---- app cards ---- */
  .ig-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(270px, 1fr)); gap: 14px; margin-bottom: 26px; }
  .ig-card { position: relative; display: flex; flex-direction: column; gap: 12px; background: var(--card-bg); border: 1px solid var(--border); border-radius: 14px; padding: 18px; text-align: left; transition: border-color .12s, box-shadow .12s, transform .12s; }
  .ig-card.live { cursor: pointer; }
  .ig-card.live:hover { border-color: var(--primary-100); box-shadow: 0 10px 26px rgba(20, 23, 45, .09); transform: translateY(-2px); }
  .ig-card.soon { opacity: .72; }
  .ig-card.locked { opacity: .85; background: #FBFBFD; }
  .ig-card.locked .ig-tile { filter: grayscale(.6); }
  .ig-tile { width: 46px; height: 46px; border-radius: 12px; display: inline-flex; align-items: center; justify-content: center; font-size: 21px; flex-shrink: 0; }
  .ig-card .top { display: flex; align-items: center; gap: 12px; }
  .ig-card h3 { font-size: 15px; font-weight: 700; margin: 0; }
  .ig-card .by { font-size: 12px; color: var(--text-muted); }
  .ig-card p { margin: 0; font-size: 13px; color: var(--text-muted); flex: 1; }
  .ig-card .foot { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
  .ig-btn { display: inline-flex; align-items: center; gap: 7px; border: 1px solid var(--border); background: #fff; color: var(--text); border-radius: 9px; padding: 7px 14px; font-size: 13px; font-weight: 700; transition: all .12s; white-space: nowrap; }
  .ig-btn:hover { background: var(--primary-50); border-color: var(--primary-100); color: var(--primary); }
  .ig-btn.pri { background: var(--primary); border-color: var(--primary); color: #fff; }
  .ig-btn.pri:hover { filter: brightness(1.1); color: #fff; }
  .ig-btn.dng { color: var(--danger); }
  .ig-btn.dng:hover { background: var(--danger-bg); border-color: #F5B5B5; color: var(--danger); }
  .ig-btn:disabled { opacity: .6; cursor: default; }
  .ig-pill { display: inline-flex; align-items: center; gap: 6px; font-size: 11.5px; font-weight: 700; border-radius: 999px; padding: 4px 10px; background: #EEF1F6; color: #6B7280; white-space: nowrap; }
  .ig-pill .dot { width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
  .ig-pill.ok { background: var(--success-bg); color: var(--success); }
  .ig-pill.bad { background: var(--danger-bg); color: var(--danger); }
  .ig-pill.pri { background: var(--primary-50); color: var(--primary); }
  .ig-pill.warn { background: var(--warning-bg); color: var(--warning); }

  /* ---- connected list ---- */
  .ig-list { display: flex; flex-direction: column; gap: 10px; }
  .ig-row { display: flex; align-items: center; gap: 14px; background: var(--card-bg); border: 1px solid var(--border); border-radius: 14px; padding: 14px 16px; cursor: pointer; text-align: left; width: 100%; transition: border-color .12s, box-shadow .12s; }
  .ig-row:hover { border-color: var(--primary-100); box-shadow: 0 6px 18px rgba(20, 23, 45, .07); }
  .ig-row .main { flex: 1; min-width: 0; }
  .ig-row .main b { display: block; font-size: 14.5px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .ig-row .main small { display: block; color: var(--text-muted); font-size: 12.5px; margin-top: 2px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .ig-row .pills { display: flex; gap: 6px; flex-wrap: wrap; justify-content: flex-end; }
  .ig-row .stat { text-align: right; min-width: 74px; }
  .ig-row .stat b { display: block; font-size: 15px; }
  .ig-row .stat small { color: var(--text-muted); font-size: 11.5px; }
  .ig-row .chev { color: #B3B8D0; }

  .ig-empty { display: flex; flex-direction: column; align-items: center; text-align: center; gap: 6px; padding: 52px 24px; background: var(--card-bg); border: 1px dashed var(--border); border-radius: 16px; }
  .ig-empty .ic { width: 64px; height: 64px; border-radius: 50%; background: var(--primary-50); color: var(--primary); display: inline-flex; align-items: center; justify-content: center; font-size: 28px; margin-bottom: 8px; }
  .ig-empty b { font-size: 16px; }
  .ig-empty p { margin: 0 0 12px; color: var(--text-muted); font-size: 13.5px; max-width: 380px; }

  /* ---- drawer ---- */
  #igDrawer { --bs-offcanvas-width: 500px; }
  #igDrawer .offcanvas-header { padding: 18px 20px 14px; border-bottom: 1px solid var(--border); align-items: flex-start; gap: 12px; }
  #igDrawer .offcanvas-body { padding: 0; display: flex; flex-direction: column; }
  .ig-dbody { padding: 18px 20px; flex: 1; overflow-y: auto; }
  .ig-dfoot { padding: 14px 20px; border-top: 1px solid var(--border); background: #FAFBFE; display: flex; gap: 8px; justify-content: flex-end; flex-wrap: wrap; }
  .ig-dh { display: flex; align-items: center; gap: 12px; min-width: 0; flex: 1; }
  .ig-dh h2 { font-size: 17px; font-weight: 800; margin: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .ig-dh small { color: var(--text-muted); font-size: 12.5px; display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .ig-f { margin-bottom: 14px; }
  .ig-f label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 5px; }
  .ig-f .hint { font-size: 12px; color: var(--text-muted); margin-top: 4px; }
  .ig-pw { position: relative; }
  .ig-pw input { padding-right: 44px; }
  .ig-pw button { position: absolute; right: 6px; top: 50%; transform: translateY(-50%); border: 0; background: transparent; width: 32px; height: 32px; border-radius: 8px; color: var(--text-muted); }
  .ig-pw button:hover { background: #EEF0F8; color: var(--text); }
  .ig-steps { background: var(--primary-50); border: 1px solid var(--primary-100); border-radius: 12px; padding: 12px 14px; margin-bottom: 16px; font-size: 13px; }
  .ig-steps b { display: flex; align-items: center; gap: 7px; margin-bottom: 6px; color: var(--primary); }
  .ig-steps ol { margin: 0 0 8px; padding-left: 20px; }
  .ig-steps li { margin-bottom: 3px; }
  .ig-steps a { font-weight: 700; color: var(--primary); text-decoration: none; display: inline-flex; gap: 6px; align-items: center; }
  .ig-adv summary { font-size: 13px; font-weight: 700; color: var(--primary); cursor: pointer; margin-bottom: 10px; list-style: none; display: flex; align-items: center; gap: 6px; }
  .ig-adv summary::-webkit-details-marker { display: none; }
  .ig-adv[open] summary .bi { transform: rotate(90deg); }
  .ig-adv summary .bi { transition: transform .15s; }
  .ig-switch { display: flex; align-items: flex-start; gap: 12px; padding: 12px 14px; border: 1px solid var(--border); border-radius: 12px; margin-bottom: 10px; }
  .ig-switch .form-check-input { margin-top: 3px; flex-shrink: 0; }
  .ig-switch b { display: block; font-size: 13.5px; }
  .ig-switch small { color: var(--text-muted); font-size: 12.5px; }
  .ig-alert { display: none; gap: 9px; align-items: flex-start; border-radius: 12px; padding: 11px 13px; font-size: 13px; font-weight: 500; margin-bottom: 14px; background: var(--danger-bg); color: #9B1C1C; }
  .ig-alert.on { display: flex; }
  .ig-alert.ok { background: var(--success-bg); color: #166534; }
  .ig-alert i { margin-top: 2px; }
  .ig-secure { display: flex; gap: 9px; color: var(--text-muted); font-size: 12.5px; margin-top: 4px; }
  .ig-dtabs { display: flex; gap: 2px; border-bottom: 1px solid var(--border); padding: 0 12px; }
  .ig-dtabs button { border: 0; background: transparent; padding: 11px 12px; font-size: 13px; font-weight: 600; color: var(--text-muted); border-bottom: 2px solid transparent; margin-bottom: -1px; }
  .ig-dtabs button.active { color: var(--primary); border-bottom-color: var(--primary); }
  .ig-stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin-bottom: 16px; }
  .ig-stat { border: 1px solid var(--border); border-radius: 12px; padding: 10px 12px; background: #FAFBFE; }
  .ig-stat small { display: block; color: var(--text-muted); font-size: 11.5px; font-weight: 600; }
  .ig-stat b { font-size: 15px; }
  .ig-actions { display: flex; gap: 8px; flex-wrap: wrap; margin: 14px 0 18px; }
  .ig-danger { border: 1px solid #F5B5B5; border-radius: 12px; padding: 12px 14px; display: flex; align-items: center; gap: 12px; justify-content: space-between; flex-wrap: wrap; margin-top: 18px; }
  .ig-danger b { display: block; font-size: 13.5px; }
  .ig-danger small { color: var(--text-muted); font-size: 12.5px; }
  .ig-mail { display: flex; align-items: flex-start; gap: 10px; padding: 11px 0; border-bottom: 1px solid #F0F1F6; }
  .ig-mail .ic { width: 32px; height: 32px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; font-size: 14px; background: var(--success-bg); color: var(--success); }
  .ig-mail.failed .ic { background: var(--danger-bg); color: var(--danger); }
  .ig-mail b { display: block; font-size: 13.5px; }
  .ig-mail small { color: var(--text-muted); font-size: 12px; display: block; }
  .ig-spin { display: inline-block; width: 14px; height: 14px; border: 2px solid rgba(255, 255, 255, .5); border-top-color: #fff; border-radius: 50%; animation: igSpin .7s linear infinite; vertical-align: -2px; }
  .ig-spin.dark { border-color: #D9DCEB; border-top-color: var(--primary); }
  @keyframes igSpin { to { transform: rotate(360deg); } }
  .ig-toast { position: fixed; z-index: 2000; left: 50%; bottom: 26px; transform: translateX(-50%); background: #1E2233; color: #fff; border-radius: 12px; padding: 11px 16px; font-weight: 600; font-size: 13.5px; display: flex; align-items: center; gap: 10px; box-shadow: 0 12px 30px rgba(20, 23, 45, .3); max-width: min(92vw, 460px); }
  .ig-toast.ok i { color: #4ADE80; } .ig-toast.err i { color: #F87171; }

  /* ---- locked (plan does not include the module) ---- */
  .ig-lock { position: relative; overflow: hidden; border: 1px solid var(--border); border-radius: 18px; background: var(--card-bg); }
  .ig-lock .hero { display: grid; grid-template-columns: 1.1fr .9fr; gap: 28px; padding: 40px; align-items: center; }
  .ig-lock .badge-lock { display: inline-flex; align-items: center; gap: 7px; background: var(--warning-bg); color: var(--warning); font-weight: 800; font-size: 12px; border-radius: 999px; padding: 5px 12px; margin-bottom: 14px; }
  .ig-lock h2 { font-size: 26px; font-weight: 800; margin: 0 0 8px; }
  .ig-lock p { color: var(--text-muted); font-size: 14.5px; max-width: 480px; }
  .ig-lock ul { list-style: none; padding: 0; margin: 18px 0 24px; display: grid; gap: 9px; }
  .ig-lock li { display: flex; gap: 10px; align-items: flex-start; font-size: 14px; }
  .ig-lock li i { color: var(--success); margin-top: 2px; }
  .ig-lock .peek { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; filter: blur(2.5px); opacity: .75; pointer-events: none; user-select: none; }
  .ig-lock .peek .ig-card { padding: 14px; }
  .ig-lock .veil { position: absolute; right: 40px; top: 50%; transform: translateY(-50%); width: 64px; height: 64px; border-radius: 50%; background: #fff; box-shadow: var(--shadow-lg); display: none; }
  @media (max-width: 860px) { .ig-lock .hero { grid-template-columns: 1fr; padding: 26px 20px; } .ig-lock .peek { display: none; } }
  @media (max-width: 576px) {
    #igDrawer { --bs-offcanvas-width: 100vw; }
    .ig-row { flex-wrap: wrap; } .ig-row .pills { justify-content: flex-start; width: 100%; order: 3; } .ig-row .stat { display: none; }
    .ig-stats { grid-template-columns: 1fr 1fr 1fr; gap: 6px; } .ig-stat { padding: 8px; }
  }
</style>

<div class="page-content">
<div class="ig-wrap" id="igWrap">

  <div class="ig-head">
    <div class="grow">
      <h1>Integrations @if ($enabled)<span class="cnt d-none" id="igCount">0 connected</span>@endif</h1>
      <p>Connect your own email accounts and send mail to leads straight from LeadFlow.</p>
    </div>
    @if ($enabled)
    <div class="ig-search"><i class="bi bi-search"></i><input type="search" class="form-control" id="igSearch" placeholder="Search apps or accounts…" autocomplete="off" aria-label="Search integrations"></div>
    @endif
  </div>

@if (! $enabled)
  {{-- ================= locked: plan does not include the module ================= --}}
  <div class="ig-lock">
    <div class="hero">
      <div>
        <span class="badge-lock"><i class="bi bi-lock-fill"></i>Not included in your plan</span>
        <h2>Send email from your own inbox, inside the CRM</h2>
        <p>The Email module is not part of your current plan. Upgrade to a plan that includes it and your team can connect their mailboxes and email leads without leaving LeadFlow.</p>
        <ul>
          <li><i class="bi bi-check-circle-fill"></i><span>Connect Gmail, Yahoo, Outlook, Zoho or any SMTP mailbox with your own credentials</span></li>
          <li><i class="bi bi-check-circle-fill"></i><span>Compose from any page in a draggable Gmail-style window</span></li>
          <li><i class="bi bi-check-circle-fill"></i><span>Every sent email is logged against the lead, contact or deal</span></li>
          <li><i class="bi bi-check-circle-fill"></i><span>Passwords are encrypted and never shown again</span></li>
        </ul>
        <div class="d-flex gap-2 flex-wrap">
          <a class="ig-btn pri" href="{{ $upgradeUrl }}"><i class="bi bi-rocket-takeoff"></i>Upgrade plan</a>
          <a class="ig-btn" href="{{ url('admin') }}">Back to dashboard</a>
        </div>
      </div>
      <div class="peek" aria-hidden="true">
        <div class="ig-card"><div class="top"><span class="ig-tile" style="background:#FDECEA;color:#D93025"><i class="bi bi-envelope-fill"></i></span><div><h3>Gmail</h3><span class="by">Email</span></div></div><p>Send from your Gmail address.</p></div>
        <div class="ig-card"><div class="top"><span class="ig-tile" style="background:#F1E9FF;color:#6001D2"><i class="bi bi-envelope-paper-fill"></i></span><div><h3>Yahoo Mail</h3><span class="by">Email</span></div></div><p>Send from your Yahoo address.</p></div>
        <div class="ig-card"><div class="top"><span class="ig-tile" style="background:#E3F0FC;color:#0A64C8"><i class="bi bi-envelope-open-fill"></i></span><div><h3>Outlook.com</h3><span class="by">Email</span></div></div><p>Outlook and Hotmail.</p></div>
        <div class="ig-card"><div class="top"><span class="ig-tile" style="background:#EEF0F8;color:#4338CA"><i class="bi bi-hdd-network"></i></span><div><h3>Custom SMTP</h3><span class="by">Email</span></div></div><p>Any mail server.</p></div>
      </div>
    </div>
  </div>
@else
  <div class="ig-tabs" role="tablist" id="igTabs">
    <button class="ig-tab active" data-tab="browse" role="tab"><i class="bi bi-grid"></i>Browse apps</button>
    <button class="ig-tab" data-tab="connected" role="tab"><i class="bi bi-plug"></i>Connected <span class="n" id="igTabN">0</span></button>
  </div>
  <div id="igBrowse"></div>
  <div id="igConnected" class="d-none"></div>

  <div class="offcanvas offcanvas-end" tabindex="-1" id="igDrawer" aria-labelledby="igDrawerTitle">
    <div class="offcanvas-header">
      <div class="ig-dh" id="igDrawerHead"></div>
      <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body" id="igDrawerBody"></div>
  </div>

  <script>
    window.LF_INTEG = {
      csrf: @json(csrf_token()),
      routes: {
        data:     @json(route('integrations.data')),
        store:    @json(route('integrations.store')),
        base:     @json(url('admin/integrations')),
      },
      boot: @json($boot)
    };
  </script>
<script src="{{ asset('assets/js/lf-integrations.js') }}?v={{ @filemtime(public_path('assets/js/lf-integrations.js')) ?: 1 }}"></script>
@endif

</div>
</div>
@endsection