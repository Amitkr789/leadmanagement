<!doctype html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>@yield('title', 'LeadFlow CRM')</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="assets/css/style.css" rel="stylesheet">
<link href="{{ asset('assets/css/style.css') }}" rel="stylesheet">
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
@vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body data-page="dashboard">
  <div class="app-shell">

@include('partials.sidebar')
@include('partials.activity-assets')
@include('partials.task-window')
@yield('content')
@include('partials.models')
</div>
<div class="toast-container position-fixed bottom-0 end-0 p-3" id="toastStack" style="z-index:1080"></div>
<script>
  /* Config for public/assets/js/lf-notifications.js (reminder alarm, notification bell, task notifications).
     Without it the alarm silently does nothing — keep it in the layout so a sidebar change can't switch it off. */
  window.GLOBAL_REMINDER_CONFIG = {
    csrfToken: '{{ csrf_token() }}',
    routes: {
      reminderCheck:   '{{ route('leads.reminders.check') }}',
      reminderStatus:  '{{ url('admin/leads/reminders') }}/__ID__/status',
      reminderUpdate:  '{{ url('admin/leads/reminders') }}/__ID__',
      reminderRead:    '{{ url('admin/leads/reminders') }}/__ID__/read',
      reminderReadAll: '{{ url('admin/leads/reminders/read-all') }}',
      leadsPage:       '{{ url('admin/leads') }}',
      remindersPage:   '{{ url('admin/reminders') }}',
    }
  };
  window.TASK_NOTIF_CONFIG = {
    csrfToken: '{{ csrf_token() }}',
    routes: {
      check: '{{ route('tasks.notifications.check') }}',
      read:  '{{ route('tasks.notifications.read') }}',
      tasksPage: '{{ url('admin/tasks') }}',
    }
  };
</script>
<script>
  $.ajaxSetup({
    headers: {
        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
    }
});
  $('#logoutBtn').on('click', function (e) {
  e.preventDefault();
  $.post($('#logoutForm').attr('action'), function (res) {
    window.location.href = res.redirect;
  });
});
  /* The reminder alarm + task notifications now live in public/assets/js/lf-notifications.js (loaded below). */
document.addEventListener("DOMContentLoaded", () => {

    const search = document.getElementById("sidebarMenuSearch");
    const nav = document.querySelector(".sidebar-nav");

    if (!search || !nav) return;

    const links = [...nav.querySelectorAll(".nav-link")];
    const labels = [...nav.querySelectorAll(".sidebar-section-label")];

    function filterMenu() {

        const keyword = search.value.trim().toLowerCase();

        // Hide all section labels initially
        labels.forEach(label => label.style.display = "none");

        links.forEach(link => {

            const text = link.textContent.toLowerCase();

            if (keyword === "" || text.includes(keyword)) {
                link.style.display = "";
            } else {
                link.style.display = "none";
            }
        });

        // Show section label only if it has visible menu below it
        labels.forEach(label => {

            let next = label.nextElementSibling;
            let visible = false;

            while (next && !next.classList.contains("sidebar-section-label")) {

                if (next.classList.contains("nav-link") && next.style.display !== "none") {
                    visible = true;
                    break;
                }

                next = next.nextElementSibling;
            }

            label.style.display = visible ? "" : "none";
        });

        // If search empty, show all labels
        if (keyword === "") {
            labels.forEach(label => label.style.display = "");
        }
    }

    search.addEventListener("input", filterMenu);

});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script src="{{ asset('assets/js/dashboard.js') }}"></script>
<script src="{{ asset('assets/js/shared.js') }}"></script>
<script src="{{ asset('assets/js/lf-notifications.js') }}?v=1"></script>
{{-- Reusable mail composer: loads its CSS/JS only when the plan includes the "integrations" module --}}
@include('partials.mail-composer')
</body>
</html>