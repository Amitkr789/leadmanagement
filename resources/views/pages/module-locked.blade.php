@extends('layouts.app')
@section('title', ($comingSoon ?? false) ? 'Coming soon | Leadfrost' : 'Not in your plan | Leadfrost')

@section('content')
@php
    $keys   = $moduleKeys ?? [];
    $soon   = $comingSoon ?? false;
    $tenant = auth('admin')->user()?->tenant;
    $mine   = $tenant?->plan?->name;
    // Plans that include this module, so the page can say exactly where to get it.
    $offers = \App\Models\Plan::active()->orderBy('sort_order')->get()
        ->filter(fn ($p) => count(array_intersect($keys, $p->features ?? [])) > 0)
        ->reject(fn ($p) => $tenant && $tenant->isUsable() && $p->id === $tenant->plan_id)
        ->values();
@endphp

<style>
  .page-content:has(.lk-wrap) { padding-bottom: 28px; }
  .lk-wrap { max-width: 760px; margin: 28px auto 0; }
  .lk-card { background: var(--card-bg); border: 1px solid var(--border); border-radius: 16px; box-shadow: var(--shadow-sm); overflow: hidden; }
  .lk-hero { text-align: center; padding: 44px 28px 30px; background: linear-gradient(180deg, var(--primary-50), #fff 80%); }
  .lk-ic { width: 72px; height: 72px; border-radius: 22px; background: #fff; color: var(--primary); font-size: 32px; display: inline-flex; align-items: center; justify-content: center; box-shadow: 0 8px 22px rgba(var(--primary-rgb), .18); margin-bottom: 18px; }
  .lk-hero h1 { font-size: 22px; margin: 0 0 6px; }
  .lk-hero p { color: var(--text-muted); font-size: 14px; margin: 0 auto; max-width: 440px; }
  .lk-actions { display: flex; justify-content: center; gap: 10px; flex-wrap: wrap; margin-top: 22px; }
  .lk-create { display: inline-flex; align-items: center; gap: 8px; border: 0; border-radius: 11px; padding: 10px 18px; font-weight: 700; font-size: 14px; color: #fff; text-decoration: none; background: linear-gradient(135deg, var(--primary), var(--primary-light)); box-shadow: 0 6px 16px rgba(var(--primary-rgb), .26); transition: transform .12s, box-shadow .12s; }
  .lk-create:hover { transform: translateY(-1px); box-shadow: 0 10px 22px rgba(var(--primary-rgb), .32); color: #fff; }
  .lk-sec { padding: 20px 24px 24px; border-top: 1px solid var(--border); }
  .lk-lbl { font-size: 11px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: var(--text-muted); margin-bottom: 12px; }
  .lk-offer { display: flex; align-items: center; gap: 12px; padding: 12px 14px; border: 1px solid var(--border); border-radius: 12px; margin-bottom: 10px; background: #FBFBFE; }
  .lk-offer:last-child { margin-bottom: 0; }
  .lk-offer .ic { width: 38px; height: 38px; border-radius: 11px; background: var(--primary-50); color: var(--primary); display: flex; align-items: center; justify-content: center; font-size: 17px; flex-shrink: 0; }
  .lk-offer b { display: block; font-size: 14px; }
  .lk-offer small { color: var(--text-muted); font-size: 12.5px; }
  .lk-offer .go { margin-left: auto; }
</style>

<div class="page-content">
<div class="lk-wrap">
  <div class="lk-card">
    <div class="lk-hero">
      <div class="lk-ic"><i class="bi bi-{{ $soon ? 'hourglass-split' : 'lock' }}"></i></div>
      @if ($soon)
        <h1>{{ $moduleName }} is coming soon</h1>
        <p>We are still building this module. It will appear here as soon as it goes live. Nothing else is needed from your side.</p>
      @else
        <h1>{{ $moduleName }} is not in your plan</h1>
        <p>@if ($mine) Your <b>{{ $mine }}</b> plan does not include this module. @else Your company does not have a plan that includes this module. @endif
          @if ($isSuper) Upgrade to unlock it. @else Ask your company admin to upgrade the plan. @endif</p>
      @endif
      <div class="lk-actions">
        <a href="{{ url('admin') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Back to dashboard</a>
        @if ($isSuper && ! $soon)<a href="{{ route('workspace.plan') }}#plans" class="lk-create"><i class="bi bi-stars"></i>See plans</a>@endif
      </div>
    </div>

    @if ($isSuper && ! $soon && $offers->count())
      <div class="lk-sec">
        <div class="lk-lbl">Available in</div>
        @foreach ($offers as $p)
          <div class="lk-offer">
            <div class="ic"><i class="bi bi-{{ $p->is_free ? 'gift' : ($p->is_popular ? 'stars' : 'building') }}"></i></div>
            <div><b>{{ $p->name }}</b><small>{{ $p->is_free ? 'Free' : '₹' . number_format($p->monthly_price) . ' / month' }}@if ($p->hasTrial()) · {{ $p->trial_days }}-day free trial @endif</small></div>
            <a class="btn btn-sm btn-outline-primary go" href="{{ route('workspace.plan') }}#plans">View</a>
          </div>
        @endforeach
      </div>
    @endif
  </div>
</div>
</div>
@endsection