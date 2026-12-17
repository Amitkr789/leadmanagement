{{-- ============================================================================
     Plan status card. In your sidebar file add this ONE line just above  <div class="sb-footer">  :

         @include('layouts.partials.sidebar-plan-card')

     It uses $sbTenant and $sbSuper from the @php block.
     ============================================================================ --}}
@if (! empty($sbTenant))
@php
    $pcPlan   = $sbTenant->plan;
    $pcUsable = $sbTenant->isUsable();
    $pcDays   = $sbTenant->daysLeft();
    $pcPct    = null;

    if (! $pcUsable) {
        $pcTone = 'danger';
        $pcTitle = $sbTenant->status === 'suspended' ? 'Account suspended' : 'No active plan';
        $pcSub = $sbTenant->isExpired() ? 'Your plan has expired' : 'Choose a plan to unlock modules';
        $pcCta = $sbTenant->status === 'suspended' ? null : 'Choose a plan';
        $pcIcon = 'exclamation-triangle-fill';
    } elseif ($sbTenant->status === 'trial') {
        $pcTone = ($pcDays ?? 0) <= 3 ? 'warn' : 'trial';
        $pcTitle = ($pcPlan?->name ?? 'Plan') . ' trial';
        $pcSub = $pcDays . ' ' . \Illuminate\Support\Str::plural('day', $pcDays) . ' left';
        $pcPct = $pcPlan && $pcPlan->trial_days ? min(100, max(0, round($pcDays / $pcPlan->trial_days * 100))) : null;
        $pcCta = 'Choose a plan';
        $pcIcon = 'hourglass-split';
    } elseif ($pcPlan?->is_free) {
        $pcTone = 'free';
        $pcTitle = ($pcPlan->name ?? 'Free') . ' plan';
        $pcSub = 'Free forever';
        $pcCta = 'Upgrade';
        $pcIcon = 'gift';
    } else {
        $pcTone = ($pcDays ?? 99) <= 7 ? 'warn' : 'ok';
        $pcTitle = ($pcPlan?->name ?? 'Plan') . ' plan';
        $pcSub = $pcDays === null ? 'Active' : (($pcDays <= 7 ? 'Renews in ' : '') . ($pcDays <= 7 ? $pcDays . ' ' . \Illuminate\Support\Str::plural('day', $pcDays) : 'Renews ' . $sbTenant->subscription_ends_at->format('d M')));
        $pcCta = ($pcDays ?? 99) <= 7 ? 'Renew' : null;
        $pcIcon = 'patch-check-fill';
    }
    $pcHref = $sbSuper ? url('admin/plan') : null;
@endphp

<style>
  .sb-plan { margin: 0 12px 10px; border-radius: 12px; padding: 11px 12px; background: rgba(255,255,255,.05); border: 1px solid rgba(255,255,255,.08); color: #fff; }
  .sb-plan-row { display: flex; align-items: center; gap: 10px; color: inherit; text-decoration: none; min-width: 0; outline: 0; border-radius: 8px; }
  a.sb-plan-row:focus-visible { box-shadow: 0 0 0 2px rgba(129,140,248,.8); }
  .sb-plan-ic { width: 30px; height: 30px; border-radius: 9px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; font-size: 14px; background: rgba(129,140,248,.2); color: #C7D2FE; }
  .sb-plan-txt { min-width: 0; line-height: 1.3; }
  .sb-plan-t { font-size: 13px; font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .sb-plan-s { font-size: 11.5px; color: var(--sidebar-text); }
  .sb-plan-bar { height: 5px; border-radius: 99px; background: rgba(255,255,255,.1); overflow: hidden; margin-top: 9px; }
  .sb-plan-bar > span { display: block; height: 100%; border-radius: 99px; background: #818CF8; }
  .sb-plan-cta { display: block; margin-top: 10px; text-align: center; font-size: 12.5px; font-weight: 700; color: #fff; background: var(--primary-light); border-radius: 8px; padding: 7px 10px; text-decoration: none; transition: background .12s; }
  .sb-plan-cta:hover { background: #7C7FF4; color: #fff; }
  .sb-plan-cta:focus-visible { outline: 2px solid #C7D2FE; outline-offset: 2px; }
  .sb-plan.danger { border-color: rgba(248,113,113,.4); background: rgba(220,38,38,.12); }
  .sb-plan.danger .sb-plan-ic { background: rgba(248,113,113,.2); color: #FCA5A5; }
  .sb-plan.danger .sb-plan-cta { background: #DC2626; }
  .sb-plan.warn .sb-plan-ic { background: rgba(251,191,36,.2); color: #FCD34D; }
  .sb-plan.warn .sb-plan-bar > span { background: #FBBF24; }
  .sb-plan.ok .sb-plan-ic, .sb-plan.free .sb-plan-ic { background: rgba(52,211,153,.18); color: #6EE7B7; }
  @media (min-width: 992px) {
    body.sb-rail .sb-plan { margin: 0 12px 10px; padding: 8px 0; background: transparent; border-color: transparent; }
    body.sb-rail .sb-plan-row { justify-content: center; }
    body.sb-rail .sb-plan-txt, body.sb-rail .sb-plan-bar, body.sb-rail .sb-plan-cta { display: none; }
  }
</style>

<div class="sb-plan {{ $pcTone }}" role="status" aria-label="Plan status: {{ $pcTitle }}, {{ $pcSub }}">
  @if ($pcHref)
    <a class="sb-plan-row" href="{{ $pcHref }}" data-tip="{{ $pcTitle }}: {{ $pcSub }}">
  @else
    <div class="sb-plan-row" data-tip="{{ $pcTitle }}: {{ $pcSub }}">
  @endif
      <span class="sb-plan-ic"><i class="bi bi-{{ $pcIcon }}" aria-hidden="true"></i></span>
      <span class="sb-plan-txt"><span class="sb-plan-t d-block">{{ $pcTitle }}</span><span class="sb-plan-s d-block">{{ $pcSub }}</span></span>
  @if ($pcHref)
    </a>
  @else
    </div>
  @endif

  @if ($pcPct !== null)
    <div class="sb-plan-bar" aria-hidden="true"><span style="width: {{ $pcPct }}%"></span></div>
  @endif

  @if ($pcCta && $pcHref)
    <a class="sb-plan-cta" href="{{ $pcHref }}">{{ $pcCta }}</a>
  @elseif (! $pcUsable && $sbTenant->status !== 'suspended')
    <div class="sb-plan-s mt-2">Ask your company admin to choose a plan.</div>
  @endif
</div>
@endif