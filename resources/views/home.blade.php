@extends('layouts.app')
@section('title', 'LeadFrost | Dashboard')

@section('content')
<link rel="stylesheet" href="{{ asset('assets/css/lf-dashboard.css') }}?v=2">

<div class="page-content">
  <section class="page-section active db-root is-busy is-first" id="page-dashboard">
    <div class="db-progress" aria-hidden="true"></div>

    {{-- ============================ HEADER ============================ --}}
    <div class="db-head">
      <div>
        <div class="db-eyebrow" id="dbDate">Overview</div>
        <h1 id="dbGreeting">Welcome back, {{ auth('admin')->user()->name }}</h1>
        <div class="db-sub">
          <span class="db-switch-slot" id="dbSwitchSlot"></span>
          <span id="dbRangeSubtitle">Loading your pipeline&hellip;</span>
          <span class="db-dot"></span>
          <span class="db-live" title="Auto-refreshes every 2 minutes"><i></i><span id="dbUpdated">Updating&hellip;</span></span>
        </div>
      </div>

      <div class="db-tools">
        {{-- Date range --}}
        <div class="db-pop-wrap">
          <button type="button" class="db-btn" id="dbRangeBtn" aria-haspopup="true" aria-expanded="false">
            <i class="bi bi-calendar3"></i><span id="dbRangeLabel">This month</span><i class="bi bi-chevron-down db-caret"></i>
          </button>
          <div class="db-pop" id="dbRangePop" role="menu">
            <button type="button" class="it" data-range="today"><i class="bi bi-sun"></i>Today</button>
            <button type="button" class="it" data-range="yesterday"><i class="bi bi-arrow-counterclockwise"></i>Yesterday</button>
            <button type="button" class="it" data-range="week"><i class="bi bi-calendar-week"></i>This week</button>
            <button type="button" class="it" data-range="month"><i class="bi bi-calendar-month"></i>This month</button>
            <button type="button" class="it" data-range="last_month"><i class="bi bi-calendar-minus"></i>Last month</button>
            <button type="button" class="it" data-range="year"><i class="bi bi-calendar-range"></i>This year</button>
            <div class="sep"></div>
            <button type="button" class="it" data-range="custom"><i class="bi bi-sliders2"></i>Custom range&hellip;</button>
            <div class="custom" id="dbCustom">
              <label for="dbFrom">From</label><input type="date" id="dbFrom">
              <label for="dbTo">To</label><input type="date" id="dbTo">
              <div class="err" id="dbCustomErr">Pick a start date that is on or before the end date.</div>
              <button type="button" class="db-btn is-primary w-100 justify-content-center" id="dbCustomApply">Apply range</button>
            </div>
          </div>
        </div>

        {{-- Team filter (super admin only; a regular admin is always scoped to themselves on the server) --}}
        @if($isSuperAdmin)
          <select class="db-select" id="dbAdmin" aria-label="Team member">
            <option value="all">All team</option>
            @foreach($teamAdmins as $a)
              <option value="{{ $a->id }}">{{ $a->name }}{{ $a->role === 'super_admin' ? ' (Super Admin)' : '' }}</option>
            @endforeach
          </select>
        @endif

        <button type="button" class="db-btn" id="dbCustomize" aria-pressed="false" title="Rearrange and resize widgets"><i class="bi bi-layout-text-window-reverse"></i>Customize</button>

        <button type="button" class="db-btn is-icon" id="dbRefresh" title="Refresh" aria-label="Refresh dashboard"><i class="bi bi-arrow-clockwise"></i></button>

        <div class="db-pop-wrap is-right">
          <button type="button" class="db-btn" id="dbExportBtn" aria-haspopup="true" aria-expanded="false">
            <i class="bi bi-download"></i>Export<i class="bi bi-chevron-down db-caret"></i>
          </button>
          <div class="db-pop" id="dbExportPop" role="menu">
            <button type="button" class="it" id="dbExportCsv"><i class="bi bi-filetype-csv"></i>Download CSV</button>
            <button type="button" class="it" id="dbExportPrint"><i class="bi bi-printer"></i>Print / Save as PDF</button>
          </div>
        </div>

        <div class="db-pop-wrap is-right">
          <button type="button" class="db-btn is-primary" id="dbCreateBtn" aria-haspopup="true" aria-expanded="false">
            <i class="bi bi-plus-lg"></i>Create<i class="bi bi-chevron-down db-caret" style="color:#fff"></i>
          </button>
          <div class="db-pop" id="dbCreatePop" role="menu">
            <a class="it" href="{{ url('admin/leads') }}?create=1"><i class="bi bi-person-plus"></i>Lead</a>
            <a class="it" href="{{ url('admin/tasks') }}"><i class="bi bi-check2-square"></i>Task</a>
            <a class="it" href="{{ url('admin/billing') }}"><i class="bi bi-receipt"></i>Invoice</a>
            <button type="button" class="it" id="dbCreateMail" hidden><i class="bi bi-envelope"></i>Email</button>
          </div>
        </div>
      </div>
    </div>

    <div class="db-banner" id="dbBanner" role="alert">
      <i class="bi bi-wifi-off"></i><span id="dbBannerMsg">Could not refresh the dashboard.</span>
      <button type="button" id="dbRetry">Try again</button>
    </div>

    {{-- ============================ CUSTOMIZE BAR ============================ --}}
    <div class="db-editbar" id="dbEditBar" hidden>
      <div class="l"><i class="bi bi-grip-vertical"></i><div><b>Customizing <span id="dbEditName"></span></b><small>Drag a widget to move it &middot; drag its right edge or use &minus; / + to resize</small></div></div>
      <div class="r">
        <button type="button" class="db-savestate is-saved" id="dbSaveState" disabled><i class="bi bi-check2-circle"></i>All changes saved</button>
        <span id="dbEditExtra"></span>
        @unless($boot['can_custom'])
          <a class="db-upsell" href="{{ url('admin/billing') }}" title="Custom dashboards are not part of your current plan"><i class="bi bi-stars"></i>Add widgets &amp; more dashboards</a>
        @endunless
        <button type="button" class="db-btn" id="dbUndo" disabled><i class="bi bi-arrow-counterclockwise"></i>Undo</button>
        <button type="button" class="db-btn" id="dbResetLayout"><i class="bi bi-arrow-repeat"></i>Reset</button>
        <button type="button" class="db-btn is-primary" id="dbDone"><i class="bi bi-check2"></i>Done</button>
      </div>
    </div>

    {{-- ============================ WIDGET GRID (drawn by lf-dashboard.js from the saved layout) ============================ --}}
    <div class="db-grid12" id="dbGrid"></div>

    <div class="db-empty-board" id="dbEmpty" hidden>
      <i class="bi bi-columns-gap"></i>
      <h3>This dashboard is empty</h3>
      <p>Add widgets to see your numbers here.</p>
      <div class="d-flex gap-2 justify-content-center">
        <button type="button" class="db-btn is-primary" id="dbEmptyAdd" hidden><i class="bi bi-plus-lg"></i>Add widget</button>
        <button type="button" class="db-btn" id="dbEmptyReset"><i class="bi bi-arrow-repeat"></i>Use standard widgets</button>
      </div>
    </div>
    <div class="db-sr" id="dbLive" aria-live="polite" role="status"></div>
  </section>
</div>

<script>
  /* Config for public/assets/js/lf-dashboard*.js. Numbers come from DashboardController@data (one endpoint, all widgets);
     the saved layouts + widget catalogue come from DashboardLayoutController::boot() so the page needs no extra request. */
  window.DASHBOARD_CONFIG = {
    dataUrl: @json(route('dashboard.data')),
    isSuperAdmin: @json($isSuperAdmin),
    userName: @json(auth('admin')->user()->name),
    csrf: @json(csrf_token()),
    boot: @json($boot),
    routes: { layouts: @json(url('admin/dashboard/layouts')) },
    urls: {
      leads:    @json(url('admin/leads')),
      leadView: @json(url('admin/leads') . '/__ID__/view'),
      tasks:    @json(url('admin/tasks')),
      billing:  @json(url('admin/billing')),
      reminders:@json(route('reminders.page')),
      chat:     @json(url('admin/chat')),
      meta:     @json(url('admin/meta-leads')),
    },
  };
</script>
{{-- deferred => these run, in this order, after Chart.js (loaded at the end of the layout) --}}
<script src="{{ asset('assets/js/lf-dashboard.js') }}?v=2" defer></script>
<script src="{{ asset('assets/js/lf-dashboard-builder.js') }}?v=2" defer></script>
{{-- only plans that include the "dashboards" module ever download the custom-dashboard code --}}
@if($boot['can_custom'])
  <script src="{{ asset('assets/js/lf-dashboard-custom.js') }}?v=2" defer></script>
@endif
@endsection