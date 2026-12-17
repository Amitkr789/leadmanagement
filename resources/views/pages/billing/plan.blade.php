@extends('layouts.app')
@section('title', 'Plan & billing | Leadfrost')

@section('content')
@php
    $pillMap = [
        'none'      => ['st-hot',       'No active plan'],
        'expired'   => ['st-hot',       'Expired'],
        'suspended' => ['st-hot',       'Suspended'],
        'trial'     => ['st-warm',      'Free trial'],
        'free'      => ['st-cold',      'Free plan'],
        'active'    => ['st-converted', 'Active'],
    ];
    [$pillCls, $pillTxt] = $pillMap[$state];

    $usable   = $tenant->isUsable();
    $endDate  = $state === 'trial' ? $tenant->trial_ends_at : ($state === 'active' ? $tenant->subscription_ends_at : null);
    $seatMax  = $plan?->max_users;
    $brMax    = $plan?->max_branches;
    $seatUsed = $tenant->seatsUsed();
    $brUsed   = $tenant->branchesUsed();
    $maxSaved = (float) ($plans->map(fn ($p) => (float) $p->yearly_savings_months)->max() ?? 0);
    $own      = $usable && $plan ? collect($plan->features ?? [])->filter(fn ($k) => isset($modules[$k]))->values() : collect();
    $startTab = in_array($state, ['none', 'expired', 'suspended'], true) ? 'plans' : 'overview';
    $pct      = fn ($used, $max) => $max ? min(100, (int) round($used / max(1, $max) * 100)) : 0;
    $meter    = fn ($used, $max) => $pct($used, $max) >= 100 ? 'full' : ($pct($used, $max) >= 80 ? 'hi' : '');
    // "Soon" / "Beta" tag next to a module name
    $tag      = fn ($k) => match ($modules[$k]['status'] ?? 'live') {
        'coming_soon' => '<em class="pl-soon">Soon</em>',
        'beta'        => '<em class="pl-soon beta">Beta</em>',
        default       => '',
    };
@endphp

<style>
  /* ==========================================================================
     Plan & billing, same design language as the Leads page (.lh-*).
     ========================================================================== */
  .page-content:has(.lh-wrap) { padding-bottom: 28px; }

  .st-hot       { --c: var(--danger);  --bg: var(--danger-bg); }
  .st-warm      { --c: var(--warning); --bg: var(--warning-bg); }
  .st-cold      { --c: var(--info);    --bg: var(--info-bg); }
  .st-converted { --c: var(--success); --bg: var(--success-bg); }
  .st-other     { --c: #6B7280;        --bg: #EEF1F6; }
  .lh-pill { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 700; line-height: 1; padding: 6px 11px; border-radius: 999px; background: var(--bg); color: var(--c); white-space: nowrap; }
  .lh-pill .dot { width: 7px; height: 7px; border-radius: 50%; background: var(--c); }

  .lh-head { display: flex; align-items: flex-end; gap: 14px; flex-wrap: wrap; margin-bottom: 14px; }
  .lh-head h1 { font-size: 24px; margin: 0; display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
  .lh-head p { margin: 4px 0 0; color: var(--text-muted); font-size: 13.5px; }
  .lh-head .grow { flex: 1; min-width: 220px; }
  .lh-seg { display: inline-flex; background: var(--card-bg); border: 1px solid var(--border); border-radius: 11px; padding: 3px; gap: 2px; }
  .lh-seg button { border: 0; background: transparent; padding: 7px 14px; border-radius: 8px; font-size: 13px; font-weight: 600; color: var(--text-muted); display: inline-flex; align-items: center; gap: 7px; }
  .lh-seg button:hover { color: var(--text); }
  .lh-seg button.active { background: var(--primary); color: #fff; box-shadow: 0 2px 6px rgba(var(--primary-rgb), .3); }
  .lh-seg .sv { font-size: 10.5px; font-weight: 800; border-radius: 999px; padding: 2px 7px; background: var(--success-bg); color: var(--success); }
  .lh-seg button.active .sv { background: rgba(255,255,255,.22); color: #fff; }

  .lh-tabs { display: flex; gap: 4px; overflow-x: auto; border-bottom: 1px solid var(--border); margin: 18px 0 16px; scrollbar-width: none; }
  .lh-tabs::-webkit-scrollbar { display: none; }
  .lh-tab { border: 0; background: transparent; padding: 10px 14px; font-size: 13.5px; font-weight: 600; color: var(--text-muted); white-space: nowrap; border-bottom: 2px solid transparent; margin-bottom: -1px; display: inline-flex; align-items: center; gap: 8px; }
  .lh-tab:hover { color: var(--text); }
  .lh-tab.active { color: var(--primary); border-bottom-color: var(--primary); }
  .lh-tab .n { font-size: 11px; font-weight: 700; background: #EEF0F7; color: var(--text-muted); border-radius: 999px; padding: 2px 8px; }
  .lh-tab.active .n { background: var(--primary-50); color: var(--primary); }

  .lh-alert { border-radius: 12px; padding: 11px 14px; font-size: 13px; margin-bottom: 12px; display: flex; gap: 11px; align-items: center; background: var(--warning-bg); color: #8A4B05; border: 1px solid #F4DDB0; }
  .lh-alert > i { font-size: 16px; flex-shrink: 0; }
  .lh-alert .btn { margin-left: auto; white-space: nowrap; }
  .lh-alert.bad { background: var(--danger-bg); color: #A51B1B; border-color: #F6CACA; }
  .lh-alert.info { background: var(--info-bg); color: #0B6F86; border-color: #BEE9F2; }

  .lh-card { background: var(--card-bg); border: 1px solid var(--border); border-radius: 14px; box-shadow: var(--shadow-sm); overflow: hidden; }
  .lh-scroll { overflow: auto; }
  .lh-table { border-collapse: separate; border-spacing: 0; min-width: 100%; width: max-content; }
  .lh-table th { position: sticky; top: 0; z-index: 3; background: #F7F8FC; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: var(--text-muted); padding: 0 16px; height: 44px; border-bottom: 1px solid var(--border); white-space: nowrap; text-align: left; }
  .lh-table td { height: 52px; padding: 0 16px; border-bottom: 1px solid #F0F1F6; font-size: 13.5px; white-space: nowrap; background: var(--card-bg); }
  .lh-table tbody tr:hover td { background: #F8F9FF; }
  .lh-table tbody tr:last-child td { border-bottom: 0; }
  .lh-count { display: inline-flex; min-width: 24px; justify-content: center; font-size: 12px; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: #EEF0F7; color: var(--text-muted); }
  .lh-emptybox { text-align: center; padding: 56px 20px; }
  .lh-emptybox .ic { width: 64px; height: 64px; border-radius: 20px; background: var(--primary-50); color: var(--primary); font-size: 28px; display: inline-flex; align-items: center; justify-content: center; margin-bottom: 14px; }
  .lh-emptybox h5 { margin: 0 0 6px; }
  .lh-emptybox p { color: var(--text-muted); margin: 0 0 16px; font-size: 13.5px; }

  .lh-sect { background: #fff; border: 1px solid var(--border); border-radius: 14px; margin-bottom: 14px; overflow: hidden; }
  .lh-sect-h { display: flex; align-items: center; gap: 8px; padding: 12px 16px; font-weight: 700; font-size: 13.5px; border-bottom: 1px solid #F0F1F6; }
  .lh-sect-h .sp { flex: 1; }
  .lh-prop { display: grid; grid-template-columns: 150px 1fr; gap: 10px; align-items: center; padding: 6px 16px; min-height: 46px; }
  .lh-prop + .lh-prop { border-top: 1px solid #F6F7FB; }
  .lh-prop-l { font-size: 12.5px; color: var(--text-muted); font-weight: 600; }
  .lh-prop-v { font-size: 13.5px; font-weight: 600; display: flex; align-items: center; gap: 8px; min-width: 0; flex-wrap: wrap; }
  .lh-prop-v .muted { color: var(--text-muted); font-weight: 500; }

  /* ---- usage meter ---- */
  .pl-meter { height: 6px; border-radius: 99px; background: #EEF0F7; overflow: hidden; margin-top: 8px; }
  .pl-meter > span { display: block; height: 100%; border-radius: 99px; background: var(--primary-light); }
  .pl-meter.hi > span { background: var(--warning); }
  .pl-meter.full > span { background: var(--danger); }
  .pl-inline { display: flex; align-items: center; gap: 10px; width: 100%; }
  .pl-inline .pl-meter { flex: 1; margin: 0; }

  /* ---- plan cards ---- */
  .pl-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 16px; align-items: stretch; }
  .pl-card { position: relative; display: flex; flex-direction: column; background: var(--card-bg); border: 1px solid var(--border); border-top: 3px solid var(--border); border-radius: 14px; box-shadow: var(--shadow-sm); padding: 20px; transition: box-shadow .15s, transform .15s; }
  .pl-card:hover { box-shadow: var(--shadow); transform: translateY(-2px); }
  .pl-card.popular { border-top-color: var(--primary); }
  .pl-card.current { border-top-color: var(--success); background: linear-gradient(180deg, #F5FCF8, #fff 45%); }
  .pl-head { display: flex; gap: 12px; align-items: flex-start; }
  .pl-ic { width: 42px; height: 42px; border-radius: 12px; background: var(--primary-50); color: var(--primary); display: flex; align-items: center; justify-content: center; font-size: 19px; flex-shrink: 0; }
  .pl-card.current .pl-ic { background: var(--success-bg); color: var(--success); }
  .pl-head h3 { font-size: 16px; margin: 0; }
  .pl-head p { font-size: 12.5px; color: var(--text-muted); margin: 2px 0 0; line-height: 1.35; }
  .pl-head .lh-pill { margin-left: auto; align-self: flex-start; }
  .pl-price { margin: 18px 0 2px; font-size: 32px; font-weight: 800; letter-spacing: -.02em; line-height: 1.1; }
  .pl-price small { font-size: 13px; font-weight: 600; color: var(--text-muted); letter-spacing: 0; }
  .pl-sub { font-size: 12.5px; color: var(--text-muted); min-height: 19px; }
  .pl-sub .save { color: var(--success); font-weight: 700; }
  .pl-trial { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 700; border-radius: 999px; padding: 5px 11px; background: var(--gold-bg); color: var(--gold); margin-top: 12px; align-self: flex-start; }
  .pl-trial.free { background: var(--success-bg); color: var(--success); }
  .pl-sep { height: 1px; background: var(--border); margin: 16px 0 14px; }
  .pl-lbl { font-size: 11px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: var(--text-muted); margin-bottom: 9px; }
  .pl-list { list-style: none; padding: 0; margin: 0 0 14px; display: grid; gap: 9px; font-size: 13.5px; }
  .pl-list li { display: flex; align-items: center; gap: 10px; min-width: 0; }
  .pl-list li > i { width: 18px; text-align: center; color: var(--primary); flex-shrink: 0; }
  .pl-list li span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .pl-more summary { cursor: pointer; font-size: 12.5px; font-weight: 700; color: var(--primary); list-style: none; padding: 2px 0 10px; }
  .pl-more summary::-webkit-details-marker { display: none; }
  .pl-more .pl-list { margin-top: 2px; }
  .pl-cta { margin-top: auto; display: grid; gap: 8px; padding-top: 6px; }
  .pl-cta .btn { width: 100%; }
  .pl-link { background: none; border: 0; padding: 0; font-size: 12.5px; font-weight: 700; color: var(--text-muted); text-align: center; }
  .pl-link:hover { color: var(--primary); text-decoration: underline; }

  /* ---- compare table ---- */
  .pl-cmp th.plan { text-align: center; color: var(--text); font-size: 12.5px; text-transform: none; letter-spacing: 0; min-width: 150px; }
  .pl-cmp th.plan small { display: block; font-weight: 600; color: var(--text-muted); }
  .pl-cmp td.c { text-align: center; }
  .pl-cmp td.lbl { position: sticky; left: 0; z-index: 2; min-width: 240px; font-weight: 600; box-shadow: 1px 0 0 var(--border); }
  .pl-cmp th.lbl { position: sticky; left: 0; z-index: 5; min-width: 240px; box-shadow: 1px 0 0 var(--border); }
  .pl-cmp td.lbl i { color: var(--text-muted); width: 20px; display: inline-block; text-align: center; margin-right: 8px; }
  .pl-cmp tr.grp td { height: 38px; background: #F7F8FC; font-size: 11px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: var(--text-muted); }
  .pl-cmp .yes { color: var(--success); font-size: 17px; }
  .pl-cmp .no { color: #CBCEDB; }
  .pl-cmp th.cur, .pl-cmp td.cur { background: #F5FCF8; }

  /* ---- modules tiles ---- */
  .pl-mods { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 10px; padding: 14px 16px 16px; }
  .pl-mod { display: flex; align-items: center; gap: 10px; border: 1px solid var(--border); border-radius: 11px; padding: 9px 11px; background: #FBFBFE; font-size: 13px; font-weight: 600; min-width: 0; }
  .pl-mod i { width: 30px; height: 30px; border-radius: 9px; background: var(--primary-50); color: var(--primary); display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
  .pl-mod span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

  .pl-soon { font-style: normal; font-size: 10px; font-weight: 800; letter-spacing: .03em; text-transform: uppercase; border-radius: 999px; padding: 2px 7px; margin-left: 6px; background: var(--warning-bg); color: var(--warning); flex-shrink: 0; }
  .pl-soon.beta { background: var(--primary-50); color: var(--primary); }

  .pl-trust { display: flex; align-items: center; gap: 8px; margin-top: 16px; font-size: 12.5px; color: var(--text-muted); }
  .pl-trust i { color: var(--success); }

  @media (max-width: 767.98px) {
    .lh-head h1 { font-size: 21px; }
    .lh-head .lh-seg { order: 3; }
    .lh-prop { grid-template-columns: 1fr; gap: 0; padding-top: 8px; padding-bottom: 8px; }
    .lh-alert { flex-wrap: wrap; }
    .lh-alert .btn { margin-left: 0; }
  }
</style>

<div class="page-content">
<div class="lh-wrap" id="plWrap">

  <!-- ===================== HEADER ===================== -->
  <div class="lh-head">
    <div class="grow">
      <h1>Plan &amp; billing <span class="lh-pill {{ $pillCls }}"><span class="dot"></span>{{ $pillTxt }}</span></h1>
      <p>See what your plan includes, switch plans and pay securely online.</p>
    </div>
    <div class="lh-seg" id="plCycle" role="tablist" aria-label="Billing cycle">
      <button type="button" data-cycle="monthly" class="active" role="tab" aria-selected="true">Monthly</button>
      <button type="button" data-cycle="yearly" role="tab" aria-selected="false">Yearly @if ($maxSaved > 0)<span class="sv">{{ $maxSaved + 0 }} mo free</span>@endif</button>
    </div>
  </div>

  <!-- ===================== NOTICES ===================== -->
  @if ($state === 'suspended')
    <div class="lh-alert bad"><i class="bi bi-slash-circle-fill"></i><span><b>Your account is suspended.</b> Plans cannot be changed right now. Please contact support.</span></div>
  @elseif (in_array($state, ['none', 'expired'], true))
    <div class="lh-alert"><i class="bi bi-exclamation-triangle-fill"></i><span><b>{{ $state === 'expired' ? 'Your plan has expired.' : 'You have not chosen a plan yet.' }}</b> Pick a plan to unlock your modules. Your data is safe and will be waiting for you.</span><button type="button" class="btn btn-primary btn-sm js-goto-plans">Choose a plan</button></div>
  @elseif ($state === 'trial' && ($daysLeft ?? 99) <= 3)
    <div class="lh-alert"><i class="bi bi-hourglass-split"></i><span><b>Your trial ends {{ $daysLeft === 0 ? 'today' : 'in ' . $daysLeft . ' ' . \Illuminate\Support\Str::plural('day', $daysLeft) }}.</b> Upgrade now to keep every module running.</span><button type="button" class="btn btn-primary btn-sm js-goto-plans">Upgrade</button></div>
  @elseif ($state === 'active' && ($daysLeft ?? 99) <= 7)
    <div class="lh-alert"><i class="bi bi-calendar-event"></i><span><b>Your plan renews in {{ $daysLeft }} {{ \Illuminate\Support\Str::plural('day', $daysLeft) }}.</b> Renew early to avoid any interruption.</span><button type="button" class="btn btn-primary btn-sm js-goto-plans">Renew</button></div>
  @endif

  @if (! $configured)
    <div class="lh-alert bad"><i class="bi bi-credit-card-2-front"></i><span><b>Online payment is not set up.</b> Add RAZORPAY_KEY_ID and RAZORPAY_KEY_SECRET to the .env file. Free plans and trials still work.</span></div>
  @elseif ($isTest)
    <div class="lh-alert info"><i class="bi bi-info-circle-fill"></i><span><b>Razorpay test mode.</b> No real money moves. Use Razorpay's test card or test UPI details from their documentation.</span></div>
  @endif

  <!-- ===================== STAT CARDS ===================== -->
  <div class="row g-3">
    <div class="col-sm-6 col-xl-3">
      <div class="stat-card">
        <div>
          <div class="stat-label">Current plan</div>
          <div class="stat-value" style="font-size:21px">{{ $plan?->name ?? 'None' }}</div>
          <div class="stat-trend" style="color:var(--text-muted);font-weight:600">{{ $plan ? ($plan->is_free ? 'Free forever' : ($tenant->billing_cycle === 'yearly' ? 'Billed yearly' : 'Billed monthly')) : 'Choose one below' }}</div>
        </div>
        <div class="stat-icon" style="background:var(--primary-50);color:var(--primary)"><i class="bi bi-stars"></i></div>
      </div>
    </div>
    <div class="col-sm-6 col-xl-3">
      <div class="stat-card">
        <div style="flex:1;min-width:0">
          <div class="stat-label">Users</div>
          <div class="stat-value">{{ $seatUsed }}<span style="font-size:15px;color:var(--text-muted);font-weight:700"> / {{ $seatMax ?? '-' }}</span></div>
          @if ($seatMax)<div class="pl-meter {{ $meter($seatUsed, $seatMax) }}"><span style="width: {{ $pct($seatUsed, $seatMax) }}%"></span></div>@endif
        </div>
        <div class="stat-icon" style="background:var(--info-bg);color:var(--info)"><i class="bi bi-people"></i></div>
      </div>
    </div>
    <div class="col-sm-6 col-xl-3">
      <div class="stat-card">
        <div style="flex:1;min-width:0">
          <div class="stat-label">Branches</div>
          <div class="stat-value">{{ $brUsed }}<span style="font-size:15px;color:var(--text-muted);font-weight:700"> / {{ $brMax ?? '-' }}</span></div>
          @if ($brMax)<div class="pl-meter {{ $meter($brUsed, $brMax) }}"><span style="width: {{ $pct($brUsed, $brMax) }}%"></span></div>@endif
        </div>
        <div class="stat-icon" style="background:var(--gold-bg);color:var(--gold)"><i class="bi bi-diagram-3"></i></div>
      </div>
    </div>
    <div class="col-sm-6 col-xl-3">
      <div class="stat-card">
        <div>
          <div class="stat-label">{{ $state === 'trial' ? 'Trial ends' : ($state === 'free' ? 'Validity' : 'Renews on') }}</div>
          @if ($endDate && $usable)
            <div class="stat-value" style="font-size:21px">{{ $endDate->format('d M Y') }}</div>
            <div class="stat-trend {{ ($daysLeft ?? 99) <= 7 ? 'trend-down' : 'trend-up' }}">{{ $daysLeft }} {{ \Illuminate\Support\Str::plural('day', $daysLeft) }} left</div>
          @elseif ($state === 'free')
            <div class="stat-value" style="font-size:21px">Never expires</div>
            <div class="stat-trend trend-up">No payment needed</div>
          @else
            <div class="stat-value" style="font-size:21px">-</div>
            <div class="stat-trend" style="color:var(--text-muted);font-weight:600">{{ $state === 'expired' ? 'Plan expired' : 'No active plan' }}</div>
          @endif
        </div>
        <div class="stat-icon" style="background:var(--success-bg);color:var(--success)"><i class="bi bi-calendar-check"></i></div>
      </div>
    </div>
  </div>

  <!-- ===================== TABS ===================== -->
  <div class="lh-tabs" id="plTabs" role="tablist">
    <button type="button" class="lh-tab {{ $startTab === 'overview' ? 'active' : '' }}" data-tab="overview" role="tab">Overview</button>
    <button type="button" class="lh-tab {{ $startTab === 'plans' ? 'active' : '' }}" data-tab="plans" role="tab">Plans <span class="n">{{ $plans->count() }}</span></button>
    <button type="button" class="lh-tab" data-tab="compare" role="tab">Compare plans</button>
    <button type="button" class="lh-tab" data-tab="payments" role="tab">Payments <span class="n">{{ $payments->count() }}</span></button>
  </div>

  <!-- ===================== OVERVIEW ===================== -->
  <div id="plPane-overview" class="{{ $startTab === 'overview' ? '' : 'd-none' }}">
    <div class="row g-3">
      <div class="col-lg-7">
        <div class="lh-sect">
          <div class="lh-sect-h"><i class="bi bi-card-checklist"></i>Your plan</div>
          <div class="lh-prop"><div class="lh-prop-l">Plan</div><div class="lh-prop-v">{{ $plan?->name ?? 'No plan' }}</div></div>
          <div class="lh-prop"><div class="lh-prop-l">Status</div><div class="lh-prop-v"><span class="lh-pill {{ $pillCls }}"><span class="dot"></span>{{ $pillTxt }}</span></div></div>
          <div class="lh-prop"><div class="lh-prop-l">Billing</div><div class="lh-prop-v">@if ($plan?->is_free)Free @elseif ($plan){{ ucfirst($tenant->billing_cycle ?: 'monthly') }} <span class="muted">· ₹{{ number_format($tenant->billing_cycle === 'yearly' ? $plan->yearly_price : $plan->monthly_price) }}</span>@else - @endif</div></div>
          <div class="lh-prop"><div class="lh-prop-l">{{ $state === 'trial' ? 'Trial ends' : 'Renews on' }}</div><div class="lh-prop-v">@if ($endDate && $usable){{ $endDate->format('d M Y') }} <span class="muted">({{ $daysLeft }} {{ \Illuminate\Support\Str::plural('day', $daysLeft) }} left)</span>@elseif ($state === 'free')Never expires @else - @endif</div></div>
          <div class="lh-prop"><div class="lh-prop-l">Users</div><div class="lh-prop-v"><div class="pl-inline"><span>{{ $seatUsed }} of {{ $seatMax ?? '-' }}</span>@if ($seatMax)<div class="pl-meter {{ $meter($seatUsed, $seatMax) }}"><span style="width: {{ $pct($seatUsed, $seatMax) }}%"></span></div>@endif</div></div></div>
          <div class="lh-prop"><div class="lh-prop-l">Branches</div><div class="lh-prop-v"><div class="pl-inline"><span>{{ $brUsed }} of {{ $brMax ?? '-' }}</span>@if ($brMax)<div class="pl-meter {{ $meter($brUsed, $brMax) }}"><span style="width: {{ $pct($brUsed, $brMax) }}%"></span></div>@endif</div></div></div>
        </div>
      </div>
      <div class="col-lg-5">
        <div class="lh-sect">
          <div class="lh-sect-h"><i class="bi bi-grid-1x2"></i>Included modules @if ($own->count())<span class="lh-count">{{ $own->count() }}</span>@endif<span class="sp"></span><button type="button" class="btn btn-sm btn-outline-secondary js-goto-plans">Change plan</button></div>
          @if ($own->count())
            <div class="pl-mods">
              @foreach ($own as $key)
                <div class="pl-mod" title="{{ $modules[$key]['description'] ?? '' }}"><i class="bi {{ $modules[$key]['icon'] }}"></i><span>{{ $modules[$key]['label'] }}</span>{!! $tag($key) !!}</div>
              @endforeach
            </div>
          @else
            <div class="lh-emptybox" style="padding:36px 20px"><div class="ic" style="width:54px;height:54px;font-size:23px"><i class="bi bi-lock"></i></div><h5>No modules unlocked</h5><p class="mb-0">Choose a plan to unlock your CRM modules.</p></div>
          @endif
        </div>
      </div>
    </div>
  </div>

  <!-- ===================== PLANS ===================== -->
  <div id="plPane-plans" class="{{ $startTab === 'plans' ? '' : 'd-none' }}">
    <div class="pl-grid" id="plCards">
      @forelse ($plans as $p)
        @php
            $isCurrent = $usable && $tenant->plan_id === $p->id;
            $mods = collect($p->features ?? [])->filter(fn ($k) => isset($modules[$k]))->values();
            $saved = $p->yearly_savings_months + 0;
            $canFree = $p->is_free && $tenant->canStartFree($p);
            $canTrial = ! $p->is_free && $tenant->canStartTrial($p);
            $icon = $p->is_free ? 'gift' : ($p->is_popular ? 'stars' : 'building');
        @endphp
        <div class="pl-card {{ $p->is_popular ? 'popular' : '' }} {{ $isCurrent ? 'current' : '' }}"
             data-monthly="{{ $p->monthly_price }}" data-yearly="{{ $p->yearly_price }}" data-free="{{ $p->is_free ? 1 : 0 }}" data-saved="{{ $saved }}">
          <div class="pl-head">
            <div class="pl-ic"><i class="bi bi-{{ $icon }}"></i></div>
            <div style="min-width:0"><h3>{{ $p->name }}</h3><p>{{ $p->description ?: ($p->is_free ? 'Get started at no cost' : 'Everything you need to grow') }}</p></div>
            @if ($isCurrent)<span class="lh-pill st-converted"><span class="dot"></span>Current</span>
            @elseif ($p->is_popular)<span class="lh-pill st-warm"><span class="dot"></span>Popular</span>@endif
          </div>

          @if ($p->is_free)
            <div class="pl-price">Free</div>
            <div class="pl-sub">No payment, ever</div>
            <span class="pl-trial free"><i class="bi bi-gift"></i>Free forever</span>
          @else
            <div class="pl-price"><span class="js-amount">₹{{ number_format($p->monthly_price) }}</span> <small class="js-per">/ month</small></div>
            <div class="pl-sub js-sub">Billed every month</div>
            @if ($p->hasTrial())<span class="pl-trial"><i class="bi bi-hourglass-split"></i>{{ $p->trial_days }}-day free trial</span>@endif
          @endif

          <div class="pl-sep"></div>
          <ul class="pl-list">
            <li><i class="bi bi-people"></i><span>{{ $p->max_users }} {{ \Illuminate\Support\Str::plural('user', $p->max_users) }}</span></li>
            <li><i class="bi bi-diagram-3"></i><span>{{ $p->max_branches }} {{ \Illuminate\Support\Str::plural('branch', $p->max_branches) }}</span></li>
          </ul>
          @if ($mods->count())
            <div class="pl-lbl">Includes</div>
            <ul class="pl-list">
              @foreach ($mods->take(6) as $key)
                <li><i class="bi {{ $modules[$key]['icon'] }}"></i><span>{{ $modules[$key]['label'] }}</span>{!! $tag($key) !!}</li>
              @endforeach
            </ul>
            @if ($mods->count() > 6)
              <details class="pl-more">
                <summary>+ {{ $mods->count() - 6 }} more {{ \Illuminate\Support\Str::plural('module', $mods->count() - 6) }}</summary>
                <ul class="pl-list">
                  @foreach ($mods->slice(6) as $key)
                    <li><i class="bi {{ $modules[$key]['icon'] }}"></i><span>{{ $modules[$key]['label'] }}</span>{!! $tag($key) !!}</li>
                  @endforeach
                </ul>
              </details>
            @endif
          @endif

          <div class="pl-cta">
            @if ($state === 'suspended')
              <button class="btn btn-outline-secondary" disabled>Unavailable</button>
            @elseif ($p->is_free)
              @if ($isCurrent)
                <button class="btn btn-outline-secondary" disabled>Current plan</button>
              @elseif ($canFree)
                <button class="btn btn-primary js-start" data-id="{{ $p->id }}">Start free plan</button>
              @else
                <button class="btn btn-outline-secondary" disabled title="Choose it after your paid plan ends">Available after your paid plan ends</button>
              @endif
            @else
              @if ($canTrial)
                <button class="btn btn-primary js-start" data-id="{{ $p->id }}">Start {{ $p->trial_days }}-day free trial</button>
                <button class="pl-link js-pay" data-id="{{ $p->id }}" @disabled(! $configured)>or pay now</button>
              @else
                <button class="btn {{ $isCurrent ? 'btn-outline-secondary' : 'btn-primary' }} js-pay" data-id="{{ $p->id }}" @disabled(! $configured)>
                  <i class="bi bi-lock-fill me-1"></i><span>{{ $isCurrent ? 'Renew' : 'Pay' }}</span> <span class="js-payamount"></span>
                </button>
              @endif
            @endif
          </div>
        </div>
      @empty
        <div class="lh-card" style="grid-column:1/-1"><div class="lh-emptybox"><div class="ic"><i class="bi bi-tags"></i></div><h5>No plans are available</h5><p class="mb-0">Please contact support.</p></div></div>
      @endforelse
    </div>
    <div class="pl-trust"><i class="bi bi-shield-lock-fill"></i>Payments are handled by Razorpay. Your card or UPI details never touch our servers.</div>
  </div>

  <!-- ===================== COMPARE ===================== -->
  <div id="plPane-compare" class="d-none">
    <div class="lh-card">
      <div class="lh-scroll">
        <table class="lh-table pl-cmp">
          <thead>
            <tr>
              <th class="lbl">Compare</th>
              @foreach ($plans as $p)
                <th class="plan {{ $usable && $tenant->plan_id === $p->id ? 'cur' : '' }}">{{ $p->name }}<small>{{ $p->is_free ? 'Free' : '₹' . number_format($p->monthly_price) . ' / mo' }}</small></th>
              @endforeach
            </tr>
          </thead>
          <tbody>
            <tr class="grp"><td class="lbl" colspan="{{ $plans->count() + 1 }}">Limits</td></tr>
            <tr><td class="lbl"><i class="bi bi-people"></i>Users</td>@foreach ($plans as $p)<td class="c {{ $usable && $tenant->plan_id === $p->id ? 'cur' : '' }}"><b>{{ $p->max_users }}</b></td>@endforeach</tr>
            <tr><td class="lbl"><i class="bi bi-diagram-3"></i>Branches</td>@foreach ($plans as $p)<td class="c {{ $usable && $tenant->plan_id === $p->id ? 'cur' : '' }}"><b>{{ $p->max_branches }}</b></td>@endforeach</tr>
            <tr><td class="lbl"><i class="bi bi-hourglass-split"></i>Free trial</td>@foreach ($plans as $p)<td class="c {{ $usable && $tenant->plan_id === $p->id ? 'cur' : '' }}">{!! $p->hasTrial() ? '<b>' . (int) $p->trial_days . ' days</b>' : '<span class="no">-</span>' !!}</td>@endforeach</tr>
            <tr class="grp"><td class="lbl" colspan="{{ $plans->count() + 1 }}">Modules</td></tr>
            @foreach ($modules as $key => $m)
              @continue(! $m['active'])
              <tr>
                <td class="lbl"><i class="bi {{ $m['icon'] }}"></i>{{ $m['label'] }}</td>
                @foreach ($plans as $p)
                  <td class="c {{ $usable && $tenant->plan_id === $p->id ? 'cur' : '' }}">@if (in_array($key, $p->features ?? [], true))@if (($m['status'] ?? 'live') === 'coming_soon')<span class="pl-soon">Soon</span>@else<i class="bi bi-check-circle-fill yes" aria-label="Included"></i>@endif @else<i class="bi bi-dash-lg no" aria-label="Not included"></i>@endif</td>
                @endforeach
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- ===================== PAYMENTS ===================== -->
  <div id="plPane-payments" class="d-none">
    <div class="lh-card">
      @if ($payments->isEmpty())
        <div class="lh-emptybox"><div class="ic"><i class="bi bi-receipt"></i></div><h5>No payments yet</h5><p class="mb-0">Your payments will show up here once you upgrade.</p></div>
      @else
        <div class="lh-scroll">
          <table class="lh-table">
            <thead><tr><th>Date</th><th>Plan</th><th>Billing</th><th>Amount</th><th>Status</th><th>Payment ID</th></tr></thead>
            <tbody>
              @foreach ($payments as $pay)
                <tr>
                  <td>{{ $pay->created_at->format('d M Y, h:i A') }}</td>
                  <td><b>{{ $pay->plan?->name ?? '-' }}</b></td>
                  <td>{{ ucfirst($pay->billing_cycle) }}</td>
                  <td>₹{{ number_format($pay->rupees) }}</td>
                  <td>
                    @if ($pay->status === 'paid')<span class="lh-pill st-converted"><span class="dot"></span>Paid</span>
                    @elseif ($pay->status === 'failed')<span class="lh-pill st-hot"><span class="dot"></span>Failed</span>
                    @else<span class="lh-pill st-other"><span class="dot"></span>Not completed</span>@endif
                  </td>
                  <td style="color:var(--text-muted);font-size:12.5px">{{ $pay->razorpay_payment_id ?? '-' }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </div>
  </div>

</div>
</div>

<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
  window.PLAN_PAGE = {
    csrf: @json(csrf_token()),
    startTab: @json($startTab),
    urls: {
      start: @json(url('admin/plan/__ID__/start')),
      order: @json(route('workspace.plan.order')),
      verify: @json(route('workspace.plan.verify')),
      failed: @json(route('workspace.plan.failed')),
    },
  };
</script>
<script src="{{ asset('assets/js/plan-billing.js') }}"></script>
@endsection