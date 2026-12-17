{{-- Reusable Notes & Follow-ups.  Put this ONCE in layouts/app.blade.php (just before </body>, next to the mail composer):

         @include('partials.activity-assets')

     Then on ANY page:
         @include('partials.activity-panel', ['type' => 'deal', 'id' => $deal->id])    (list of notes + follow-ups)
         <button data-lf-note="deal:12">Add note</button>                               (opens the floating composer)
         <button data-lf-followup="contact:12">Follow-up</button>
     or from JS:  LFActivity.compose({ subject_type: 'company', subject_id: 3, mode: 'note' }) --}}
@once
<link rel="stylesheet" href="{{ asset('assets/css/lf-activity.css') }}?v=3">
<script>
  window.LF_ACTIVITY_CONFIG = {
    csrf: @json(csrf_token()),
    routes: {
      index:   @json(route('activities.index')),
      context: @json(route('activities.context')),
      store:   @json(route('activities.store')),
      update:  @json(url('admin/activities') . '/__ID__'),
      status:  @json(url('admin/activities') . '/__ID__/status'),
      destroy: @json(url('admin/activities') . '/__ID__')
    }
  };
</script>
<script src="{{ asset('assets/js/lf-activity.js') }}?v=3" defer></script>
@endonce