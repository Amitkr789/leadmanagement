@extends('superadminconsole.layouts.app')
@section('title', 'Modules')
@section('active', 'modules')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <div>
    <h1 class="page-title">Modules</h1>
    <div class="caption">Features that can be included in a plan. Set each one Live, Beta or Coming soon, and choose which appear in the Integrations hub.</div>
  </div>
  <div class="d-flex gap-2">
    <a href="{{ route('console.plans.index') }}" class="btn btn-light border"><i class="bi bi-tags me-1"></i>Plans</a>
    <button type="button" class="btn btn-light border js-mod-starter" data-url="{{ route('console.modules.starter') }}"><i class="bi bi-magic me-1"></i>Add CRM starter pack</button>
    <button type="button" class="btn btn-primary js-mod-open"><i class="bi bi-plus-lg me-1"></i>New module</button>
  </div>
</div>

<div class="mp-card mb-3">
  <div class="mp-card-body py-3 d-flex flex-wrap align-items-center gap-3">
    <div class="input-group" style="max-width: 320px;">
      <span class="input-group-text"><i class="bi bi-search"></i></span>
      <input type="search" id="moduleSearch" class="form-control" placeholder="Search modules" aria-label="Search modules">
    </div>
    <div class="d-flex flex-wrap gap-2" id="moduleFilters">
      <button type="button" class="pf-chip active" data-filter="all">All <span class="n"></span></button>
      <button type="button" class="pf-chip" data-filter="integration">Integrations <span class="n"></span></button>
      <button type="button" class="pf-chip" data-filter="soon">Coming soon <span class="n"></span></button>
      <button type="button" class="pf-chip" data-filter="beta">Beta <span class="n"></span></button>
      <button type="button" class="pf-chip" data-filter="inactive">Switched off <span class="n"></span></button>
    </div>
  </div>
</div>

<div class="mp-card overflow-hidden">
  <div class="mm-bulk d-none" id="modBulk">
    <span><strong class="js-bulk-count">0</strong> selected</span>
    <div class="dropdown">
      <button type="button" class="btn btn-sm btn-light border dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-flag me-1"></i>Set availability</button>
      <ul class="dropdown-menu shadow-sm">
        @foreach (\App\Models\PlanModule::STATUSES as $k => $lbl)
          <li><button type="button" class="dropdown-item js-bulk-avail" data-status="{{ $k }}" data-url="{{ route('console.modules.bulkAvailability') }}">{{ $lbl }}</button></li>
        @endforeach
      </ul>
    </div>
    <button type="button" class="btn btn-sm btn-outline-danger js-mod-bulk-delete" data-url="{{ route('console.modules.bulk') }}"><i class="bi bi-trash me-1"></i>Delete selected</button>
    <button type="button" class="btn btn-sm btn-light border js-bulk-clear">Clear</button>
  </div>
  <div id="moduleList">@include('superadminconsole.pages.console.modules._list')</div>
</div>

<div class="caption mt-3">
  <i class="bi bi-info-circle me-1"></i>
  <b>Coming soon</b> modules can be added to plans and are shown to customers with a "Soon" tag, but nobody can use them until you set them Live.
  Switching a module off only hides it from new plans. A module's key never changes, so renaming is always safe.
</div>

@include('superadminconsole.pages.console.modules._modal')
@endsection

@push('scripts')
<script src="{{ asset('js/module-manager.js') }}"></script>
@endpush