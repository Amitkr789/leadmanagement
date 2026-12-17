{{-- Module table. Re-rendered by PlanModuleController after every change. --}}
@if ($modules->isEmpty())
  <div class="text-center p-5 mm-none">
    <i class="bi bi-grid-1x2 fs-1 text-muted"></i>
    <h5 class="mt-3">No modules yet</h5>
    <p class="caption">Create your first module, or add the ready-made CRM set (leads, calendar, Gmail, social media and more) in one click.</p>
    <button type="button" class="btn btn-primary js-mod-starter" data-url="{{ route('console.modules.starter') }}"><i class="bi bi-magic me-1"></i>Add CRM starter pack</button>
  </div>
@else
<div class="table-responsive">
  <table class="table align-middle mb-0 mm-table">
    <thead>
      <tr>
        <th style="width: 40px;"><input type="checkbox" class="form-check-input" id="modCheckAll" aria-label="Select all"></th>
        <th>Module</th>
        <th>Key</th>
        <th>Availability</th>
        <th>Used in</th>
        <th class="text-center">Active</th>
        <th class="text-end">Actions</th>
      </tr>
    </thead>
    <tbody>
      @foreach ($modules as $m)
        @php($used = $m->used_in ?? collect())
        @php($st = $m->status ?: 'live')
        <tr class="js-mod-row"
            data-search="{{ mb_strtolower($m->label . ' ' . $m->key . ' ' . $m->description) }}"
            data-active="{{ $m->is_active ? 1 : 0 }}"
            data-status="{{ $st }}"
            data-int="{{ $m->is_integration ? 1 : 0 }}">
          <td>
            <input type="checkbox" class="form-check-input js-mod-check" value="{{ $m->id }}"
                   aria-label="Select {{ $m->label }}" @disabled($used->count() > 0)
                   title="{{ $used->count() ? 'Used in a plan, cannot be deleted' : 'Select' }}">
          </td>
          <td>
            <div class="d-flex align-items-center gap-3">
              <span class="mm-tile" @if ($m->is_integration && $m->brand_bg) style="background: {{ $m->brand_bg }}; color: {{ $m->brand_fg ?: '#4338CA' }}" @endif><i class="bi {{ $m->icon }}"></i></span>
              <div>
                <div class="fw-semibold">
                  {{ $m->label }}
                  @if ($m->is_integration)<span class="mm-chip ms-1" title="Shown in the Integrations hub"><i class="bi bi-plug"></i>{{ config('integrations.categories.' . ($m->integration_category ?: 'other') . '.0', 'Integration') }}</span>@endif
                </div>
                <div class="caption">{{ $m->description ?: 'No description' }}</div>
              </div>
            </div>
          </td>
          <td><code class="mm-key">{{ $m->key }}</code></td>
          <td>
            <div class="dropdown">
              <button type="button" class="btn btn-sm btn-light border dropdown-toggle mm-avail {{ $st }}" data-bs-toggle="dropdown" aria-expanded="false">
                <span class="mm-dot"></span>{{ \App\Models\PlanModule::STATUSES[$st] ?? 'Live' }}
              </button>
              <ul class="dropdown-menu shadow-sm">
                @foreach (\App\Models\PlanModule::STATUSES as $k => $lbl)
                  <li><button type="button" class="dropdown-item js-mod-avail {{ $st === $k ? 'active' : '' }}" data-status="{{ $k }}" data-url="{{ route('console.modules.availability', $m) }}">{{ $lbl }}</button></li>
                @endforeach
              </ul>
            </div>
          </td>
          <td>
            @if ($used->count())
              <span class="status tone-primary" title="{{ $used->implode(', ') }}">{{ $used->count() }} {{ Str::plural('plan', $used->count()) }}</span>
            @else
              <span class="caption">Not used</span>
            @endif
          </td>
          <td class="text-center">
            <div class="form-check form-switch d-inline-block m-0">
              <input class="form-check-input js-mod-status" type="checkbox" role="switch"
                     data-url="{{ route('console.modules.status', $m) }}"
                     aria-label="Active: {{ $m->label }}" @checked($m->is_active)>
            </div>
          </td>
          <td class="text-end text-nowrap">
            <button type="button" class="btn btn-sm btn-light border js-mod-open" title="Edit module"
                    data-update-url="{{ route('console.modules.update', $m) }}"
                    data-module="{{ json_encode($m->only(['key', 'label', 'description', 'icon', 'is_active', 'status', 'is_integration', 'integration_category', 'integration_provider', 'brand_bg', 'brand_fg'])) }}">
              <i class="bi bi-pencil"></i>
            </button>
            <button type="button" class="btn btn-sm btn-light border text-danger js-mod-delete" title="Delete module"
                    data-url="{{ route('console.modules.destroy', $m) }}"
                    data-name="{{ $m->label }}" data-used="{{ $used->count() }}">
              <i class="bi bi-trash"></i>
            </button>
          </td>
        </tr>
      @endforeach
    </tbody>
  </table>
</div>

<div class="text-center p-5 d-none js-mod-empty">
  <i class="bi bi-search fs-1 text-muted"></i>
  <h5 class="mt-3">No modules found</h5>
  <p class="caption mb-0">Try a different search or filter.</p>
</div>
@endif