{{-- resources/views/superadminconsole/pages/console/tenants/index.blade.php --}}
@extends('superadminconsole.layouts.app')
@section('title', 'Tenants & Subscriptions')
@section('active', 'tenants')
@section('content')
@php
  $tones = ['active' => 'success', 'trial' => 'info', 'expired' => 'danger', 'suspended' => 'warning', 'pending' => 'warning'];
  $payTone = ['paid' => 'success', 'created' => 'warning', 'failed' => 'danger'];
  $payText = ['paid' => 'Paid', 'created' => 'Pending', 'failed' => 'Failed'];
  $kpis = [
    ['All tenants',         $stats['total'],     'bi-buildings',          'info',    ''],
    ['Active (paid)',       $stats['active'],    'bi-patch-check',        'success', 'active'],
    ['On trial',            $stats['trial'],     'bi-hourglass-split',    'info',    'trial'],
    ['Ending in 7 days',    $stats['expiring'],  'bi-alarm',              'warning', 'expiring'],
    ['Expired / suspended', $stats['attention'], 'bi-exclamation-octagon','danger',  'expired'],
    ['Collected',           '₹' . number_format($stats['revenue']), 'bi-cash-coin', 'success', null],
  ];
@endphp
<style>
  .tn-table td, .tn-table th { vertical-align: middle; }
  .tn-table th { font-size: .74rem; font-weight: 600; color: var(--mp-muted); white-space: nowrap; }
  .tn-table tbody tr:hover { background: #FAFBFE; }
  .tn-bulk { position: sticky; bottom: 1rem; z-index: 5; margin: 1rem; padding: .75rem 1rem; border-radius: 12px; background: var(--mp-sidebar); color: #fff; display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; justify-content: space-between; box-shadow: 0 12px 32px rgba(17,24,39,.3); }
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <div>
    <h1 class="page-title">Tenants &amp; Subscriptions</h1>
    <div class="caption">Every tenant that holds a plan. Select several to suspend, extend or delete together, or open one for full details.</div>
  </div>
  <a href="{{ route('console.companies.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Add Company</a>
</div>

@include('superadminconsole.pages.console.tenants._flash')

<div class="row g-3 mb-4">
  @foreach ($kpis as [$l, $v, $i, $t, $f])
    <div class="col-6 col-lg-4 col-xl-2">
      @if ($f === null)
        <div class="mp-card kpi"><div class="kpi-icon tone-{{ $t }}"><i class="bi {{ $i }}"></i></div><div><div class="kpi-value">{{ $v }}</div><div class="kpi-label">{{ $l }}</div></div></div>
      @else
        <a href="{{ route('console.tenants.index', array_filter(['status' => $f])) }}" class="mp-card kpi text-reset text-decoration-none {{ $f !== '' && $filters['status'] === $f ? 'border-primary' : '' }}">
          <div class="kpi-icon tone-{{ $t }}"><i class="bi {{ $i }}"></i></div><div><div class="kpi-value">{{ $v }}</div><div class="kpi-label">{{ $l }}</div></div>
        </a>
      @endif
    </div>
  @endforeach
</div>

{{-- Filters (separate GET form) --}}
<form method="GET" class="mp-card mb-3">
  <div class="mp-card-body d-flex flex-wrap gap-2 align-items-center">
    <div class="position-relative flex-grow-1" style="min-width:220px;max-width:380px">
      <i class="bi bi-search position-absolute top-50 translate-middle-y ms-3 text-muted"></i>
      <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control ps-5" placeholder="Search tenant, owner name or email" aria-label="Search tenants">
    </div>
    <select name="status" class="form-select w-auto" onchange="this.form.submit()" aria-label="Filter by status">
      <option value="">All statuses</option>
      @foreach (['active' => 'Active', 'trial' => 'On trial', 'expiring' => 'Ending in 7 days', 'expired' => 'Expired', 'suspended' => 'Suspended / pending'] as $k => $label)
        <option value="{{ $k }}" @selected($filters['status'] === $k)>{{ $label }}</option>
      @endforeach
    </select>
    <select name="plan" class="form-select w-auto" onchange="this.form.submit()" aria-label="Filter by plan">
      <option value="">All plans</option>
      @foreach ($plans as $p)<option value="{{ $p->id }}" @selected($filters['plan'] === (string) $p->id)>{{ $p->name }}</option>@endforeach
      <option value="none" @selected($filters['plan'] === 'none')>No plan</option>
    </select>
    <button class="btn btn-primary">Search</button>
    @if ($filters['q'] || $filters['status'] || $filters['plan'])<a href="{{ route('console.tenants.index') }}" class="btn btn-light">Clear filters</a>@endif
  </div>
</form>

{{-- Table + bulk actions (one POST form) --}}
<form id="bulkForm" method="POST" action="{{ route('console.tenants.bulk') }}" class="mp-card">
  @csrf
  <input type="hidden" name="confirm" value="">
  <div class="table-responsive">
    <table class="table tn-table align-middle mb-0">
      <thead>
        <tr>
          <th class="ps-3" style="width:40px"><input type="checkbox" class="form-check-input" id="selAll" aria-label="Select all on this page"></th>
          <th>Tenant</th><th>Plan</th><th>Status</th><th>Last payment</th><th>Valid till</th><th>Usage</th><th class="text-end pe-3">Actions</th>
        </tr>
      </thead>
      <tbody>
      @forelse ($tenants as $t)
        @php
          $st   = $t->display_status;
          $end  = $st === 'trial' ? $t->trial_ends_at : ($t->subscription_ends_at ?? $t->trial_ends_at);
          $days = $end ? (int) now()->startOfDay()->diffInDays($end->copy()->startOfDay(), false) : null;
          $own  = $owners[$t->id] ?? null;
          $pay  = $lastPay[$t->id] ?? null;
          $suspended = in_array($st, ['suspended', 'pending'], true);
          $show = route('console.tenants.show', $t);
        @endphp
        <tr>
          <td class="ps-3"><input type="checkbox" class="form-check-input js-row" name="ids[]" value="{{ $t->id }}" aria-label="Select {{ $t->name }}"></td>
          <td>
            <div class="person">
              <div class="avatar">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($t->name, 0, 2)) }}</div>
              <div class="min-w-0">
                <a href="{{ $show }}" class="fw-semibold text-reset text-decoration-none">{{ $t->name }}</a>
                <div class="caption text-truncate">{{ $own->email ?? 'No admin yet' }}</div>
              </div>
            </div>
          </td>
          <td>
            <div class="fw-semibold">{{ $t->plan->name ?? 'No plan' }}</div>
            @if ($t->plan)<div class="caption">{{ $t->plan->is_free ? 'Free plan' : 'Paid plan' }}</div>@endif
          </td>
          <td><span class="status tone-{{ $tones[$st] ?? 'muted' }}">{{ ucfirst($st) }}</span></td>
          <td>
            @if ($pay)
              <span class="status tone-{{ $payTone[$pay->status] ?? 'muted' }}">{{ $payText[$pay->status] ?? ucfirst($pay->status) }}</span>
              <div class="caption mt-1">₹{{ number_format($pay->rupees) }} · {{ ($pay->paid_at ?? $pay->created_at)?->format('d M Y') }}</div>
            @else
              <span class="caption">{{ $t->plan?->is_free ? 'Free plan' : 'No payment yet' }}</span>
            @endif
          </td>
          <td>
            <div>{{ $end?->format('d M Y') ?? '—' }}</div>
            @if ($days !== null)
              <div class="caption {{ $days >= 0 && $days <= 7 ? 'text-warning fw-semibold' : ($days < 0 ? 'text-danger' : '') }}">
                {{ $days < 0 ? 'Ended ' . abs($days) . 'd ago' : ($days === 0 ? 'Ends today' : $days . 'd left') }}
              </div>
            @endif
          </td>
          <td>
            <div class="caption">Users <span class="text-body fw-semibold">{{ $t->admins_count }}/{{ $t->plan?->max_users ?? '∞' }}</span></div>
            
          </td>
          <td class="text-end pe-3 text-nowrap">
            <a href="{{ $show }}" class="btn btn-sm btn-light" title="View details"><i class="bi bi-eye"></i></a>
            <a href="{{ $show }}#edit" class="btn btn-sm btn-light" title="Edit"><i class="bi bi-pencil"></i></a>
            @unless ($t->plan?->is_free)
              <button type="submit" formaction="{{ route('console.tenants.extend', $t) }}" name="days" value="30" class="btn btn-sm btn-light" title="Extend 30 days"
                      data-confirm="Add 30 days to {{ $t->name }}?" data-title="Extend validity" data-ok="Extend 30 days"><i class="bi bi-calendar-plus"></i></button>
            @endunless
            @if ($suspended)
              <button type="submit" formaction="{{ route('console.tenants.status', $t) }}" name="action" value="reactivate" class="btn btn-sm btn-light text-success" title="Reactivate"
                      data-confirm="{{ $t->name }}'s staff will be able to sign in again." data-title="Reactivate tenant?" data-ok="Reactivate" data-cls="btn-success"><i class="bi bi-play-circle"></i></button>
            @else
              <button type="submit" formaction="{{ route('console.tenants.status', $t) }}" name="action" value="suspend" class="btn btn-sm btn-light text-warning" title="Suspend"
                      data-confirm="{{ $t->name }}'s staff will not be able to sign in until you reactivate." data-title="Suspend tenant?" data-ok="Suspend" data-cls="btn-warning"><i class="bi bi-pause-circle"></i></button>
            @endif
            <button type="submit" formaction="{{ route('console.tenants.destroy.post', $t) }}" class="btn btn-sm btn-light text-danger" title="Delete"
                    data-confirm="{{ $t->name }}, its users and its payment records will be deleted for good." data-title="Delete tenant?" data-ok="Delete" data-cls="btn-danger" data-type="DELETE"><i class="bi bi-trash"></i></button>
          </td>
        </tr>
      @empty
        <tr><td colspan="8"><div class="empty-state py-5"><i class="bi bi-buildings"></i>No tenants match these filters.
          <div class="mt-2"><a href="{{ route('console.tenants.index') }}" class="btn btn-primary btn-sm">Clear filters</a></div></div></td></tr>
      @endforelse
      </tbody>
    </table>
  </div>

  {{-- Bulk bar: appears once something is ticked --}}
  <div class="tn-bulk d-none" id="bulkBar" role="region" aria-label="Bulk actions">
    <div class="fw-semibold"><span id="bulkCount">0</span> selected</div>
    <div class="d-flex flex-wrap gap-2 align-items-center">
      <div class="input-group input-group-sm w-auto">
        <select name="bulk_days" class="form-select form-select-sm" aria-label="Days to extend">
          <option value="7">+7 days</option><option value="30" selected>+30 days</option><option value="90">+90 days</option><option value="365">+1 year</option>
        </select>
        <button type="submit" name="action" value="extend" class="btn btn-light" data-title="Extend selected?" data-confirm="Validity of every selected paid tenant will be extended." data-ok="Extend">Extend</button>
      </div>
      <button type="submit" name="action" value="reactivate" class="btn btn-sm btn-success" data-title="Reactivate selected?" data-confirm="Selected tenants whose validity is still running will be reactivated." data-ok="Reactivate" data-cls="btn-success">Reactivate</button>
      <button type="submit" name="action" value="suspend" class="btn btn-sm btn-warning" data-title="Suspend selected?" data-confirm="Staff of every selected tenant will be locked out until you reactivate them." data-ok="Suspend" data-cls="btn-warning">Suspend</button>
      <button type="submit" name="action" value="delete" class="btn btn-sm btn-danger" data-title="Delete selected?" data-confirm="Every selected tenant, its users and payment records will be deleted for good." data-ok="Delete" data-cls="btn-danger" data-type="DELETE">Delete</button>
      <button type="button" class="btn btn-sm btn-outline-light" id="bulkClear">Clear</button>
    </div>
  </div>

  @if ($tenants->total())
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-3 border-top">
      <div class="caption">Showing {{ $tenants->firstItem() }}–{{ $tenants->lastItem() }} of {{ $tenants->total() }}</div>
      @if ($tenants->hasPages()){{ $tenants->links('pagination::bootstrap-5') }}@endif
    </div>
  @endif
</form>

@include('superadminconsole.pages.console.tenants._dialog')

<script>
(function () {
  var f = document.getElementById('bulkForm'), all = document.getElementById('selAll'),
      bar = document.getElementById('bulkBar'), cnt = document.getElementById('bulkCount');
  function rows() { return [].slice.call(f.querySelectorAll('.js-row')); }
  function sync() {
    var r = rows(), n = r.filter(function (x) { return x.checked; }).length;
    cnt.textContent = n; bar.classList.toggle('d-none', n === 0);
    all.checked = n > 0 && n === r.length; all.indeterminate = n > 0 && n < r.length;
    r.forEach(function (x) { x.closest('tr').classList.toggle('table-active', x.checked); });
  }
  all.addEventListener('change', function () { rows().forEach(function (x) { x.checked = all.checked; }); sync(); });
  f.addEventListener('change', function (e) { if (e.target.classList.contains('js-row')) sync(); });
  document.getElementById('bulkClear').addEventListener('click', function () { rows().forEach(function (x) { x.checked = false; }); sync(); });
  sync();
})();
</script>
@endsection