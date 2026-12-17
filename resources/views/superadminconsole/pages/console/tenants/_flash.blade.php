{{-- resources/views/superadminconsole/pages/console/tenants/_flash.blade.php --}}
@if (session('success'))
  <div class="alert alert-success d-flex gap-2 align-items-start" role="status"><i class="bi bi-check-circle-fill"></i><div>{{ session('success') }}</div></div>
@endif
@if (session('error'))
  <div class="alert alert-danger d-flex gap-2 align-items-start" role="alert"><i class="bi bi-x-circle-fill"></i><div>{{ session('error') }}</div></div>
@endif
@if (session('warning_list'))
  <div class="alert alert-warning" role="alert">
    <div class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i>Some tenants were skipped</div>
    <ul class="mb-0 ps-3">@foreach (session('warning_list') as $w)<li>{{ $w }}</li>@endforeach</ul>
  </div>
@endif
@if ($errors->any())
  <div class="alert alert-danger" role="alert"><ul class="mb-0 ps-3">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif