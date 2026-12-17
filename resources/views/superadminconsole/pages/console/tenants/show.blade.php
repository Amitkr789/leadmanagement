{{-- resources/views/superadminconsole/pages/console/tenants/show.blade.php --}}
@extends('superadminconsole.layouts.app')
@section('title', $tenant->name)
@section('active', 'tenants')
@section('content')
@php
  $tones   = ['active' => 'success', 'trial' => 'info', 'expired' => 'danger', 'suspended' => 'warning', 'pending' => 'warning'];
  $payTone = ['paid' => 'success', 'created' => 'warning', 'failed' => 'danger'];
  $payText = ['paid' => 'Paid', 'created' => 'Pending (not completed)', 'failed' => 'Failed'];
  $plan    = $tenant->plan;
  $free    = (bool) $plan?->is_free;
  $suspended = in_array($status, ['suspended', 'pending'], true);
  $end     = $status === 'trial' ? $tenant->trial_ends_at : ($tenant->subscription_ends_at ?? $tenant->trial_ends_at);
  $days    = $end ? (int) now()->startOfDay()->diffInDays($end->copy()->startOfDay(), false) : null;
  $start   = $summary['lastPaid']?->paid_at ?? $tenant->created_at;
  $pct     = ($end && $start && $end->gt($start)) ? min(100, max(0, round(100 * ($start->diffInSeconds(now(), false)) / $start->diffInSeconds($end)))) : 0;
  $last    = $summary['last'];
  $cycle   = $summary['lastPaid']?->billing_cycle;
  $seats   = $tenant->seatsUsed();  $seatMax = $tenant->seatLimit();
  $brs     = $tenant->branchesUsed(); $brMax = $tenant->branchLimit();
  $bar     = fn ($u, $m) => $m ? min(100, round(100 * $u / $m)) : 0;
@endphp
<style>
  .tn-kv { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 1rem 1.5rem; }
  .tn-kv .k { font-size: .74rem; color: var(--mp-muted); margin-bottom: .15rem; }
  .tn-chip { display: inline-block; font-size: .72rem; padding: .15rem .55rem; border-radius: 6px; background: var(--mp-primary-soft); color: var(--mp-primary); margin: 0 .25rem .25rem 0; }
  .tn-tl { list-style: none; margin: 0; padding: 0 0 0 .9rem; border-left: 2px solid var(--mp-border); }
  .tn-tl li { position: relative; padding: 0 0 1rem .9rem; }
  .tn-tl li::before { content: ""; position: absolute; left: -1.38rem; top: .35rem; width: 10px; height: 10px; border-radius: 50%; background: var(--mp-primary); border: 2px solid #fff; }
  .tn-id { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .76rem; }
  #edit { scroll-margin-top: calc(var(--mp-topbar-h) + 1rem); }
  .tn-pay th { font-size: .74rem; font-weight: 600; color: var(--mp-muted); white-space: nowrap; }
</style>

<a href="{{ route('console.tenants.index') }}" class="caption text-decoration-none"><i class="bi bi-arrow-left me-1"></i>All tenants</a>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 my-3">
  <div class="person">
    <div class="avatar" style="width:52px;height:52px;font-size:1.05rem">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($tenant->name, 0, 2)) }}</div>
    <div>
      <h1 class="page-title">{{ $tenant->name }}</h1>
      <div class="caption"><span class="status tone-{{ $tones[$status] ?? 'muted' }}">{{ ucfirst($status) }}</span>
        <span class="ms-1">{{ $plan->name ?? 'No plan' }} · joined {{ $tenant->created_at?->format('d M Y') }}</span></div>
    </div>
  </div>
  <form method="POST" action="{{ route('console.tenants.status', $tenant) }}" class="d-flex gap-2">
    @csrf
    @if ($suspended)
      <button name="action" value="reactivate" class="btn btn-success" data-title="Reactivate tenant?" data-confirm="{{ $tenant->name }}'s staff will be able to sign in again." data-ok="Reactivate" data-cls="btn-success"><i class="bi bi-play-circle me-1"></i>Reactivate</button>
    @else
      <button name="action" value="suspend" class="btn btn-outline-warning" data-title="Suspend tenant?" data-confirm="{{ $tenant->name }}'s staff will not be able to sign in until you reactivate." data-ok="Suspend" data-cls="btn-warning"><i class="bi bi-pause-circle me-1"></i>Suspend</button>
    @endif
    <a href="#danger" class="btn btn-outline-danger"><i class="bi bi-trash me-1"></i>Delete</a>
  </form>
</div>

@include('superadminconsole.pages.console.tenants._flash')

<div class="row g-3">
  <div class="col-lg-8">

    {{-- Subscription --}}
    <div class="mp-card mb-3"><div class="mp-card-body">
      <h2 class="card-title-sm mb-3">Subscription</h2>
      <div class="tn-kv mb-3">
        <div><div class="k">Plan</div><div class="fw-semibold">{{ $plan->name ?? 'No plan' }}</div>
          @if ($plan)<div class="caption">{{ $free ? 'Free' : '₹' . number_format($plan->monthly_price) . ' / month · ₹' . number_format($plan->yearly_price) . ' / year' }}</div>@endif</div>
        <div><div class="k">Billing cycle</div><div>{{ $cycle ? ucfirst($cycle) : '—' }}</div></div>
        <div><div class="k">Valid till</div><div>{{ $end?->format('d M Y') ?? '—' }}</div>
          @if ($days !== null)<div class="caption {{ $days >= 0 && $days <= 7 ? 'text-warning fw-semibold' : ($days < 0 ? 'text-danger' : '') }}">{{ $days < 0 ? 'Ended ' . abs($days) . ' days ago' : ($days === 0 ? 'Ends today' : $days . ' days left') }}</div>@endif</div>
        <div><div class="k">Payment</div>
          @if ($last)
            <span class="status tone-{{ $payTone[$last->status] ?? 'muted' }}">{{ $payText[$last->status] ?? ucfirst($last->status) }}</span>
            <div class="caption mt-1">₹{{ number_format($last->rupees) }} via Razorpay</div>
          @else
            <span class="caption">{{ $free ? 'Free plan, no payment needed' : ($status === 'trial' ? 'On free trial, nothing paid yet' : 'No payment yet') }}</span>
          @endif
        </div>
      </div>
      @if ($end)
        <div class="progress mb-1" style="height:6px" role="progressbar" aria-label="Period used" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar {{ $days !== null && $days <= 7 ? 'bg-warning' : '' }}" style="width:{{ $pct }}%"></div></div>
        <div class="caption mb-3">{{ $pct }}% of the current period used</div>
      @endif

      @if ($free)
        <div class="caption">This tenant is on a free plan, so there is no validity to extend.</div>
      @else
        <div class="fw-semibold mb-2">Extend validity</div>
        <div class="d-flex flex-wrap gap-2 align-items-center">
          <form method="POST" action="{{ route('console.tenants.extend', $tenant) }}" class="d-flex flex-wrap gap-2">
            @csrf
            @foreach ([7 => '+7 days', 30 => '+30 days', 90 => '+90 days', 365 => '+1 year'] as $n => $l)
              <button name="days" value="{{ $n }}" class="btn btn-sm btn-outline-primary" data-title="Extend validity" data-confirm="Add {{ $n }} days to {{ $tenant->name }}?" data-ok="{{ $l }}">{{ $l }}</button>
            @endforeach
          </form>
          <form method="POST" action="{{ route('console.tenants.extend', $tenant) }}" class="input-group input-group-sm" style="max-width:210px">
            @csrf
            <input type="number" name="days" min="1" max="365" class="form-control" placeholder="Custom days" aria-label="Custom days" required>
            <button class="btn btn-primary">Extend</button>
          </form>
        </div>
      @endif
    </div></div>

    {{-- Payments --}}
    <div class="mp-card mb-3"><div class="mp-card-body">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h2 class="card-title-sm">Payments</h2>
        <div class="d-flex flex-wrap gap-2">
          <span class="status tone-success">₹{{ number_format($summary['paid_total']) }} received · {{ $summary['paid'] }} paid</span>
          @if ($summary['pending'])<span class="status tone-warning">{{ $summary['pending'] }} pending</span>@endif
          @if ($summary['failed'])<span class="status tone-danger">{{ $summary['failed'] }} failed</span>@endif
        </div>
      </div>
      @if ($payments->isEmpty())
        <div class="empty-state py-4"><i class="bi bi-wallet2"></i>No payments for this tenant yet.</div>
      @else
        <div class="table-responsive">
          <table class="table tn-pay table-sm align-middle mb-0">
            <thead><tr><th>Date</th><th>Plan</th><th>Amount</th><th>Status</th><th>Razorpay order</th><th>Razorpay payment</th><th>Period ends</th></tr></thead>
            <tbody>
            @foreach ($payments as $p)
              <tr>
                <td class="text-nowrap">{{ ($p->paid_at ?? $p->created_at)?->format('d M Y') }}<div class="caption">{{ ($p->paid_at ?? $p->created_at)?->format('h:i A') }}</div></td>
                <td class="text-nowrap">{{ $p->plan->name ?? '—' }}<div class="caption">{{ ucfirst((string) $p->billing_cycle) }}</div></td>
                <td class="text-nowrap fw-semibold">₹{{ number_format($p->rupees) }}</td>
                <td><span class="status tone-{{ $payTone[$p->status] ?? 'muted' }}">{{ ucfirst($p->status === 'created' ? 'pending' : $p->status) }}</span>
                  @if ($p->failure_reason)<div class="caption text-danger">{{ $p->failure_reason }}</div>@endif</td>
                <td><span class="tn-id">{{ $p->razorpay_order_id ?? '—' }}</span></td>
                <td class="text-nowrap">
                  @if ($p->razorpay_payment_id)
                    <span class="tn-id">{{ $p->razorpay_payment_id }}</span>
                    <button type="button" class="btn btn-sm btn-link p-0 ms-1 js-copy" data-copy="{{ $p->razorpay_payment_id }}" title="Copy payment id"><i class="bi bi-clipboard"></i></button>
                    <a href="https://dashboard.razorpay.com/app/payments/{{ $p->razorpay_payment_id }}" target="_blank" rel="noopener" class="ms-1" title="Open in Razorpay"><i class="bi bi-box-arrow-up-right"></i></a>
                  @else <span class="caption">—</span> @endif
                </td>
                <td class="text-nowrap">{{ $p->period_ends_at?->format('d M Y') ?? '—' }}</td>
              </tr>
            @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </div></div>

    {{-- Edit --}}
    <div class="mp-card mb-3" id="edit"><div class="mp-card-body">
      <h2 class="card-title-sm mb-3">Edit tenant</h2>
      <form method="POST" action="{{ route('console.tenants.update', $tenant) }}" novalidate>
        @csrf @method('PUT')
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label fw-semibold" for="f-name">Company name</label>
            <input id="f-name" name="name" value="{{ old('name', $tenant->name) }}" maxlength="120" required class="form-control @error('name') is-invalid @enderror">
            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold" for="f-plan">Plan</label>
            <select id="f-plan" name="plan_id" class="form-select @error('plan_id') is-invalid @enderror">
              @foreach ($plans as $p)<option value="{{ $p->id }}" @selected((int) old('plan_id', $tenant->plan_id) === $p->id)>{{ $p->name }}{{ $p->is_free ? ' (free)' : '' }}</option>@endforeach
            </select>
            @error('plan_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <div class="caption mt-1">User and branch limits change as soon as you save.</div>
          </div>
          <div class="col-md-4">
            <label class="form-label fw-semibold" for="f-status">Status</label>
            <select id="f-status" name="status" class="form-select @error('status') is-invalid @enderror">
              @foreach (['active', 'trial', 'expired', 'suspended', 'pending'] as $s)<option value="{{ $s }}" @selected(old('status', $tenant->status) === $s)>{{ ucfirst($s) }}</option>@endforeach
            </select>
            @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
          </div>
          <div class="col-md-4">
            <label class="form-label fw-semibold" for="f-trial">Trial ends</label>
            <input id="f-trial" type="date" name="trial_ends_at" value="{{ old('trial_ends_at', $tenant->trial_ends_at?->format('Y-m-d')) }}" class="form-control @error('trial_ends_at') is-invalid @enderror">
            @error('trial_ends_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <div class="caption mt-1">Needed when status is Trial.</div>
          </div>
          <div class="col-md-4">
            <label class="form-label fw-semibold" for="f-sub">Subscription ends</label>
            <input id="f-sub" type="date" name="subscription_ends_at" value="{{ old('subscription_ends_at', $tenant->subscription_ends_at?->format('Y-m-d')) }}" class="form-control @error('subscription_ends_at') is-invalid @enderror">
            @error('subscription_ends_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <div class="caption mt-1">Needed when a paid tenant is Active.</div>
          </div>
        </div>
        <button class="btn btn-primary mt-3">Save changes</button>
      </form>
    </div></div>
  </div>

  <div class="col-lg-4">
    <div class="mp-card mb-3"><div class="mp-card-body">
      <h2 class="card-title-sm mb-3">Usage</h2>
      <div class="d-flex justify-content-between caption mb-1"><span>Users</span><span class="fw-semibold text-body">{{ $seats }} / {{ $seatMax ?? '∞' }}</span></div>
      <div class="progress mb-3" style="height:6px"><div class="progress-bar {{ $seatMax && $seats >= $seatMax ? 'bg-danger' : '' }}" style="width:{{ $bar($seats, $seatMax) }}%"></div></div>
      <div class="d-flex justify-content-between caption mb-1"><span>Branches</span><span class="fw-semibold text-body">{{ $brs }} / {{ $brMax ?? '∞' }}</span></div>
      <div class="progress" style="height:6px"><div class="progress-bar {{ $brMax && $brs >= $brMax ? 'bg-danger' : '' }}" style="width:{{ $bar($brs, $brMax) }}%"></div></div>
    </div></div>

    <div class="mp-card mb-3"><div class="mp-card-body">
      <h2 class="card-title-sm mb-2">Team ({{ $team->count() }})</h2>
      @forelse ($team as $m)
        <div class="person-row"><div class="person"><div class="avatar">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($m->name ?? '?', 0, 2)) }}</div>
          <div class="min-w-0"><div class="fw-semibold text-truncate">{{ $m->name }}</div><div class="caption text-truncate">{{ $m->email }}</div></div></div>
          @if ($loop->first)<span class="caption">Owner</span>@endif</div>
      @empty <div class="caption">No users yet.</div> @endforelse
    </div></div>

    <div class="mp-card mb-3"><div class="mp-card-body">
      <h2 class="card-title-sm mb-2">Modules in this plan</h2>
      @forelse (($plan?->features ?? []) as $key)<span class="tn-chip">{{ $modules[$key]['label'] ?? $key }}</span>@empty <div class="caption">No modules.</div> @endforelse
    </div></div>

    <div class="mp-card mb-3"><div class="mp-card-body">
      <h2 class="card-title-sm mb-3">Activity</h2>
      @if ($activities->isEmpty())
        <div class="caption">Nothing recorded yet.</div>
      @else
        <ul class="tn-tl">@foreach ($activities as $a)
          <li><div>{{ $a->message }}</div><div class="caption">{{ $a->created_at?->diffForHumans() }}{{ $a->admin?->name ? ' · ' . $a->admin->name : '' }}</div></li>
        @endforeach</ul>
      @endif
    </div></div>

    <div class="danger-zone" id="danger">
      <div class="fw-semibold text-danger mb-1">Delete tenant</div>
      <p class="caption">This permanently removes {{ $tenant->name }}, its {{ $team->count() }} user(s) and {{ $payments->count() }} payment record(s). Type the company name to confirm.</p>
      <form method="POST" action="{{ route('console.tenants.destroy', $tenant) }}">
        @csrf @method('DELETE')
        <input class="form-control mb-2" name="confirm" id="delName" placeholder="{{ $tenant->name }}" autocomplete="off" aria-label="Type the company name to confirm">
        <button class="btn btn-danger btn-sm" id="delBtn" disabled><i class="bi bi-trash me-1"></i>Delete tenant</button>
      </form>
    </div>
  </div>
</div>

@include('superadminconsole.pages.console.tenants._dialog')

<script>
(function () {
  var name = @json($tenant->name), i = document.getElementById('delName'), b = document.getElementById('delBtn');
  i.addEventListener('input', function () { b.disabled = i.value.trim() !== name; });
  document.addEventListener('click', function (e) {
    var c = e.target.closest('.js-copy'); if (!c || !navigator.clipboard) return;
    navigator.clipboard.writeText(c.dataset.copy).then(function () {
      var ic = c.querySelector('i'); ic.className = 'bi bi-check2'; setTimeout(function () { ic.className = 'bi bi-clipboard'; }, 1200);
    });
  });
})();
</script>
@endsection