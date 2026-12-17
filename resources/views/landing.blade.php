@php
  $modules = [
    ['people', 'Leads', 'Track every enquiry from first contact to closed deal.'],
    ['person-lines-fill', 'Contacts', 'One record per person, with their leads and tasks.'],
    ['buildings', 'Companies', 'Group contacts and leads under their company.'],
    ['kanban', 'Deals', 'Bigger sales with stages and values.'],
    ['check2-square', 'Tasks', 'Assign work with checklists, comments and files.'],
    ['bell', 'Follow-up reminders', 'Alerts when a follow-up is due.'],
    ['megaphone', 'Meta lead ads', 'Bring Facebook and Instagram leads in.'],
    ['envelope', 'Email', 'Connect Gmail or Outlook and email from any record.'],
    ['box-seam', 'Inventory', 'Products, stock and dealers.'],
    ['life-preserver', 'Support tickets', 'Track customer issues until they’re solved.'],
    ['calendar3', 'Calendar', 'Meetings and visits on one calendar.'],
    ['speedometer2', 'Dashboards', 'Live numbers for leads and follow-ups.'],
  ];
  $google = '<svg class="lf-gico" viewBox="0 0 48 48" width="20" height="20" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/><path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/></svg>';
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>LeadFrost – Know which leads are hot before they go cold</title>
<meta name="description" content="LeadFrost keeps your leads, contacts, follow-ups and tasks in one workspace, so your team always knows who to call next. Sign in with Google and start.">
<link rel="canonical" href="{{ url('/') }}">
<meta property="og:title" content="LeadFrost – Know which leads are hot before they go cold">
<meta property="og:description" content="Leads, contacts, follow-ups and tasks in one workspace. Sign in with Google and start.">
<meta property="og:type" content="website">
<meta property="og:url" content="{{ url('/') }}">
<meta name="theme-color" content="#2D3E50">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500;12..96,700;12..96,800&family=Instrument+Sans:wght@400;500;600&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="{{ asset('assets/css/landing.css') }}?v=2" rel="stylesheet">
</head>
<body>
<a class="lf-skip" href="#main">Skip to content</a>

{{-- ============================ NAV ============================ --}}
<header class="lf-nav" id="nav">
  <div class="lf-wrap lf-nav-in">
    <a class="lf-brand" href="{{ url('/') }}" aria-label="LeadFrost home"><img src="{{ asset('assets/images/leadfrost-logo-white.svg') }}" alt="LeadFrost" height="30"></a>
    <nav class="lf-links" id="navLinks" aria-label="Main">
      <a href="#product">Product</a>
      <a href="#modules">Modules</a>
      <a href="#teams">For teams</a>
      <a href="#faq">FAQ</a>
      @guest('admin')
        <a class="lf-m-cta" href="{{ route('google.redirect') }}">Continue with Google</a>
      @endguest
    </nav>
    <div class="lf-nav-cta">
      @auth('admin')
        <a class="lf-btn lf-btn-primary" href="{{ route('dashboard') }}">Open workspace</a>
      @else
        <a class="lf-btn lf-btn-ghost" href="{{ route('login') }}">Sign in</a>
        <a class="lf-btn lf-btn-primary" href="{{ route('google.redirect') }}">Get started</a>
      @endauth
    </div>
    <button class="lf-burger" id="burger" type="button" aria-label="Open menu" aria-expanded="false" aria-controls="navLinks"><i class="bi bi-list"></i></button>
  </div>
</header>

<main id="main">

{{-- ============================ HERO ============================ --}}
<section class="lf-hero">
  <div class="lf-wrap lf-hero-in">
    <div class="lf-hero-copy">
      <h1>Know which leads are hot before they go cold.</h1>
      <p class="lf-lead">LeadFrost keeps your leads, contacts, follow-ups and tasks in one workspace, so your team always knows who to call next.</p>
      <div class="lf-hero-cta">
        @auth('admin')
          <a class="lf-btn lf-btn-primary lf-btn-lg" href="{{ route('dashboard') }}">Open workspace</a>
        @else
          <a class="lf-btn lf-btn-google lf-btn-lg" href="{{ route('google.redirect') }}">{!! $google !!}Continue with Google</a>
          <a class="lf-btn lf-btn-ghost lf-btn-lg" href="{{ route('login') }}">Sign in with email</a>
        @endauth
      </div>
      <p class="lf-note">Made for sales teams that live on calls, follow-ups and site visits.</p>
    </div>

    <div class="lf-stage" aria-label="Animated example of a lead moving through the pipeline">
      <div class="lf-window" id="board">
        <div class="lf-win-bar">
          <b>Pipeline</b><span class="lf-win-sub">This month</span>
          <span class="lf-spacer"></span>
          <button class="lf-replay" id="replay" type="button" aria-label="Replay the animation"><i class="bi bi-arrow-counterclockwise"></i>Replay</button>
        </div>
        <div class="lf-cols">
          <div class="lf-col" data-col="cold"><div class="lf-col-h"><i class="lf-dot t-cold"></i><b>Cold</b><span class="lf-count" data-count>2</span></div><div class="lf-col-sum" data-sum></div><div class="lf-cards" data-cards>
            <article class="lf-card" data-temp="cold" data-val="145000"><b>Imran Shaikh</b><span>Solar inverter 3 kW</span><footer><em>₹1,45,000</em><i class="lf-av">AV</i></footer></article>
            <article class="lf-card" data-temp="cold" data-val="92000"><b>Kavita Joshi</b><span>EV scooter</span><footer><em>₹92,000</em><i class="lf-av">AK</i></footer></article>
          </div></div>
          <div class="lf-col" data-col="warm"><div class="lf-col-h"><i class="lf-dot t-warm"></i><b>Warm</b><span class="lf-count" data-count>2</span></div><div class="lf-col-sum" data-sum></div><div class="lf-cards" data-cards>
            <article class="lf-card" data-temp="warm" data-val="360000"><b>Sharma Traders</b><span>Battery pack, bulk</span><footer><em>₹3,60,000</em><i class="lf-av">AK</i></footer></article>
            <article class="lf-card" data-temp="warm" data-val="78000"><b>Anita Desai</b><span>Home inverter</span><footer><em>₹78,000</em><i class="lf-av">AV</i></footer></article>
          </div></div>
          <div class="lf-col" data-col="hot"><div class="lf-col-h"><i class="lf-dot t-hot"></i><b>Hot</b><span class="lf-count" data-count>1</span></div><div class="lf-col-sum" data-sum></div><div class="lf-cards" data-cards>
            <article class="lf-card" data-temp="hot" data-val="210000"><b>Vikram Rao</b><span>Site visit done</span><footer><em>₹2,10,000</em><i class="lf-av">AK</i></footer></article>
          </div></div>
          <div class="lf-col lf-col-won" data-col="won"><div class="lf-col-h"><i class="lf-dot t-won"></i><b>Converted</b><span class="lf-count" data-count>1</span></div><div class="lf-col-sum" data-sum></div><div class="lf-cards" data-cards>
            <article class="lf-card" data-temp="won" data-val="125000"><b>Riya &amp; Co</b><span>Deal closed</span><footer><em>₹1,25,000</em><i class="lf-av">AV</i></footer></article>
          </div></div>
        </div>
      </div>

      <div class="lf-ping" id="ping" aria-hidden="true">
        <header><i class="bi bi-megaphone-fill"></i><b>Meta lead ad</b><span>now</span></header>
        <p><b>New lead: Neha Singh</b> Interested in a 5 kW rooftop solar system.</p>
      </div>
      <div class="lf-toast" id="stageToast" aria-hidden="true"><i class="bi bi-bell-fill"></i><span id="stageToastText">Follow-up set for 4:30 pm</span></div>
      <p class="lf-sample">Sample data</p>
    </div>
  </div>
</section>

{{-- ============================ WHAT IT REPLACES ============================ --}}
<section class="lf-sec lf-replace" aria-labelledby="h-replace">
  <div class="lf-wrap">
    <h2 id="h-replace">Most leads aren’t lost. They’re forgotten.</h2>
    <div class="lf-replace-grid">
      <p><b>Enquiries sit in phones.</b> A customer calls one person, and nobody else on the team ever hears about it.</p>
      <p><b>Follow-ups live in memory.</b> The call you promised for Thursday slips, and the lead cools off.</p>
      <p><b>Details are scattered.</b> Numbers in one sheet, notes in another, and nobody knows who spoke to the customer last.</p>
    </div>
    <p class="lf-replace-end">LeadFrost puts all of it on one record per customer, with an owner and a next step.</p>
  </div>
</section>

{{-- ============================ PRODUCT TABS ============================ --}}
<section class="lf-sec lf-product" id="product" aria-labelledby="h-product">
  <div class="lf-wrap">
    <div class="lf-sec-head">
      <h2 id="h-product">One workspace for the whole sale</h2>
      <p>From the first enquiry to the closed deal, every step happens on the same record.</p>
    </div>

    <div class="lf-tabs" role="tablist" aria-label="Product areas" id="tabs">
      <button role="tab" id="tab-leads" aria-controls="pane-leads" aria-selected="true" type="button"><i class="bi bi-people"></i>Leads</button>
      <button role="tab" id="tab-contacts" aria-controls="pane-contacts" aria-selected="false" tabindex="-1" type="button"><i class="bi bi-person-lines-fill"></i>Contacts</button>
      <button role="tab" id="tab-follow" aria-controls="pane-follow" aria-selected="false" tabindex="-1" type="button"><i class="bi bi-bell"></i>Follow-ups</button>
      <button role="tab" id="tab-email" aria-controls="pane-email" aria-selected="false" tabindex="-1" type="button"><i class="bi bi-envelope"></i>Email</button>
      <button role="tab" id="tab-dash" aria-controls="pane-dash" aria-selected="false" tabindex="-1" type="button"><i class="bi bi-speedometer2"></i>Dashboard</button>
    </div>

    {{-- Leads --}}
    <div class="lf-pane" role="tabpanel" id="pane-leads" aria-labelledby="tab-leads">
      <div class="lf-pane-copy">
        <h3>Every lead, one clear status</h3>
        <p>Add a contact, link their company and open a lead in seconds. Mark it cold, warm or hot, and see the whole team’s pipeline as a table or a board.</p>
        <ul class="lf-ticks">
          <li>Click any row to edit details in a side panel, without leaving the list</li>
          <li>Choose which columns your team sees</li>
          <li>Assign leads to people, and each person sees their own</li>
          <li>Pin the leads that matter today</li>
        </ul>
      </div>
      <div class="lf-mock" aria-hidden="true">
        <div class="lf-mock-bar"><b>Leads</b><span class="lf-pill">Table</span><span class="lf-pill is-off">Board</span><span class="lf-spacer"></span><span class="lf-mini-btn"><i class="bi bi-plus-lg"></i>Create lead</span></div>
        <table class="lf-table">
          <thead><tr><th>Name</th><th>Company</th><th>Status</th><th>Owner</th><th>Next follow-up</th></tr></thead>
          <tbody>
            <tr><td><b>Ramesh Kumar</b></td><td>Kumar Electricals</td><td><span class="lf-chip t-hot">Hot</span></td><td><i class="lf-av">AK</i></td><td>Today, 4:30 pm</td></tr>
            <tr><td><b>Neha Singh</b></td><td>Singh Villas</td><td><span class="lf-chip t-cold">Cold</span></td><td><i class="lf-av">AV</i></td><td>Tomorrow</td></tr>
            <tr><td><b>Sharma Traders</b></td><td>Sharma Traders</td><td><span class="lf-chip t-warm">Warm</span></td><td><i class="lf-av">AK</i></td><td>Fri, 11:00 am</td></tr>
            <tr><td><b>Riya Mehta</b></td><td>Riya &amp; Co</td><td><span class="lf-chip t-won">Converted</span></td><td><i class="lf-av">AV</i></td><td>None</td></tr>
          </tbody>
        </table>
      </div>
    </div>

    {{-- Contacts --}}
    <div class="lf-pane" role="tabpanel" id="pane-contacts" aria-labelledby="tab-contacts" hidden>
      <div class="lf-pane-copy">
        <h3>The whole customer in one place</h3>
        <p>Every person and company gets a record. Open it to see their leads, tasks and history, and update any detail with a click.</p>
        <ul class="lf-ticks">
          <li>Create the contact and company first, then the lead from them</li>
          <li>See every lead and task linked to a person or company</li>
          <li>Search, filter and clean up in bulk</li>
          <li>Keep notes and files on the record</li>
        </ul>
      </div>
      <div class="lf-mock lf-mock-contact" aria-hidden="true">
        <div class="lf-contact-h"><i class="lf-av lf-av-xl">RK</i><div><b>Ramesh Kumar</b><span>Owner at Kumar Electricals</span></div><span class="lf-chip t-hot">Hot lead</span></div>
        <dl class="lf-fields">
          <div><dt>Phone</dt><dd>+91 98765 43210</dd></div>
          <div><dt>Email</dt><dd>ramesh@kumarelectricals.in</dd></div>
          <div><dt>Company</dt><dd>Kumar Electricals</dd></div>
          <div><dt>Owner</dt><dd>Amit Verma</dd></div>
        </dl>
        <div class="lf-linked">
          <h4>Leads <em>2</em></h4>
          <div class="lf-linked-row"><b>Solar inverter 3 kW</b><span class="lf-chip t-hot">Hot</span></div>
          <div class="lf-linked-row"><b>Battery pack</b><span class="lf-chip t-warm">Warm</span></div>
          <h4>Tasks <em>1</em></h4>
          <div class="lf-linked-row"><b>Send site visit report</b><span>Due Friday</span></div>
        </div>
      </div>
    </div>

    {{-- Follow-ups --}}
    <div class="lf-pane" role="tabpanel" id="pane-follow" aria-labelledby="tab-follow" hidden>
      <div class="lf-pane-copy">
        <h3>Nothing slips past its date</h3>
        <p>Set a reminder on any lead and LeadFrost alerts the owner when it’s due. Tasks keep the work behind each deal organised, with checklists, comments and files.</p>
        <ul class="lf-ticks">
          <li>Overdue, due today and upcoming follow-ups in one list</li>
          <li>Snooze or reschedule without opening the lead</li>
          <li>Assign tasks and get notified when one is assigned to you</li>
          <li>Link a task to a lead, contact, company or deal</li>
        </ul>
      </div>
      <div class="lf-mock" aria-hidden="true">
        <div class="lf-mock-bar"><b>Reminders</b><span class="lf-spacer"></span><span class="lf-mini-btn"><i class="bi bi-plus-lg"></i>Add</span></div>
        <div class="lf-rem-group is-late"><h4>Overdue</h4>
          <div class="lf-rem"><i class="bi bi-circle"></i><div><b>Call about the quotation</b><span>Ramesh Kumar</span></div><em>Yesterday, 10:00 am</em></div></div>
        <div class="lf-rem-group"><h4>Today</h4>
          <div class="lf-rem"><i class="bi bi-circle"></i><div><b>Send the product brochure</b><span>Neha Singh</span></div><em>4:30 pm</em></div>
          <div class="lf-rem"><i class="bi bi-check-circle-fill"></i><div class="is-done"><b>Confirm the site visit</b><span>Vikram Rao</span></div><em>Done</em></div></div>
        <div class="lf-rem-group"><h4>Upcoming</h4>
          <div class="lf-rem"><i class="bi bi-circle"></i><div><b>Follow up on advance payment</b><span>Sharma Traders</span></div><em>Friday</em></div></div>
      </div>
    </div>

    {{-- Email --}}
    <div class="lf-pane" role="tabpanel" id="pane-email" aria-labelledby="tab-email" hidden>
      <div class="lf-pane-copy">
        <h3>Email customers without leaving the record</h3>
        <p>Connect your Gmail or Outlook account once, then write to a customer from any lead, contact or company.</p>
        <ul class="lf-ticks">
          <li>Send from your own Gmail or Outlook address</li>
          <li>Pick a default account, or switch per email</li>
          <li>Works from every page, with the customer already filled in</li>
        </ul>
      </div>
      <div class="lf-mock lf-mock-mail" aria-hidden="true">
        <div class="lf-mail">
          <div class="lf-mail-h"><b>New email</b><span class="lf-chip t-won">Gmail connected</span></div>
          <div class="lf-mail-row"><span>From</span><em>sales@yourcompany.in</em></div>
          <div class="lf-mail-row"><span>To</span><em>ramesh@kumarelectricals.in</em></div>
          <div class="lf-mail-row"><span>Subject</span><em>Your 3 kW solar inverter quotation</em></div>
          <div class="lf-mail-body">Hi Ramesh,<br>Thank you for your time today. I’ve attached the quotation we discussed. Please let me know a good time for a call tomorrow.<br><br>Regards,<br>Amit</div>
          <div class="lf-mail-foot"><span class="lf-mini-btn"><i class="bi bi-send"></i>Send</span></div>
        </div>
      </div>
    </div>

    {{-- Dashboard --}}
    <div class="lf-pane" role="tabpanel" id="pane-dash" aria-labelledby="tab-dash" hidden>
      <div class="lf-pane-copy">
        <h3>See the month at a glance</h3>
        <p>A live dashboard shows new leads, conversions and follow-ups due. Switch the date range or filter by teammate to check how each person is doing.</p>
        <ul class="lf-ticks">
          <li>Compare this month with the last</li>
          <li>See where leads come from, including Meta lead ads</li>
          <li>Spot overdue follow-ups before customers do</li>
          <li>Export the numbers as a CSV</li>
        </ul>
      </div>
      <div class="lf-mock lf-mock-dash" aria-hidden="true">
        <div class="lf-kpis">
          <div><span>New leads</span><b>48</b><em class="up">+20%</em></div>
          <div><span>Converted</span><b>9</b><em class="up">+2</em></div>
          <div><span>Follow-ups due</span><b>11</b><em class="down">2 overdue</em></div>
        </div>
        <svg class="lf-bars" viewBox="0 0 320 110" role="img" aria-label="Sample chart of leads per week">
          <g fill="#00A4BD"><rect x="12" y="62" width="34" height="48" rx="4"/><rect x="66" y="40" width="34" height="70" rx="4"/><rect x="120" y="52" width="34" height="58" rx="4"/><rect x="174" y="22" width="34" height="88" rx="4"/><rect x="228" y="46" width="34" height="64" rx="4"/></g>
          <rect x="282" y="8" width="34" height="102" rx="4" fill="#FF7A59"/>
        </svg>
        <div class="lf-bars-lab"><span>Wk 1</span><span>Wk 2</span><span>Wk 3</span><span>Wk 4</span><span>Wk 5</span><span>This wk</span></div>
      </div>
    </div>
    <p class="lf-sample lf-sample-dark">Sample data</p>
  </div>
</section>

{{-- ============================ MODULES ============================ --}}
<section class="lf-sec lf-modules" id="modules" aria-labelledby="h-mod">
  <div class="lf-wrap">
    <div class="lf-sec-head">
      <h2 id="h-mod">Everything a sales team needs, in one place</h2>
      <p>Each part of LeadFrost is a module, so your workspace shows what your plan includes and nothing else.</p>
    </div>
    <ul class="lf-mod-list">
      @foreach($modules as $m)
        <li><i class="bi bi-{{ $m[0] }}"></i><div><b>{{ $m[1] }}</b><span>{{ $m[2] }}</span></div></li>
      @endforeach
    </ul>
  </div>
</section>

{{-- ============================ TEAMS ============================ --}}
<section class="lf-sec lf-teams" id="teams" aria-labelledby="h-teams">
  <div class="lf-wrap">
    <div class="lf-sec-head">
      <h2 id="h-teams">Built for owners and the people who sell</h2>
      <p>Everyone gets a workspace that fits their role, and owners keep the full picture.</p>
    </div>
    <div class="lf-teams-grid">
      <div>
        <h3>Owners see everything</h3>
        <p>Watch the whole team’s leads and follow-ups, filter by person, and manage who can sign in.</p>
      </div>
      <div>
        <h3>Sales teams see their own work</h3>
        <p>Each person opens LeadFrost to their own leads, tasks and reminders. No digging through everyone else’s.</p>
      </div>
      <div>
        <h3>Your data stays in your workspace</h3>
        <p>Every company has a separate workspace with its own users, leads and settings, and people sign in with their own Google account or email.</p>
      </div>
      <div>
        <h3>Works with the tools you already use</h3>
        <p>Connect Gmail or Outlook to email customers from any record, and pull in leads from your Meta lead ads.</p>
      </div>
    </div>
  </div>
</section>

{{-- ============================ START ============================ --}}
<section class="lf-sec lf-start" id="start" aria-labelledby="h-start">
  <div class="lf-wrap">
    <div class="lf-sec-head">
      <h2 id="h-start">Start in three steps</h2>
    </div>
    <ol class="lf-steps">
      <li><b>Continue with Google</b><span>Use the Google account you already have. There’s no new password to remember.</span></li>
      <li><b>Set up your workspace</b><span>Add your company details and invite your team.</span></li>
      <li><b>Add your first lead</b><span>Create a lead, set a follow-up and watch it move through the pipeline.</span></li>
    </ol>
  </div>
</section>

{{-- ============================ FAQ ============================ --}}
<section class="lf-sec lf-faq" id="faq" aria-labelledby="h-faq">
  <div class="lf-wrap lf-faq-in">
    <h2 id="h-faq">Questions teams ask before they start</h2>
    <div class="lf-faq-list">
      <details><summary>How do I sign in?</summary><p>Choose Continue with Google and sign in with your Google account. If you prefer, you can sign in with your email and password instead.</p></details>
      <details><summary>Who is LeadFrost for?</summary><p>Teams that sell through calls, visits and follow-ups: dealers, distributors, installers, agencies and service businesses. If you track enquiries in a sheet or a chat group today, it fits.</p></details>
      <details><summary>Do I have to use every module?</summary><p>No. Each part of LeadFrost is a module, and your workspace only shows the ones your plan includes.</p></details>
      <details><summary>Can my team only see their own leads?</summary><p>Yes. Owners see everything and can filter by person. Team members see the leads assigned to them.</p></details>
      <details><summary>Can I email customers from LeadFrost?</summary><p>Yes. Connect your Gmail or Outlook account, then write to a customer from any lead, contact or company.</p></details>
      <details><summary>Does it work on a phone?</summary><p>Yes. LeadFrost runs in the browser and adapts to phones and tablets, so your team can update leads between visits.</p></details>
    </div>
  </div>
</section>

{{-- ============================ FINAL CTA ============================ --}}
<section class="lf-sec lf-cta" id="get-started" aria-labelledby="h-cta">
  <div class="lf-wrap lf-cta-in">
    <h2 id="h-cta">Add your first lead today</h2>
    <p>Sign in with Google and your workspace is ready to use. There’s nothing to install.</p>
    <div class="lf-hero-cta">
      @auth('admin')
        <a class="lf-btn lf-btn-primary lf-btn-lg" href="{{ route('dashboard') }}">Open workspace</a>
      @else
        <a class="lf-btn lf-btn-google lf-btn-lg" href="{{ route('google.redirect') }}">{!! $google !!}Continue with Google</a>
        <a class="lf-btn lf-btn-ghost lf-btn-lg" href="{{ route('login') }}">Sign in with email</a>
      @endauth
    </div>
  </div>
</section>

</main>

<footer class="lf-foot">
  <div class="lf-wrap lf-foot-in">
    <a class="lf-brand" href="{{ url('/') }}" aria-label="LeadFrost home"><img src="{{ asset('assets/images/leadfrost-logo-white.svg') }}" alt="LeadFrost" height="26"></a>
    <nav aria-label="Footer">
      <a href="#product">Product</a><a href="#modules">Modules</a><a href="#teams">For teams</a><a href="#faq">FAQ</a>
      @guest('admin')<a href="{{ route('login') }}">Sign in</a>@endguest
    </nav>
    <p>© {{ date('Y') }} LeadFrost. All rights reserved.</p>
  </div>
</footer>

<script src="{{ asset('assets/js/landing.js') }}?v=2" defer></script>
</body>
</html>