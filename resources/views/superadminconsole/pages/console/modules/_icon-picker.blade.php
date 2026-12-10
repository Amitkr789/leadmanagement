{{-- Searchable, grouped icon picker. Each form's JS reacts to clicks on .pf-icon-btn and typing in .pf-icon-search. --}}
<div class="pf-icon-picker">
  <input type="search" class="form-control form-control-sm pf-icon-search mb-2" placeholder="Search icons: gmail, calendar, instagram, call..." aria-label="Search icons" autocomplete="off">
  <div class="pf-icon-scroll">
    @foreach (\App\Models\PlanModule::ICON_GROUPS as $group => $icons)
      <div class="pf-icon-group">
        <div class="pf-icon-group-title">{{ $group }}</div>
        <div class="pf-icons">
          @foreach ($icons as $icon => $tags)
            <button type="button" class="pf-icon-btn" data-icon="{{ $icon }}" data-tags="{{ $icon }} {{ $tags }}" title="{{ $tags }}" aria-label="{{ $icon }}"><i class="bi {{ $icon }}"></i></button>
          @endforeach
        </div>
      </div>
    @endforeach
    <div class="caption text-center py-3 d-none pf-icon-none">No icon matches that search.</div>
  </div>
</div>