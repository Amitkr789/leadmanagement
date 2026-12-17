{{-- Reusable Gmail-style mail composer.  Put this ONCE in layouts/app.blade.php (just before </body>):

         @include('partials.mail-composer')

     It loads its CSS + JS only when the workspace plan includes the "integrations" module and renders nothing otherwise.
     Then, on ANY page:   LFMail.open({ to: 'a@b.com', subject: 'Hello', lead_id: 12 })
     or declaratively:    <button data-lf-mail="a@b.com" data-lf-lead="12">Email</button>
     (see partials/mail-button.blade.php for a ready-made button). --}}
@if (\App\Support\Modules::enabled(\App\Support\Modules::INTEGRATIONS))
<link rel="stylesheet" href="{{ asset('assets/css/lf-mail-composer.css') }}?v=1">
<script>
  window.LF_MAIL_CONFIG = {
    csrf: @json(csrf_token()),
    routes: {
      accounts: @json(route('integrations.mail.accounts')),
      send:     @json(route('integrations.mail.send')),
      hub:      @json(route('integrations.index')),
      contacts: @json(\Illuminate\Support\Facades\Route::has('leads.contacts.search') ? route('leads.contacts.search') : null)
    }
  };
</script>
<script src="{{ asset('assets/js/lf-mail-composer.js') }}?v=1" defer></script>
@endif