{{-- resources/views/superadminconsole/pages/console/trials/index.blade.php --}}
@extends('superadminconsole.layouts.app')
@section('title', 'Free Plan & Onboarding')
@section('active', 'trials')
@section('content')
@php
  $kpis = [
    ['Free-plan companies', $counts['all'],       'bi-gift',          'success'],
    ['Joined in 7 days',    $counts['new'],       'bi-stars',         'info'],
    ['Suspended',           $counts['suspended'], 'bi-pause-circle',  'warning'],
    ['Upgraded this month', $paidThisMonth,       'bi-patch-check',   'success'],
  ];
  $tabs = ['all' => 'All', 'new' => 'New (7 days)', 'suspended' => 'Suspended'];
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <div>
    <h1 class="page-title">Free Plan &amp; Onboarding</h1>
    <div class="caption">Companies on the free plan and how set up they are. Click a company for full details.</div>
  </div>
  <a href="{{ route('console.companies.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Add Company</a>
</div>

@include('superadminconsole.pages.console.tenants._flash')

<div class="row g-3 mb-4">
  @foreach ($kpis as [$l, $v, $i, $t])
    <div class="col-6 col-xl-3"><div class="mp-card kpi"><div class="kpi-icon tone-{{ $t }}"><i class="bi {{ $i }}"></i></div><div><div class="kpi-value">{{ $v }}</div><div class="kpi-label">{{ $l }}</div></div></div></div>
  @endforeach
</div>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <ul class="nav nav-pills gap-1">
    @foreach ($tabs as $k => $label)
      <li class="nav-item"><a class="nav-link {{ $filter === $k ? 'active' : 'bg-white border' }}" href="{{ route('console.trials.index', ['filter' => $k]) }}">{{ $label }} <span class="ms-1 opacity-75">{{ $counts[$k] }}</span></a></li>
    @endforeach
  </ul>
  <form method="GET" class="position-relative" style="min-width:240px">
    <input type="hidden" name="filter" value="{{ $filter }}">
    <i class="bi bi-search position-absolute top-50 translate-middle-y ms-3 text-muted"></i>
    <input type="search" name="q" value="{{ $search }}" class="form-control ps-5" placeholder="Search company or owner" aria-label="Search">
  </form>
</div>

<div class="row g-3">
  @forelse ($companies as $t)
    @php
      $steps = ['Admin account' => $t->admins_count > 0, 'Team invited' => $t->admins_count > 1];
      $done  = count(array_filter($steps));
      $own   = $owners[$t->id] ?? null;
      $show  = route('console.tenants.show', $t);
      $susp  = $t->isSuspended();
    @endphp
    <div class="col-md-6 col-xl-4">
      <div class="mp-card h-100"><div class="mp-card-body d-flex flex-column">
        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
          <div class="min-w-0">
            <a href="{{ $show }}" class="fw-semibold text-reset text-decoration-none">{{ $t->name }}</a>
            <div class="caption text-truncate">{{ $own->email ?? 'No admin yet' }}</div>
            <div class="caption">{{ $t->plan->name ?? 'Free' }} · joined {{ $t->created_at?->format('d M Y') }}</div>
          </div>
          <span class="status tone-{{ $susp ? 'warning' : 'success' }} flex-none">{{ $susp ? ucfirst($t->status) : 'Free plan' }}</span>
        </div>

        <div class="progress mb-1" style="height:6px" role="progressbar" aria-label="Onboarding progress" aria-valuenow="{{ $done }}" aria-valuemin="0" aria-valuemax="{{ count($steps) }}">
          <div class="progress-bar {{ $done === count($steps) ? 'bg-success' : '' }}" style="width:{{ round(100 * $done / count($steps)) }}%"></div>
        </div>
        <div class="caption mb-2">Onboarding {{ $done }}/{{ count($steps) }}</div>
        <div class="d-flex flex-wrap gap-1 mb-3">
          @foreach ($steps as $label => $ok)
            <span class="status tone-{{ $ok ? 'success' : 'warning' }}"><i class="bi bi-{{ $ok ? 'check2' : 'circle' }}"></i> {{ $label }}</span>
          @endforeach
        </div>

        <div class="d-flex flex-wrap gap-2 mt-auto">
          <a href="{{ $show }}" class="btn btn-sm btn-primary"><i class="bi bi-eye me-1"></i>View details</a>
          <a href="{{ $show }}#edit" class="btn btn-sm btn-outline-primary"><i class="bi bi-rocket-takeoff me-1"></i>Upgrade plan</a>
        </div>
      </div></div>
    </div>
  @empty
    <div class="col-12"><div class="mp-card"><div class="empty-state"><i class="bi bi-gift"></i>No free-plan companies here.
      <div class="mt-2"><a href="{{ route('console.companies.create') }}" class="btn btn-primary btn-sm">+ Add Company</a></div></div></div></div>
  @endforelse
</div>

@if ($companies->hasPages())<div class="mt-3">{{ $companies->links('pagination::bootstrap-5') }}</div>@endif
@endsection