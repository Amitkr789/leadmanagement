@extends('layouts.app')
@section('title', $lead->customer_name . ' | Lead')

@section('content')
@php
    $name     = $lead->customer_name;
    $initials = collect(preg_split('/\s+/', trim($name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    $digits   = preg_replace('/\D+/', '', (string) ($lead->whatsapp ?: $lead->phone));
    $waUrl    = $digits ? 'https://wa.me/' . (strlen($digits) === 10 ? '91' . $digits : $digits) : null;
    $type     = (string) $lead->lead_type;
    $deals    = collect($lead->linked_deals ?? []);
    $isOpen   = fn ($d) => ! in_array($d['stage'] ?? '', ['won', 'lost'], true);
    $openVal  = (float) $deals->filter($isOpen)->sum('amount');
    $wonVal   = (float) $deals->where('stage', 'won')->sum('amount');
    $co       = $lead->company;
    $site     = $co && $co->website ? (preg_match('~^https?://~i', $co->website) ? $co->website : 'https://' . $co->website) : null;

    // everything the page script needs, in one place
    $js = [
        'lead' => [
            'id' => $lead->id, 'customer_name' => $lead->customer_name, 'email' => $lead->email, 'phone' => $lead->phone,
            'whatsapp' => $lead->whatsapp, 'product_name' => $lead->product_name, 'source' => $lead->source,
            'social_platform' => $lead->social_platform, 'lead_type' => $lead->lead_type, 'is_pinned' => (bool) $lead->is_pinned,
            'contact_id' => $lead->contact_id, 'company_id' => $lead->company_id,
            'creator' => optional($lead->creator)->name, 'created_at' => optional($lead->created_at)->toIso8601String(),
            'assigned' => $lead->assignedAdmins->map(fn ($a) => ['id' => $a->id, 'name' => $a->name])->values(),
        ],
        'types' => $leadTypes, 'sources' => $sources, 'platforms' => $platforms, 'admins' => $admins,
        'deals' => $deals->values(),
        'files' => $lead->attachments->values(),
    ];
@endphp

<style>
  /* ==========================================================================
     Lead profile (.lv-*) — same visual language as the Leads workspace (.lh-*)
     ========================================================================== */
  .lv-st-hot       { --c: var(--danger);  --bg: var(--danger-bg); }
  .lv-st-warm      { --c: var(--warning); --bg: var(--warning-bg); }
  .lv-st-cold      { --c: var(--info);    --bg: var(--info-bg); }
  .lv-st-converted { --c: var(--success); --bg: var(--success-bg); }
  .lv-st-dealer    { --c: var(--gold);    --bg: var(--gold-bg); }
  .lv-st-other     { --c: #6B7280;        --bg: #EEF1F6; }

  .lv-wrap { padding: 22px 28px 40px; max-width: 1440px; margin: 0 auto; }
  .lv-crumb { display: flex; align-items: center; gap: 8px; font-size: 13px; color: var(--text-muted); margin-bottom: 14px; }
  .lv-crumb a { color: var(--primary); text-decoration: none; font-weight: 600; }
  .lv-crumb a:hover { text-decoration: underline; }

  .lv-pill { display: inline-flex; align-items: center; gap: 6px; border: 0; border-radius: 999px; padding: 6px 12px; font-size: 12.5px; font-weight: 700; line-height: 1; background: var(--bg); color: var(--c); white-space: nowrap; }
  .lv-pill .dot { width: 7px; height: 7px; border-radius: 50%; background: var(--c); }
  .lv-pill .bi { font-size: 10px; opacity: .7; }
  button.lv-pill { cursor: pointer; transition: filter .12s, box-shadow .12s; }
  button.lv-pill:hover { filter: brightness(.96); box-shadow: 0 0 0 2px rgba(var(--primary-rgb), .12); }

  /* ---- header ---- */
  .lv-head { background: linear-gradient(180deg, var(--primary-50), #fff 70%); border: 1px solid var(--border); border-radius: 18px; box-shadow: var(--shadow-sm); padding: 22px 24px 18px; }
  .lv-top { display: flex; gap: 18px; align-items: center; flex-wrap: wrap; }
  .lv-av { width: 68px; height: 68px; border-radius: 50%; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 24px; font-weight: 800; flex-shrink: 0; }
  .lv-id { min-width: 0; flex: 1; }
  .lv-name-row { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
  .lv-name { font-size: 26px; font-weight: 800; letter-spacing: -.02em; margin: 0; word-break: break-word; }
  .lv-sub { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; margin-top: 7px; font-size: 13.5px; color: var(--text-muted); }
  .lv-sub a { color: inherit; text-decoration: none; }
  .lv-sub a:hover { color: var(--primary); text-decoration: underline; }
  .lv-iconbtn { width: 34px; height: 34px; border-radius: 50%; border: 0; background: transparent; color: var(--text-muted); display: inline-flex; align-items: center; justify-content: center; transition: background .12s, color .12s; }
  .lv-iconbtn:hover { background: #fff; color: var(--text); box-shadow: var(--shadow-sm); }
  .lv-iconbtn.pinned { color: var(--gold); }
  .lv-actions { display: flex; gap: 8px; flex-wrap: wrap; }
  .lv-btn { display: inline-flex; align-items: center; gap: 7px; border: 1px solid var(--border); background: #fff; border-radius: 10px; padding: 8px 14px; font-size: 13px; font-weight: 700; color: var(--text); text-decoration: none; transition: all .12s; }
  .lv-btn:hover { border-color: var(--primary); color: var(--primary); }
  .lv-btn.primary { background: var(--primary); border-color: var(--primary); color: #fff; box-shadow: 0 4px 12px rgba(var(--primary-rgb), .25); }
  .lv-btn.primary:hover { filter: brightness(1.08); color: #fff; }
  .lv-btn.off { opacity: .45; pointer-events: none; }
  .lv-btn.wa i { color: #25D366; }
  .lv-chips { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-top: 16px; padding-top: 14px; border-top: 1px solid #F0F1F6; }
  .lv-chip { display: inline-flex; align-items: center; gap: 7px; border: 1px solid var(--primary-100); border-radius: 999px; padding: 5px 12px 5px 10px; font-size: 12.5px; font-weight: 700; max-width: 100%; background: var(--primary-50); color: var(--primary); text-decoration: none; transition: box-shadow .12s; }
  .lv-chip:hover { box-shadow: 0 0 0 2px rgba(var(--primary-rgb), .16); color: var(--primary); }
  .lv-chip .tx { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-weight: 600; color: var(--text); max-width: 220px; }
  .lv-chip.overdue { background: var(--danger-bg); color: var(--danger); border-color: transparent; }
  .lv-chip.today { background: var(--warning-bg); color: #9A5B00; border-color: transparent; }
  .lv-chip.none { background: transparent; border: 1px dashed #C9CDDD; color: var(--text-muted); font-weight: 600; }
  .lv-chip.none:hover { color: var(--primary); border-color: var(--primary); }
  .lv-chip.deal b { color: var(--text); }
  .lv-chip.deal.won { background: var(--success-bg); color: var(--success); border-color: transparent; }
  .lv-chip.deal.lost { background: var(--danger-bg); color: var(--danger); border-color: transparent; }
  .lv-chip.deal em { font-style: normal; font-size: 10px; font-weight: 800; text-transform: uppercase; letter-spacing: .04em; background: #fff; border-radius: 999px; padding: 2px 7px; }

  /* ---- 3 column layout ---- */
  .lv-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: 18px; margin-top: 18px; align-items: start; }
  @media (min-width: 1180px) { .lv-grid { grid-template-columns: 310px minmax(0, 1fr) 310px; } }
  .lv-side, .lv-main { display: flex; flex-direction: column; gap: 14px; min-width: 0; }

  .lv-card { background: #fff; border: 1px solid var(--border); border-radius: 14px; box-shadow: var(--shadow-sm); overflow: hidden; }
  .lv-card-h { display: flex; align-items: center; gap: 8px; padding: 12px 16px; font-weight: 700; font-size: 13.5px; border-bottom: 1px solid #F0F1F6; }
  .lv-card-h .sp { flex: 1; }
  .lv-card-h > i:first-child { color: var(--primary); }
  .lv-link { border: 0; background: transparent; color: var(--primary); font-weight: 600; font-size: 12.5px; padding: 0; text-decoration: none; }
  .lv-link:hover { text-decoration: underline; color: var(--primary); }
  .lv-count { display: inline-flex; min-width: 22px; justify-content: center; font-size: 11.5px; font-weight: 700; padding: 1px 8px; border-radius: 999px; background: #EEF0F7; color: var(--text-muted); }
  .lv-empty { padding: 26px 18px; text-align: center; color: var(--text-muted); font-size: 13px; }
  .lv-empty .ic { width: 52px; height: 52px; border-radius: 16px; background: var(--primary-50); color: var(--primary); font-size: 22px; display: inline-flex; align-items: center; justify-content: center; margin-bottom: 10px; }
  .lv-empty b { display: block; color: var(--text); font-size: 14px; margin-bottom: 3px; }
  .lv-empty p { margin: 0 0 12px; }
  .lv-muted { color: #A7ABC2; }

  /* ---- properties (inline edit) ---- */
  .lv-prop { display: grid; grid-template-columns: 112px 1fr; gap: 8px; align-items: center; padding: 2px 12px 2px 16px; min-height: 42px; }
  .lv-prop + .lv-prop { border-top: 1px solid #F6F7FB; }
  .lv-prop-l { font-size: 12.5px; color: var(--text-muted); font-weight: 600; }
  .lv-pv { display: flex; align-items: center; gap: 8px; min-height: 32px; padding: 4px 10px; margin: 0 -10px; border-radius: 8px; border: 1px solid transparent; cursor: text; font-size: 13.5px; word-break: break-word; min-width: 0; }
  .lv-pv:hover { background: #F6F7FD; border-color: var(--border); }
  .lv-pv .pen { margin-left: auto; opacity: 0; color: var(--text-muted); font-size: 12px; }
  .lv-pv:hover .pen, .lv-pv:focus-visible .pen { opacity: 1; }
  .lv-pv:focus-visible { outline: 2px solid var(--primary-light); }
  .lv-pv.ro { cursor: default; } .lv-pv.ro:hover { background: transparent; border-color: transparent; }
  .lv-pv .ph { color: #B3B7C7; }
  .lv-pv input, .lv-pv select { width: 100%; }
  .lv-pv.saving { opacity: .55; pointer-events: none; }
  .lv-av-sm { width: 24px; height: 24px; border-radius: 50%; color: #fff; font-size: 9.5px; font-weight: 800; display: inline-flex; align-items: center; justify-content: center; border: 2px solid #fff; margin-left: -7px; flex-shrink: 0; }
  .lv-av-sm:first-child { margin-left: 0; }
  .lv-stack { display: inline-flex; align-items: center; padding-left: 7px; }

  /* ---- tabs ---- */
  .lv-tabs { display: flex; gap: 4px; overflow-x: auto; border-bottom: 1px solid var(--border); scrollbar-width: none; background: #fff; border: 1px solid var(--border); border-radius: 14px; padding: 0 8px; box-shadow: var(--shadow-sm); }
  .lv-tabs::-webkit-scrollbar { display: none; }
  .lv-tab { border: 0; background: transparent; padding: 13px 14px; font-size: 13.5px; font-weight: 600; color: var(--text-muted); white-space: nowrap; border-bottom: 2px solid transparent; display: inline-flex; align-items: center; gap: 8px; }
  .lv-tab:hover { color: var(--text); }
  .lv-tab.active { color: var(--primary); border-bottom-color: var(--primary); }
  .lv-tab .n { font-size: 11px; font-weight: 700; background: #EEF0F7; color: var(--text-muted); border-radius: 999px; padding: 1px 8px; }
  .lv-tab.active .n { background: var(--primary-50); color: var(--primary); }
  .lv-tab .n.late { background: var(--danger-bg); color: var(--danger); }
  .lv-pane { display: flex; flex-direction: column; gap: 14px; }
  .lv-pane.d-none { display: none !important; }

  /* ---- overview ---- */
  .lv-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(118px, 1fr)); gap: 10px; }
  .lv-kpi { text-align: left; border: 1px solid var(--border); background: #fff; border-radius: 13px; padding: 12px 14px; box-shadow: var(--shadow-sm); transition: border-color .12s, box-shadow .12s; }
  .lv-kpi:hover { border-color: var(--primary); box-shadow: 0 4px 14px rgba(var(--primary-rgb), .12); }
  .lv-kpi small { display: block; font-size: 11px; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; color: var(--text-muted); }
  .lv-kpi b { display: block; font-size: 22px; letter-spacing: -.01em; margin-top: 3px; }
  .lv-kpi.late b { color: var(--danger); }
  .lv-ov { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 14px; }
  .lv-ov .wide { grid-column: 1 / -1; }
  .lv-hero { margin: 14px; border-radius: 14px; padding: 14px 16px; background: linear-gradient(135deg, var(--primary-50), #fff); border: 1px solid var(--primary-100); border-left: 5px solid var(--primary); }
  .lv-hero.overdue { background: linear-gradient(135deg, var(--danger-bg), #fff); border-color: #F6CACA; border-left-color: var(--danger); }
  .lv-hero.today { background: linear-gradient(135deg, var(--warning-bg), #fff); border-color: #F4DDB0; border-left-color: var(--warning); }
  .lv-hero small { font-size: 11px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: var(--primary); }
  .lv-hero.overdue small { color: var(--danger); } .lv-hero.today small { color: #9A5B00; }
  .lv-hero .when { font-size: 19px; font-weight: 800; letter-spacing: -.01em; margin: 6px 0 3px; }
  .lv-hero .note { font-size: 13.5px; word-break: break-word; white-space: pre-wrap; }
  .lv-hero .foot { display: flex; gap: 8px; margin-top: 12px; flex-wrap: wrap; }
  .lv-sm { display: inline-flex; align-items: center; gap: 6px; border: 1px solid var(--border); background: #fff; border-radius: 9px; padding: 6px 11px; font-size: 12.5px; font-weight: 700; color: var(--text); }
  .lv-sm:hover { border-color: var(--primary); color: var(--primary); }
  .lv-sm.primary { background: var(--primary); border-color: var(--primary); color: #fff; }
  .lv-sm.primary:hover { filter: brightness(1.08); color: #fff; }

  .lv-li { display: flex; align-items: flex-start; gap: 12px; padding: 11px 16px; border-top: 1px solid #F0F1F6; text-decoration: none; color: var(--text); }
  .lv-li:first-of-type { border-top: 0; }
  a.lv-li:hover, button.lv-li:hover { background: #F8F9FF; color: var(--text); }
  button.lv-li { width: 100%; border-left: 0; border-right: 0; border-bottom: 0; background: transparent; text-align: left; }
  .lv-li .ic { width: 34px; height: 34px; border-radius: 10px; background: var(--primary-50); color: var(--primary); display: flex; align-items: center; justify-content: center; font-size: 15px; flex-shrink: 0; }
  .lv-li .ic.note { background: var(--gold-bg); color: var(--gold); }
  .lv-li .ic.ok { background: var(--success-bg); color: var(--success); }
  .lv-li .ic.bad { background: var(--danger-bg); color: var(--danger); }
  .lv-li .tx { min-width: 0; flex: 1; }
  .lv-li .tx b { display: block; font-size: 13.5px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .lv-li .tx span { display: block; font-size: 12.5px; color: var(--text-muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .lv-li .rt { font-size: 11.5px; color: var(--text-muted); white-space: nowrap; text-align: right; }
  .lv-stage { font-size: 10.5px; font-weight: 800; text-transform: uppercase; letter-spacing: .04em; padding: 3px 9px; border-radius: 999px; background: var(--primary-50); color: var(--primary); display: inline-block; }
  .lv-stage.won { background: var(--success-bg); color: var(--success); } .lv-stage.lost { background: var(--danger-bg); color: var(--danger); }
  .lv-act-wrap { background: var(--bg); border: 1px solid var(--border); border-radius: 14px; padding: 14px; }

  /* ---- e-mails ---- */
  .lv-mail + .lv-mail { border-top: 1px solid #F0F1F6; }
  .lv-mail-h { display: flex; align-items: center; gap: 12px; width: 100%; border: 0; background: transparent; padding: 12px 16px; text-align: left; }
  .lv-mail-h:hover { background: #F8F9FF; }
  .lv-mail-h .tx { min-width: 0; flex: 1; }
  .lv-mail-h .tx b { display: block; font-size: 13.5px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .lv-mail-h .tx span { display: block; font-size: 12.5px; color: var(--text-muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .lv-mail-h .rt { font-size: 11.5px; color: var(--text-muted); white-space: nowrap; display: flex; align-items: center; gap: 8px; }
  .lv-mail-h .bi-chevron-down { transition: transform .15s; font-size: 10px; }
  .lv-mail.open .lv-mail-h .bi-chevron-down { transform: rotate(180deg); }
  .lv-badge { font-size: 10.5px; font-weight: 800; text-transform: uppercase; letter-spacing: .04em; padding: 2px 8px; border-radius: 999px; background: var(--success-bg); color: var(--success); }
  .lv-badge.failed { background: var(--danger-bg); color: var(--danger); }
  .lv-mail-b { padding: 4px 16px 16px 62px; }
  .lv-mail-meta { font-size: 12.5px; color: var(--text-muted); display: grid; grid-template-columns: 52px 1fr; gap: 3px 8px; margin-bottom: 10px; }
  .lv-mail-meta b { color: var(--text); font-weight: 600; word-break: break-word; }
  .lv-mail-err { background: var(--danger-bg); color: var(--danger); border-radius: 10px; padding: 8px 12px; font-size: 12.5px; margin-bottom: 10px; }
  .lv-mail-frame { width: 100%; border: 1px solid var(--border); border-radius: 12px; background: #fff; min-height: 90px; }
  .lv-mail-files { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 10px; }
  .lv-mail-files span { background: #F3F4FA; border-radius: 8px; padding: 3px 10px; font-size: 12px; font-weight: 600; }

  /* ---- files ---- */
  .lv-drop { border: 2px dashed #C9CDDD; border-radius: 14px; padding: 20px; text-align: center; color: var(--text-muted); font-size: 13px; background: #fff; cursor: pointer; transition: all .12s; display: block; margin: 0; }
  .lv-drop:hover, .lv-drop.over { border-color: var(--primary); background: var(--primary-50); color: var(--primary); }
  .lv-drop i { font-size: 24px; display: block; margin-bottom: 4px; }
  .lv-prog { padding: 10px 12px; border: 1px solid var(--border); border-radius: 10px; background: #fff; }
  .lv-prog .info { display: flex; justify-content: space-between; font-size: 12.5px; margin-bottom: 6px; }
  .lv-prog .nm { font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 70%; }
  .lv-prog .track { height: 6px; border-radius: 4px; background: var(--border); overflow: hidden; }
  .lv-prog .fill { height: 100%; width: 0; background: var(--primary); transition: width .15s; }
  .lv-file { display: flex; align-items: center; gap: 12px; padding: 10px 16px; border-top: 1px solid #F0F1F6; }
  .lv-file:first-child { border-top: 0; }
  .lv-file .nm { font-size: 13.5px; font-weight: 600; word-break: break-all; }
  .lv-file .mt { font-size: 12px; color: var(--text-muted); }
  .lv-file .grow { min-width: 0; flex: 1; }

  /* ---- deals ---- */
  .lv-sum { display: flex; gap: 10px; flex-wrap: wrap; padding: 14px 16px; border-bottom: 1px solid #F0F1F6; }
  .lv-sum div { background: #F3F4FA; border-radius: 10px; padding: 8px 14px; }
  .lv-sum small { display: block; font-size: 10.5px; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; color: var(--text-muted); }
  .lv-sum b { font-size: 16px; }
  .lv-tbl { width: 100%; border-collapse: collapse; font-size: 13.5px; }
  .lv-tbl th { text-align: left; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: var(--text-muted); padding: 10px 16px; background: #F7F8FC; border-bottom: 1px solid var(--border); white-space: nowrap; }
  .lv-tbl td { padding: 12px 16px; border-bottom: 1px solid #F0F1F6; vertical-align: middle; }
  .lv-tbl tr:last-child td { border-bottom: 0; }
  .lv-tbl a { color: var(--primary); font-weight: 700; text-decoration: none; }
  .lv-tbl a:hover { text-decoration: underline; }
  .lv-scroll-x { overflow-x: auto; }

  /* ---- right column: associations ---- */
  .lv-assoc { padding: 14px 16px; display: flex; gap: 12px; align-items: flex-start; }
  .lv-assoc .ic { width: 40px; height: 40px; border-radius: 12px; background: var(--primary-50); color: var(--primary); font-size: 18px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
  .lv-assoc .nm { font-weight: 700; font-size: 14px; word-break: break-word; }
  .lv-assoc .nm a { color: inherit; text-decoration: none; } .lv-assoc .nm a:hover { color: var(--primary); text-decoration: underline; }
  .lv-assoc ul { list-style: none; margin: 6px 0 0; padding: 0; font-size: 13px; color: var(--text-muted); }
  .lv-assoc li { display: flex; gap: 8px; align-items: flex-start; margin-top: 3px; word-break: break-word; }
  .lv-assoc li i { width: 14px; text-align: center; margin-top: 3px; flex-shrink: 0; }
  .lv-assoc li a { color: inherit; text-decoration: none; } .lv-assoc li a:hover { color: var(--primary); text-decoration: underline; }

  /* ---- popover + toast ---- */
  .lv-pop { position: fixed; z-index: 2100; background: #fff; border: 1px solid var(--border); border-radius: 14px; box-shadow: var(--shadow-lg); min-width: 200px; max-width: min(340px, calc(100vw - 20px)); max-height: min(420px, calc(100vh - 20px)); overflow: auto; padding: 6px; }
  .lv-pop .it { display: flex; align-items: center; gap: 10px; width: 100%; border: 0; background: transparent; text-align: left; padding: 8px 10px; border-radius: 8px; font-size: 13.5px; color: var(--text); cursor: pointer; }
  .lv-pop .it:hover, .lv-pop .it:focus-visible { background: var(--primary-50); outline: 0; }
  .lv-pop .it .ck { margin-left: auto; color: var(--primary); }
  .lv-pop .it .sdot { width: 10px; height: 10px; border-radius: 50%; background: var(--c); flex-shrink: 0; }
  .lv-pop .srch { padding: 4px; }
  .lv-pop .list { max-height: 260px; overflow-y: auto; }
  .lv-toast { position: fixed; z-index: 3000; right: 20px; bottom: 20px; max-width: 340px; background: #16A34A; color: #fff; padding: 11px 16px; border-radius: 10px; font-size: 13.5px; font-weight: 600; box-shadow: 0 8px 20px rgba(0, 0, 0, .18); }
  .lv-toast.err { background: #DC2626; } .lv-toast.dark { background: #1E2233; }

  @media (max-width: 767.98px) {
    .lv-wrap { padding: 16px 14px 32px; }
    .lv-name { font-size: 21px; }
    .lv-av { width: 54px; height: 54px; font-size: 19px; }
    .lv-actions { width: 100%; } .lv-btn { flex: 1; justify-content: center; }
    .lv-prop { grid-template-columns: 1fr; gap: 0; padding-top: 8px; padding-bottom: 8px; }
    .lv-mail-b { padding-left: 16px; }
    .lv-ov { grid-template-columns: 1fr; }
  }
</style>

<div class="lv-wrap">
  <nav class="lv-crumb" aria-label="Breadcrumb">
    <a href="{{ url('admin/leads') }}"><i class="bi bi-arrow-left me-1"></i>Leads</a>
    <span>/</span>
    <span id="lvCrumbName">{{ $name }}</span>
  </nav>

  {{-- ============================ HEADER ============================ --}}
  <header class="lv-head">
    <div class="lv-top">
      <div class="lv-av" id="lvAv" aria-hidden="true">{{ $initials }}</div>
      <div class="lv-id">
        <div class="lv-name-row">
          <h1 class="lv-name" id="lvName">{{ $name }}</h1>
          <button type="button" class="lv-pill lv-st-{{ in_array($type, $leadTypes, true) ? $type : 'other' }}" id="lvStatus" title="Change lead status"><span class="dot"></span>{{ ucfirst($type) }}<i class="bi bi-chevron-down"></i></button>
          <button type="button" class="lv-iconbtn {{ $lead->is_pinned ? 'pinned' : '' }}" id="lvPin" title="{{ $lead->is_pinned ? 'Unpin' : 'Pin' }}" aria-label="Pin lead"><i class="bi bi-pin-angle-fill"></i></button>
        </div>
        <div class="lv-sub">
          @if ($co)
            <a href="{{ url('admin/companies') }}?id={{ $co->id }}"><i class="bi bi-building me-1"></i>{{ $co->name }}</a>
          @elseif ($lead->company_name)
            <span><i class="bi bi-building me-1"></i>{{ $lead->company_name }}</span>
          @endif
          @if ($lead->contact)
            <a href="{{ url('admin/contacts') }}?id={{ $lead->contact->id }}"><i class="bi bi-person-lines-fill me-1"></i>Contact record</a>
          @endif
          <span><i class="bi bi-calendar3 me-1"></i>Created {{ optional($lead->created_at)->format('d M Y') ?: '—' }}@if ($lead->created_at) · {{ $lead->created_at->diffForHumans() }}@endif</span>
        </div>
      </div>
      <div class="lv-actions">
        <button type="button" class="lv-btn primary" data-lf-note="lead:{{ $lead->id }}"><i class="bi bi-sticky"></i>Note</button>
        <button type="button" class="lv-btn" data-lf-followup="lead:{{ $lead->id }}"><i class="bi bi-alarm"></i>Follow-up</button>
        <a class="lv-btn {{ $lead->email ? '' : 'off' }}" id="lvBtnMail" href="{{ $lead->email ? 'mailto:' . $lead->email : '#' }}"
           @if ($lead->email) data-lf-mail="{{ $lead->email }}" data-lf-lead="{{ $lead->id }}"@if ($lead->contact_id) data-lf-contact="{{ $lead->contact_id }}"@endif @if ($lead->company_id) data-lf-company="{{ $lead->company_id }}"@endif @endif><i class="bi bi-envelope"></i>Email</a>
        <a class="lv-btn {{ $lead->phone ? '' : 'off' }}" id="lvBtnCall" href="{{ $lead->phone ? 'tel:' . $lead->phone : '#' }}"><i class="bi bi-telephone"></i>Call</a>
        <a class="lv-btn wa {{ $waUrl ? '' : 'off' }}" id="lvBtnWa" href="{{ $waUrl ?: '#' }}" target="_blank" rel="noopener"><i class="bi bi-whatsapp"></i>WhatsApp</a>
      </div>
    </div>
    <div class="lv-chips" id="lvChips"></div>
  </header>

  <div class="lv-grid">

    {{-- ============================ LEFT: ABOUT ============================ --}}
    <aside class="lv-side">
      <section class="lv-card" aria-label="About this lead">
        <div class="lv-card-h"><i class="bi bi-person-lines-fill"></i>About this lead<span class="sp"></span><a class="lv-link" href="{{ url('admin/leads') }}?lead={{ $lead->id }}">Quick view</a></div>
        <div id="lvAbout"></div>
      </section>
    </aside>

    {{-- ============================ CENTER: TABS ============================ --}}
    <main class="lv-main">
      <div class="lv-tabs" id="lvTabs" role="tablist">
        <button type="button" class="lv-tab active" data-tab="overview" role="tab"><i class="bi bi-grid-1x2"></i>Overview</button>
        <button type="button" class="lv-tab" data-tab="activity" role="tab"><i class="bi bi-clock-history"></i>Activity <span class="n" id="lvNAct">0</span></button>
        <button type="button" class="lv-tab" data-tab="emails" role="tab"><i class="bi bi-envelope"></i>Emails <span class="n" id="lvNMail">0</span></button>
        <button type="button" class="lv-tab" data-tab="files" role="tab"><i class="bi bi-paperclip"></i>Files <span class="n" id="lvNFiles">{{ $lead->attachments->count() }}</span></button>
        <button type="button" class="lv-tab" data-tab="deals" role="tab"><i class="bi bi-briefcase"></i>Deals <span class="n" id="lvNDeals">{{ $deals->count() }}</span></button>
      </div>

      {{-- ---- overview ---- --}}
      <section class="lv-pane" data-pane="overview" id="lvOverview"></section>

      {{-- ---- activity: reusable notes + follow-ups component (shows related contact / company / deal notes too) ---- --}}
      <section class="lv-pane d-none" data-pane="activity">
        <div class="lv-act-wrap"><div id="lvActivity" data-lf-activity data-subject-type="lead" data-subject-id="{{ $lead->id }}"></div></div>
      </section>

      {{-- ---- emails ---- --}}
      <section class="lv-pane d-none" data-pane="emails">
        <div class="lv-card">
          <div class="lv-card-h"><i class="bi bi-envelope"></i>Emails<span class="lv-count" id="lvMailCount">0</span><span class="sp"></span>
            @if ($lead->email)
              <button type="button" class="lv-sm primary" id="lvComposeMail" data-lf-mail="{{ $lead->email }}" data-lf-lead="{{ $lead->id }}"@if ($lead->contact_id) data-lf-contact="{{ $lead->contact_id }}"@endif @if ($lead->company_id) data-lf-company="{{ $lead->company_id }}"@endif><i class="bi bi-pencil-square"></i>New email</button>
            @endif
          </div>
          <div id="lvMails"><div class="lv-empty">Loading…</div></div>
        </div>
      </section>

      {{-- ---- files ---- --}}
      <section class="lv-pane d-none" data-pane="files">
        <label class="lv-drop" id="lvDrop" for="lvFileInput"><i class="bi bi-cloud-arrow-up"></i><b>Click to choose a file</b> or drop it here<input type="file" id="lvFileInput" hidden></label>
        <div class="lv-prog d-none" id="lvProg"><div class="info"><span class="nm" id="lvProgName"></span><span id="lvProgPct">0%</span></div><div class="track"><div class="fill" id="lvProgFill"></div></div></div>
        <div class="lv-card" id="lvFiles"></div>
      </section>

      {{-- ---- deals ---- --}}
      <section class="lv-pane d-none" data-pane="deals">
        <div class="lv-card">
          <div class="lv-card-h"><i class="bi bi-briefcase"></i>Deals<span class="lv-count">{{ $deals->count() }}</span><span class="sp"></span><a class="lv-link" href="{{ url('admin/deals') }}">All deals</a></div>
          @if ($deals->isEmpty())
            <div class="lv-empty"><div class="ic"><i class="bi bi-briefcase"></i></div><b>No deals linked yet</b><p>Deals that include this lead's contact{{ $co ? ' or company' : '' }} will show up here.</p><a class="lv-sm" href="{{ url('admin/deals') }}">Open deals</a></div>
          @else
            <div class="lv-sum">
              <div><small>Open pipeline</small><b>₹{{ number_format($openVal) }}</b></div>
              <div><small>Won</small><b>₹{{ number_format($wonVal) }}</b></div>
              <div><small>Deals</small><b>{{ $deals->count() }}</b></div>
            </div>
            <div class="lv-scroll-x">
              <table class="lv-tbl">
                <thead><tr><th>Deal</th><th>Stage</th><th>Amount</th><th>Close date</th><th>Owner</th><th>Linked via</th></tr></thead>
                <tbody>
                  @foreach ($deals as $d)
                    <tr>
                      <td><a href="{{ url('admin/deals') }}?deal={{ $d['id'] }}">{{ $d['name'] }}</a></td>
                      <td><span class="lv-stage {{ $d['stage'] === 'won' ? 'won' : ($d['stage'] === 'lost' ? 'lost' : '') }}">{{ $d['stage_label'] }}</span></td>
                      <td>{{ ($d['amount'] ?? 0) > 0 ? '₹' . number_format($d['amount']) : '—' }}</td>
                      <td>{{ !empty($d['close_date']) ? \Carbon\Carbon::parse($d['close_date'])->format('d M Y') : '—' }}</td>
                      <td>{{ $d['owner'] ?? '—' }}</td>
                      <td>{{ $d['via'] === 'company' ? 'Company' : 'Contact' }}</td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          @endif
        </div>
      </section>
    </main>

    {{-- ============================ RIGHT: ASSOCIATIONS ============================ --}}
    <aside class="lv-side">
      <section class="lv-card" aria-label="Company">
        <div class="lv-card-h"><i class="bi bi-building"></i>Company<span class="sp"></span>@if ($co)<a class="lv-link" href="{{ url('admin/companies') }}?id={{ $co->id }}">Open</a>@endif</div>
        @if ($co)
          <div class="lv-assoc">
            <div class="ic"><i class="bi bi-building"></i></div>
            <div style="min-width:0">
              <div class="nm"><a href="{{ url('admin/companies') }}?id={{ $co->id }}">{{ $co->name }}</a></div>
              <ul>
                @if ($site)<li><i class="bi bi-globe2"></i><a href="{{ $site }}" target="_blank" rel="noopener">{{ $co->website }}</a></li>@endif
                @if ($co->phone)<li><i class="bi bi-telephone"></i><a href="tel:{{ $co->phone }}">{{ $co->phone }}</a></li>@endif
                @if ($co->gst_number)<li><i class="bi bi-receipt"></i><span>GST {{ $co->gst_number }}</span></li>@endif
                @if ($co->address)<li><i class="bi bi-geo-alt"></i><span>{{ $co->address }}</span></li>@endif
              </ul>
            </div>
          </div>
        @elseif ($lead->company_name)
          <div class="lv-assoc"><div class="ic"><i class="bi bi-building"></i></div><div><div class="nm">{{ $lead->company_name }}</div><ul><li><span>Only a name is saved. Link a company record from the Leads page to see its GST and address here.</span></li></ul></div></div>
        @else
          <div class="lv-empty"><div class="ic"><i class="bi bi-building-add"></i></div><b>No company linked</b><p>This is an individual customer.</p></div>
        @endif
      </section>

      <section class="lv-card" aria-label="Contact">
        <div class="lv-card-h"><i class="bi bi-person-lines-fill"></i>Contact<span class="sp"></span>@if ($lead->contact)<a class="lv-link" href="{{ url('admin/contacts') }}?id={{ $lead->contact->id }}">Open</a>@endif</div>
        @if ($lead->contact)
          <div class="lv-assoc">
            <div class="ic"><i class="bi bi-person"></i></div>
            <div style="min-width:0">
              <div class="nm"><a href="{{ url('admin/contacts') }}?id={{ $lead->contact->id }}">{{ $lead->contact->name }}</a></div>
              <ul>
                @if ($lead->contact->email)<li><i class="bi bi-envelope"></i><a href="mailto:{{ $lead->contact->email }}">{{ $lead->contact->email }}</a></li>@endif
                @if ($lead->contact->phone)<li><i class="bi bi-telephone"></i><a href="tel:{{ $lead->contact->phone }}">{{ $lead->contact->phone }}</a></li>@endif
                @if ($lead->contact->whatsapp)<li><i class="bi bi-whatsapp"></i><span>{{ $lead->contact->whatsapp }}</span></li>@endif
              </ul>
            </div>
          </div>
        @else
          <div class="lv-empty"><div class="ic"><i class="bi bi-person-plus"></i></div><b>No contact record</b><p>This older lead is not linked to a contact.</p></div>
        @endif
      </section>

      @if ($siblings->isNotEmpty())
        <section class="lv-card" aria-label="Other leads">
          <div class="lv-card-h"><i class="bi bi-people"></i>Other leads of this contact<span class="lv-count">{{ $siblings->count() }}</span></div>
          @foreach ($siblings as $s)
            @php $st = in_array($s->lead_type, $leadTypes, true) ? $s->lead_type : 'other'; @endphp
            <a class="lv-li" href="{{ url('admin/leads/' . $s->id . '/view') }}">
              <span class="ic"><i class="bi bi-funnel"></i></span>
              <span class="tx"><b>{{ $s->customer_name }}</b><span>{{ optional($s->created_at)->format('d M Y') }}</span></span>
              <span class="rt"><span class="lv-pill lv-st-{{ $st }}" style="padding:4px 9px;font-size:11px"><span class="dot"></span>{{ ucfirst($s->lead_type) }}</span></span>
            </a>
          @endforeach
        </section>
      @endif

      <section class="lv-card" aria-label="Deals">
        <div class="lv-card-h"><i class="bi bi-briefcase"></i>Deals<span class="lv-count">{{ $deals->count() }}</span><span class="sp"></span><button type="button" class="lv-link" data-go="deals">View all</button></div>
        @forelse ($deals->take(3) as $d)
          <a class="lv-li" href="{{ url('admin/deals') }}?deal={{ $d['id'] }}">
            <span class="ic"><i class="bi bi-briefcase"></i></span>
            <span class="tx"><b>{{ $d['name'] }}</b><span>{{ ($d['amount'] ?? 0) > 0 ? '₹' . number_format($d['amount']) : 'No amount' }}</span></span>
            <span class="rt"><span class="lv-stage {{ $d['stage'] === 'won' ? 'won' : ($d['stage'] === 'lost' ? 'lost' : '') }}">{{ $d['stage_label'] }}</span></span>
          </a>
        @empty
          <div class="lv-empty" style="padding:18px"><span class="lv-muted">No deals linked yet</span></div>
        @endforelse
      </section>
    </aside>
  </div>
</div>

{{-- notes + follow-ups component (safe to include twice, renders once) --}}
@include('partials.activity-assets')

<script>
(function () {
  "use strict";

  const D = @json($js);
  const L = D.lead, TYPES = D.types || [], SOURCES = D.sources || [], PLATFORMS = D.platforms || [], ADMINS = D.admins || [];
  const CSRF = @json(csrf_token());
  const R = {
    patch: @json(url('admin/leads/' . $lead->id)),
    pin: @json(url('admin/leads/' . $lead->id . '/toggle-pin')),
    emails: @json(url('admin/leads/' . $lead->id . '/emails')),
    deals: @json(url('admin/deals')),
    fileStore: @json(route('leads.attachments.store')),
    fileDestroy: @json(url('admin/leads/attachments')) + "/",
  };
  const AV_COLORS = ["#4338CA", "#0891B2", "#B45309", "#16A34A", "#DC2626", "#6D28D9", "#0D9488"];
  const DAYS = ["Sunday", "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday"];
  const $ = id => document.getElementById(id);
  const esc = s => String(s == null ? "" : s).replace(/[&<>"']/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
  const initialsOf = n => (n || "?").trim().split(/\s+/).slice(0, 2).map(p => p[0]).join("").toUpperCase() || "?";
  const colorFor = n => { let h = 0; for (let i = 0; i < (n || "").length; i++) h = n.charCodeAt(i) + ((h << 5) - h); return AV_COLORS[Math.abs(h) % AV_COLORS.length]; };
  const typeLabel = t => t ? t.charAt(0).toUpperCase() + t.slice(1) : "";
  const stCls = t => "lv-st-" + (TYPES.indexOf(t) >= 0 ? t : "other");
  const digits = n => (n || "").replace(/\D/g, "");
  const waLink = n => { const d = digits(n); return d ? "https://wa.me/" + (d.length === 10 ? "91" + d : d) : null; };
  const inr = n => "₹" + Number(n || 0).toLocaleString("en-IN", { maximumFractionDigits: 0 });
  function inrShort(n) { n = Number(n || 0); const f = (v, u) => "₹" + String(Math.round(v * 10) / 10) + u; if (n >= 1e7) return f(n / 1e7, " Cr"); if (n >= 1e5) return f(n / 1e5, " L"); if (n >= 1e3) return f(n / 1e3, "K"); return n > 0 ? "₹" + n : "₹0"; }
  const firstErr = (r, fb) => (r && (r.message || (r.errors && Object.values(r.errors)[0][0]))) || fb;

  /* ---------- dates ---------- */
  const pad = n => String(n).padStart(2, "0");
  const ymd = d => d.getFullYear() + "-" + pad(d.getMonth() + 1) + "-" + pad(d.getDate());
  const dOnly = s => (s || "").slice(0, 10);
  function parseYmd(s) { const p = dOnly(s).split("-").map(Number); return new Date(p[0], (p[1] || 1) - 1, p[2] || 1); }
  function fmtTime(t) { if (!t) return ""; const [h, m] = t.split(":"), hr = parseInt(h, 10); return (((hr + 11) % 12) + 1) + ":" + m + " " + (hr >= 12 ? "PM" : "AM"); }
  function fmtDate(d) { const x = new Date(d); return isNaN(x) ? d : x.toLocaleDateString(undefined, { day: "numeric", month: "short", year: "numeric" }); }
  function friendlyDay(s) {
    if (!s) return "";
    const today = new Date(); today.setHours(0, 0, 0, 0);
    const d = parseYmd(s), diff = Math.round((d - today) / 86400000);
    if (diff === 0) return "Today"; if (diff === 1) return "Tomorrow"; if (diff === -1) return "Yesterday";
    if (diff > 1 && diff < 7) return DAYS[d.getDay()];
    const o = { weekday: "short", day: "numeric", month: "short" }; if (d.getFullYear() !== today.getFullYear()) o.year = "numeric";
    return d.toLocaleDateString(undefined, o);
  }
  function ago(iso) {
    const t = new Date(iso).getTime(); if (!iso || isNaN(t)) return "";
    const s = Math.max(0, (Date.now() - t) / 1000);
    if (s < 60) return "just now"; if (s < 3600) return Math.floor(s / 60) + "m ago"; if (s < 86400) return Math.floor(s / 3600) + "h ago";
    if (s < 86400 * 30) return Math.floor(s / 86400) + "d ago"; return fmtDate(iso);
  }
  const dueAt = r => { if (!r.reminder_date) return null; const t = new Date(dOnly(r.reminder_date) + "T" + (r.reminder_time || "23:59:59")); return isNaN(t) ? null : t; };
  const isNote = r => (r.type || "reminder") === "note";
  const isOpenFu = r => !isNote(r) && r.status !== "completed" && r.status !== "silent";
  function isMissed(r) { if (!isOpenFu(r)) return false; if (r.status === "missed") return true; const d = dueAt(r); return d ? d.getTime() < Date.now() : false; }
  const whenText = r => r.reminder_date ? friendlyDay(r.reminder_date) + (r.reminder_time ? " · " + fmtTime(r.reminder_time) : "") : "No date";
  function fuState(r) { if (isMissed(r)) return "overdue"; return dOnly(r.reminder_date) === ymd(new Date()) ? "today" : "upcoming"; }
  const byDue = (a, b) => ((dOnly(a.reminder_date) || "9999-99-99") + (a.reminder_time || "23:59")).localeCompare((dOnly(b.reminder_date) || "9999-99-99") + (b.reminder_time || "23:59"));

  /* ---------- toast / api / popover ---------- */
  function toast(msg, kind) {
    const old = document.querySelector(".lv-toast"); if (old) old.remove();
    const t = document.createElement("div"); t.className = "lv-toast " + (kind || ""); t.textContent = msg; document.body.appendChild(t);
    setTimeout(() => t.remove(), 3200);
  }
  async function api(url, method, body) {
    const o = { method: method || "GET", headers: { "X-CSRF-TOKEN": CSRF, "X-Requested-With": "XMLHttpRequest", "Accept": "application/json" } };
    if (body) { o.headers["Content-Type"] = "application/json"; o.body = JSON.stringify(body); }
    let res; try { res = await fetch(url, o); } catch (e) { return { success: false, message: "Network problem. Check your connection." }; }
    let j; try { j = await res.json(); } catch (e) { j = { success: false, message: "Server error (" + res.status + ")" }; }
    if (res.status === 401 || res.status === 419) j.message = "Your session expired. Reload the page and sign in again.";
    j._status = res.status; return j;
  }
  let pop = null, popFor = null;
  function closePop() { if (pop) { pop.remove(); pop = null; popFor = null; } }
  function openPop(anchor, html, width) {
    if (pop && popFor === anchor) { closePop(); return null; }
    closePop();
    const el = document.createElement("div"); el.className = "lv-pop"; if (width) el.style.width = width + "px";
    el.innerHTML = html; document.body.appendChild(el); pop = el; popFor = anchor;
    const r = anchor.getBoundingClientRect();
    let left = Math.max(8, Math.min(r.left, innerWidth - el.offsetWidth - 8)), top = r.bottom + 6;
    if (top + el.offsetHeight > innerHeight - 8) top = Math.max(8, r.top - el.offsetHeight - 6);
    el.style.left = left + "px"; el.style.top = top + "px";
    return el;
  }
  document.addEventListener("mousedown", e => { if (pop && !pop.contains(e.target) && !(popFor && popFor.contains(e.target))) closePop(); });
  document.addEventListener("keydown", e => { if (e.key === "Escape" && pop) closePop(); });
  window.addEventListener("resize", closePop);

  /* ---------- header ---------- */
  function renderHead() {
    $("lvName").textContent = L.customer_name; $("lvCrumbName").textContent = L.customer_name;
    document.title = L.customer_name + " | Lead";
    const av = $("lvAv"); av.textContent = initialsOf(L.customer_name); av.style.background = colorFor(L.customer_name);
    const st = $("lvStatus"); st.className = "lv-pill " + stCls(L.lead_type); st.innerHTML = '<span class="dot"></span>' + esc(typeLabel(L.lead_type)) + '<i class="bi bi-chevron-down"></i>';
    const pin = $("lvPin"); pin.classList.toggle("pinned", !!L.is_pinned); pin.title = L.is_pinned ? "Unpin" : "Pin";
    const mail = $("lvBtnMail");
    ["data-lf-mail", "data-lf-lead", "data-lf-contact", "data-lf-company"].forEach(a => mail.removeAttribute(a));
    mail.classList.toggle("off", !L.email); mail.href = L.email ? "mailto:" + L.email : "#";
    if (L.email) { mail.setAttribute("data-lf-mail", L.email); mail.setAttribute("data-lf-lead", L.id); if (L.contact_id) mail.setAttribute("data-lf-contact", L.contact_id); if (L.company_id) mail.setAttribute("data-lf-company", L.company_id); }
    const call = $("lvBtnCall"); call.classList.toggle("off", !L.phone); call.href = L.phone ? "tel:" + L.phone : "#";
    const wa = $("lvBtnWa"), w = waLink(L.whatsapp || L.phone); wa.classList.toggle("off", !w); wa.href = w || "#";
  }

  /* ---------- about (inline edit) ---------- */
  function avatarStack(list) {
    return '<span class="lv-stack">' + list.slice(0, 4).map(a => `<span class="lv-av-sm" style="background:${colorFor(a.name)}" title="${esc(a.name)}">${esc(initialsOf(a.name))}</span>`).join("") + "</span>";
  }
  function row(label, field, html, kind, ro) {
    const empty = html === "" || html == null;
    return `<div class="lv-prop"><div class="lv-prop-l">${esc(label)}</div>
      <div class="lv-pv ${ro ? "ro" : ""}" ${ro ? "" : `tabindex="0" role="button" data-f="${field}" data-kind="${kind}" aria-label="Edit ${esc(label)}"`}>
        ${empty ? `<span class="ph">${ro ? "—" : "Add " + esc(label.toLowerCase().replace("whatsapp", "WhatsApp"))}</span>` : html}${ro ? "" : '<i class="bi bi-pencil pen"></i>'}</div></div>`;
  }
  function renderAbout() {
    $("lvAbout").innerHTML =
      row("Name", "customer_name", esc(L.customer_name), "text") +
      row("Email", "email", esc(L.email), "email") +
      row("Phone number", "phone", esc(L.phone), "tel") +
      row("WhatsApp", "whatsapp", esc(L.whatsapp), "tel") +
      row("Lead status", "lead_type", `<span class="lv-pill ${stCls(L.lead_type)}" style="padding:4px 10px;font-size:12px"><span class="dot"></span>${esc(typeLabel(L.lead_type))}</span>`, "status") +
      row("Product / interest", "product_name", esc(L.product_name), "text") +
      row("Source", "source", esc(L.source), "select") +
      (L.source === "Social Media" ? row("Platform", "social_platform", esc(L.social_platform), "select") : "") +
      row("Assigned to", "assigned", L.assigned.length ? avatarStack(L.assigned) + `<span>${esc(L.assigned.map(a => a.name).join(", "))}</span>` : "", "assign") +
      row("Created by", "", esc(L.creator), "", true) +
      row("Created", "", L.created_at ? esc(fmtDate(L.created_at)) + ` <span class="lv-muted">(${esc(ago(L.created_at))})</span>` : "", "", true);
  }
  async function saveField(field, value) {
    const res = await api(R.patch, "PATCH", { [field]: value });
    if (!res.success) { toast(firstErr(res, "Couldn't save."), "err"); return false; }
    const n = res.lead || {};
    ["customer_name", "email", "phone", "whatsapp", "product_name", "source", "social_platform", "lead_type"].forEach(k => { if (k in n) L[k] = n[k]; });
    if (Array.isArray(n.assigned_admins)) L.assigned = n.assigned_admins.map(a => ({ id: a.id, name: a.name }));
    renderAbout(); renderHead(); toast("Saved", "dark");
    return true;
  }
  function statusMenu(anchor) {
    const el = openPop(anchor, TYPES.map(t => `<button type="button" class="it" data-t="${esc(t)}"><span class="sdot ${stCls(t)}"></span><span>${esc(typeLabel(t))}</span>${t === L.lead_type ? '<i class="bi bi-check2 ck"></i>' : ""}</button>`).join(""), 200);
    if (!el) return;
    el.addEventListener("click", e => { const b = e.target.closest("[data-t]"); if (!b) return; closePop(); if (b.dataset.t !== L.lead_type) saveField("lead_type", b.dataset.t); });
  }
  function assignEdit(cell) {
    const set = new Set(L.assigned.map(a => a.id)), orig = Array.from(set).sort().join(",");
    const el = openPop(cell, `<div class="srch"><input type="text" class="form-control form-control-sm" placeholder="Team search..."></div><div class="list"></div>`, 280);
    if (!el) return;
    const input = el.querySelector("input"), list = el.querySelector(".list");
    const draw = q => { const t = (q || "").toLowerCase(); list.innerHTML = ADMINS.filter(a => a.name.toLowerCase().includes(t)).map(a => `<label class="it"><input type="checkbox" class="form-check-input m-0" value="${a.id}" ${set.has(a.id) ? "checked" : ""}><span class="lv-av-sm" style="background:${colorFor(a.name)};margin:0">${esc(initialsOf(a.name))}</span><span>${esc(a.name)}</span></label>`).join("") || '<div class="p-2 lv-muted">No one found</div>'; };
    draw(""); input.focus();
    input.addEventListener("input", () => draw(input.value));
    list.addEventListener("change", e => { const id = parseInt(e.target.value, 10); if (e.target.checked) set.add(id); else set.delete(id); });
    // save when the picker closes
    const obs = new MutationObserver(() => { if (!document.body.contains(el)) { obs.disconnect(); if (Array.from(set).sort().join(",") !== orig) saveField("assigned_admins", Array.from(set)); } });
    obs.observe(document.body, { childList: true });
  }
  function startEdit(cell) {
    if (cell.classList.contains("editing") || cell.classList.contains("ro")) return;
    const f = cell.dataset.f, kind = cell.dataset.kind;
    if (kind === "status") { statusMenu(cell); return; }
    if (kind === "assign") { assignEdit(cell); return; }
    const cur = String(L[f] == null ? "" : L[f]);
    let input;
    if (kind === "select") {
      input = document.createElement("select"); input.className = "form-select form-select-sm";
      let opts = f === "source" ? SOURCES.map(s => [s, s]) : [["", "— None —"]].concat(PLATFORMS.map(s => [s, s]));
      if (cur && !opts.some(o => o[0] === cur)) opts = opts.concat([[cur, cur]]);
      input.innerHTML = opts.map(o => `<option value="${esc(o[0])}" ${o[0] === cur ? "selected" : ""}>${esc(o[1])}</option>`).join("");
    } else {
      input = document.createElement("input"); input.type = kind === "email" ? "email" : "text"; if (kind === "tel") input.inputMode = "tel";
      input.className = "form-control form-control-sm"; input.value = cur;
    }
    const orig = cell.innerHTML; cell.classList.add("editing"); cell.innerHTML = ""; cell.appendChild(input); input.focus();
    if (input.select && kind !== "select") input.select();
    let done = false;
    const finish = async save => {
      if (done) return; done = true; cell.classList.remove("editing");
      const v = input.value.trim();
      if (save && v !== cur.trim()) { cell.innerHTML = orig; cell.classList.add("saving"); await saveField(f, v); }
      else cell.innerHTML = orig;
    };
    input.addEventListener("keydown", e => { if (e.key === "Enter") { e.preventDefault(); finish(true); } else if (e.key === "Escape") { e.preventDefault(); finish(false); } });
    input.addEventListener("blur", () => finish(true));
    if (kind === "select") input.addEventListener("change", () => finish(true));
  }

  /* ---------- activity data (from the LFActivity component) ---------- */
  let ACT = [], actReady = false, MAILS = [], mailsReady = false, FILES = D.files || [];
  const nextFu = () => ACT.filter(isOpenFu).sort(byDue)[0] || null;
  const dealChip = d => `<a class="lv-chip deal ${d.stage === "won" ? "won" : d.stage === "lost" ? "lost" : ""}" href="${esc(R.deals + "?deal=" + d.id)}"><i class="bi bi-briefcase"></i>${esc(d.name)}${d.amount > 0 ? "<b>" + esc(inrShort(d.amount)) + "</b>" : ""}<em>${esc(d.stage_label)}</em></a>`;

  function renderChips() {
    const r = nextFu();
    let h;
    if (r) { const k = fuState(r); h = `<button type="button" class="lv-chip ${k}" data-lf-followup="lead:${L.id}" title="Schedule another follow-up"><i class="bi bi-alarm"></i>${esc(k === "overdue" ? "Overdue · " + whenText(r) : whenText(r))}<span class="tx">${esc(r.note)}</span></button>`; }
    else h = actReady ? `<button type="button" class="lv-chip none" data-lf-followup="lead:${L.id}"><i class="bi bi-plus-lg"></i>Schedule follow-up</button>` : "";
    h += D.deals.slice(0, 2).map(dealChip).join("");
    if (D.deals.length > 2) h += `<button type="button" class="lv-chip none" data-go="deals">+${D.deals.length - 2} more deals</button>`;
    if (!D.deals.length) h += `<span class="lv-muted" style="font-size:13px"><i class="bi bi-briefcase me-1"></i>No deals linked</span>`;
    $("lvChips").innerHTML = h;
  }

  /* ---------- overview ---------- */
  const card = (title, icon, body, action) => `<section class="lv-card"><div class="lv-card-h"><i class="bi bi-${icon}"></i>${title}<span class="sp"></span>${action || ""}</div>${body}</section>`;
  const emptyBox = (icon, title, text, btn) => `<div class="lv-empty"><div class="ic"><i class="bi bi-${icon}"></i></div><b>${esc(title)}</b><p>${esc(text)}</p>${btn || ""}</div>`;
  function renderOverview() {
    const notes = ACT.filter(isNote).sort((a, b) => b.id - a.id), openFus = ACT.filter(isOpenFu), late = openFus.filter(isMissed).length;
    const openVal = D.deals.filter(d => d.stage !== "won" && d.stage !== "lost").reduce((s, d) => s + (+d.amount || 0), 0);
    const kpi = (tab, label, val, cls) => `<button type="button" class="lv-kpi ${cls || ""}" data-go="${tab}"><small>${label}</small><b>${val}</b></button>`;
    let h = `<div class="lv-kpis">${kpi("activity", "Notes", actReady ? notes.length : "…")}${kpi("activity", "Open follow-ups", actReady ? openFus.length : "…", late ? "late" : "")}${kpi("emails", "Emails sent", mailsReady ? MAILS.filter(m => m.status === "sent").length : "…")}${kpi("files", "Files", FILES.length)}${kpi("deals", "Open pipeline", esc(inrShort(openVal)))}</div><div class="lv-ov">`;

    // next follow-up
    const r = nextFu();
    if (r) {
      const k = fuState(r);
      h += card("Next follow-up", "alarm", `<div class="lv-hero ${k}"><small>${k === "overdue" ? "Needs attention" : k === "today" ? "Due today" : "Upcoming"}</small><div class="when">${esc(whenText(r))}</div><div class="note">${esc(r.note)}</div><div class="foot"><button type="button" class="lv-sm primary" data-done="${r.id}"><i class="bi bi-check2-circle"></i>Mark done</button><button type="button" class="lv-sm" data-go="activity"><i class="bi bi-clock-history"></i>Snooze / manage</button></div></div>`);
    } else {
      h += card("Next follow-up", "alarm", actReady ? emptyBox("alarm", "Nothing scheduled", "Set a follow-up so this lead never goes cold.", `<button type="button" class="lv-sm primary" data-lf-followup="lead:${L.id}"><i class="bi bi-plus-lg"></i>Schedule follow-up</button>`) : '<div class="lv-empty">Loading…</div>');
    }

    // latest notes
    h += card("Latest notes", "sticky", notes.length
      ? notes.slice(0, 3).map(n => { const s = n.subject; return `<button type="button" class="lv-li" data-go="activity"><span class="ic note"><i class="bi bi-sticky"></i></span><span class="tx"><b>${esc(n.note.replace(/[*~]/g, "").slice(0, 90))}</b><span>${esc(n.created_by ? n.created_by.name : "")}${s && !(s.type === "lead" && s.id === L.id) ? " · on " + esc(s.type + ": " + s.label) : ""}</span></span><span class="rt">${esc(ago(n.created_at))}</span></button>`; }).join("")
      : (actReady ? emptyBox("sticky", "No notes yet", "Log a call, meeting or any detail.", `<button type="button" class="lv-sm primary" data-lf-note="lead:${L.id}"><i class="bi bi-plus-lg"></i>Add note</button>`) : '<div class="lv-empty">Loading…</div>'),
      notes.length ? '<button type="button" class="lv-link" data-go="activity">View all</button>' : "");

    // recent emails
    h += card("Recent emails", "envelope", MAILS.length
      ? MAILS.slice(0, 3).map(m => `<button type="button" class="lv-li" data-go="emails" data-mail="${m.id}"><span class="ic ${m.status === "sent" ? "ok" : "bad"}"><i class="bi bi-${m.status === "sent" ? "envelope-check" : "exclamation-triangle"}"></i></span><span class="tx"><b>${esc(m.subject)}</b><span>${esc(m.preview || "To " + m.to.join(", "))}</span></span><span class="rt">${esc(ago(m.sent_at))}</span></button>`).join("")
      : (mailsReady ? emptyBox("envelope", "No emails yet", L.email ? "Emails you send from here are logged on this lead." : "Add an email address to start emailing this lead.") : '<div class="lv-empty">Loading…</div>'),
      MAILS.length ? '<button type="button" class="lv-link" data-go="emails">View all</button>' : "");

    // files
    h += card("Recent files", "paperclip", FILES.length
      ? FILES.slice().sort((a, b) => b.id - a.id).slice(0, 3).map(f => `<a class="lv-li" href="${esc(f.file_url)}" target="_blank" rel="noopener"><span class="ic"><i class="bi ${fileIcon(f.mime_type)}"></i></span><span class="tx"><b>${esc(f.file_name)}</b><span>${esc(f.file_size_label || "")}${f.uploader ? " · " + esc(f.uploader.name) : ""}</span></span></a>`).join("")
      : emptyBox("paperclip", "No files attached", "Quotes, KYC, brochures — keep them with the lead.", '<button type="button" class="lv-sm primary" data-go="files"><i class="bi bi-cloud-arrow-up"></i>Upload file</button>'),
      FILES.length ? '<button type="button" class="lv-link" data-go="files">View all</button>' : "");

    h += "</div>";
    $("lvOverview").innerHTML = h;
  }

  /* ---------- tabs ---------- */
  function showTab(name, push) {
    if (!document.querySelector(`.lv-pane[data-pane="${name}"]`)) name = "overview";
    document.querySelectorAll(".lv-tab").forEach(t => t.classList.toggle("active", t.dataset.tab === name));
    document.querySelectorAll(".lv-pane").forEach(p => p.classList.toggle("d-none", p.dataset.pane !== name));
    if (push !== false) history.replaceState(null, "", "#" + name);
  }

  /* ---------- emails ---------- */
  async function loadEmails() {
    const res = await api(R.emails);
    mailsReady = true;
    MAILS = res.success ? (res.emails || []) : [];
    $("lvNMail").textContent = MAILS.length; $("lvMailCount").textContent = MAILS.length;
    renderMails(); renderOverview();
    if (!res.success) $("lvMails").innerHTML = emptyBox("exclamation-triangle", "Couldn't load emails", firstErr(res, "Try again in a moment."));
  }
  function renderMails() {
    if (!MAILS.length) { $("lvMails").innerHTML = emptyBox("envelope", "No emails logged yet", L.email ? "Emails sent to this lead from the CRM appear here with their full content." : "Add an email address to this lead first."); return; }
    $("lvMails").innerHTML = MAILS.map(m => `<div class="lv-mail" data-id="${m.id}">
      <button type="button" class="lv-mail-h" aria-expanded="false">
        <span class="lv-li" style="padding:0;border:0;width:auto"><span class="ic ${m.status === "sent" ? "ok" : "bad"}"><i class="bi bi-${m.status === "sent" ? "envelope-check" : "exclamation-triangle"}"></i></span></span>
        <span class="tx"><b>${esc(m.subject)}</b><span>${esc(m.preview || "To " + m.to.join(", "))}</span></span>
        <span class="rt">${m.files ? `<i class="bi bi-paperclip"></i>${m.files}` : ""}<span class="lv-badge ${m.status === "sent" ? "" : "failed"}">${esc(m.status)}</span><span title="${esc(fmtDate(m.sent_at))}">${esc(ago(m.sent_at))}</span><i class="bi bi-chevron-down"></i></span>
      </button><div class="lv-mail-b d-none"></div></div>`).join("");
  }
  async function toggleMail(box) {
    const body = box.querySelector(".lv-mail-b"), open = !box.classList.contains("open");
    box.classList.toggle("open", open); body.classList.toggle("d-none", !open);
    box.querySelector(".lv-mail-h").setAttribute("aria-expanded", open ? "true" : "false");
    if (!open || body.dataset.loaded) return;
    body.innerHTML = '<div class="lv-muted" style="padding:10px 0">Loading…</div>';
    const res = await api(R.emails + "/" + box.dataset.id);
    if (!res.success) { body.innerHTML = `<div class="lv-mail-err">${esc(firstErr(res, "Couldn't load this email."))}</div>`; return; }
    const m = res.email; body.dataset.loaded = "1";
    body.innerHTML = `<div class="lv-mail-meta"><span>From</span><b>${esc(m.from)}${m.by ? " (" + esc(m.by) + ")" : ""}</b><span>To</span><b>${esc((m.to || []).join(", "))}</b>${(m.cc || []).length ? `<span>Cc</span><b>${esc(m.cc.join(", "))}</b>` : ""}${(m.bcc || []).length ? `<span>Bcc</span><b>${esc(m.bcc.join(", "))}</b>` : ""}<span>Date</span><b>${esc(new Date(m.sent_at).toLocaleString())}</b></div>
      ${m.error ? `<div class="lv-mail-err"><i class="bi bi-exclamation-triangle me-1"></i>${esc(m.error)}</div>` : ""}
      <iframe class="lv-mail-frame" sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox" title="Email body"></iframe>
      ${(m.attachments || []).length ? `<div class="lv-mail-files">${m.attachments.map(a => `<span><i class="bi bi-paperclip me-1"></i>${esc(a.name)}</span>`).join("")}</div>` : ""}`;
    const fr = body.querySelector("iframe");
    fr.addEventListener("load", () => { try { fr.style.height = Math.min(600, fr.contentDocument.documentElement.scrollHeight + 4) + "px"; } catch (e) { /* ignore */ } });
    fr.srcdoc = '<base target="_blank"><style>body{font:14px/1.55 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;color:#1E2233;margin:12px;word-break:break-word}a{color:#4338CA}</style>' + (m.body_html || '<p style="color:#888">(empty message)</p>');
  }

  /* ---------- files ---------- */
  function fileIcon(mime) {
    if (!mime) return "bi-file-earmark"; if (mime.includes("pdf")) return "bi-file-earmark-pdf"; if (mime.includes("image")) return "bi-file-earmark-image";
    if (mime.includes("sheet") || mime.includes("excel") || mime.includes("csv")) return "bi-file-earmark-spreadsheet"; if (mime.includes("word")) return "bi-file-earmark-word";
    if (mime.includes("zip")) return "bi-file-earmark-zip"; return "bi-file-earmark";
  }
  function renderFiles() {
    const a = FILES.slice().sort((x, y) => y.id - x.id);
    $("lvNFiles").textContent = a.length;
    $("lvFiles").innerHTML = a.length
      ? `<div class="lv-card-h"><i class="bi bi-paperclip"></i>Files<span class="lv-count">${a.length}</span></div>` + a.map(f => `<div class="lv-file"><span class="lv-li" style="padding:0;border:0;width:auto"><span class="ic"><i class="bi ${fileIcon(f.mime_type)}"></i></span></span><div class="grow"><div class="nm">${esc(f.file_name)}</div><div class="mt">${esc(f.file_size_label || "")}${f.uploader ? " · " + esc(f.uploader.name) : ""}${f.created_at ? " · " + esc(ago(f.created_at)) : ""}</div></div>
          <a class="lv-iconbtn" href="${esc(f.file_url)}" target="_blank" rel="noopener" title="Download" aria-label="Download"><i class="bi bi-download"></i></a>
          <button type="button" class="lv-iconbtn" data-rmfile="${f.id}" title="Delete" aria-label="Delete file"><i class="bi bi-trash"></i></button></div>`).join("")
      : emptyBox("paperclip", "No files attached yet", "Upload a quote, ID proof or brochure — max 10 MB (pdf, images, office files, csv, zip, txt).");
  }
  async function reloadFiles() { const res = await api(R.patch); if (res.success && res.lead) { FILES = res.lead.attachments || []; renderFiles(); renderOverview(); } }
  function upload(file) {
    const drop = $("lvDrop"), prog = $("lvProg"), setPct = p => { $("lvProgFill").style.width = p + "%"; $("lvProgPct").textContent = p + "%"; };
    drop.style.pointerEvents = "none"; drop.style.opacity = ".5"; $("lvProgName").textContent = file.name; setPct(0); prog.classList.remove("d-none");
    const fd = new FormData(); fd.append("lead_id", L.id); fd.append("attachment", file);
    const x = new XMLHttpRequest(); x.open("POST", R.fileStore);
    x.setRequestHeader("X-CSRF-TOKEN", CSRF); x.setRequestHeader("X-Requested-With", "XMLHttpRequest"); x.setRequestHeader("Accept", "application/json");
    x.upload.addEventListener("progress", e => { if (e.lengthComputable) setPct(Math.round(e.loaded / e.total * 100)); });
    const end = (msg, kind) => { $("lvFileInput").value = ""; drop.style.pointerEvents = ""; drop.style.opacity = ""; prog.classList.add("d-none"); toast(msg, kind); if (!kind) reloadFiles(); };
    x.onload = () => { let r; try { r = JSON.parse(x.responseText); } catch (e) { r = { success: false }; } r.success ? end("File uploaded") : end(firstErr(r, "Couldn't upload the file."), "err"); };
    x.onerror = () => end("Upload failed — check your connection.", "err");
    x.send(fd);
  }

  /* ---------- events ---------- */
  document.addEventListener("click", async e => {
    const tab = e.target.closest(".lv-tab"); if (tab) { showTab(tab.dataset.tab); return; }
    const go = e.target.closest("[data-go]");
    if (go) { showTab(go.dataset.go); if (go.dataset.mail) { const b = document.querySelector(`.lv-mail[data-id="${go.dataset.mail}"]`); if (b && !b.classList.contains("open")) toggleMail(b); } window.scrollTo({ top: 0, behavior: "smooth" }); return; }
    const mh = e.target.closest(".lv-mail-h"); if (mh) { toggleMail(mh.parentElement); return; }
    const done = e.target.closest("[data-done]");
    if (done) {
      const url = ((window.LF_ACTIVITY_CONFIG || {}).routes || {}).status; if (!url) return;
      const res = await api(url.replace("__ID__", done.dataset.done), "POST", { status: "completed" });
      if (!res.success) { toast(firstErr(res, "Couldn't update the follow-up."), "err"); return; }
      toast("Marked as done", "dark");
      if (window.LFActivity) LFActivity.refresh($("lvActivity"));
      if (window.GlobalReminders && GlobalReminders.refresh) GlobalReminders.refresh();
      return;
    }
    const rm = e.target.closest("[data-rmfile]");
    if (rm) { if (!confirm("Delete this file?")) return; const res = await api(R.fileDestroy + rm.dataset.rmfile, "DELETE"); if (!res.success) { toast("Couldn't delete the file.", "err"); return; } reloadFiles(); return; }
    const cell = e.target.closest(".lv-pv[data-f]"); if (cell) startEdit(cell);
  });
  document.addEventListener("keydown", e => { if (e.key === "Enter" && e.target.matches && e.target.matches(".lv-pv[data-f]")) { e.preventDefault(); startEdit(e.target); } });
  $("lvStatus").addEventListener("click", e => statusMenu(e.currentTarget));
  $("lvPin").addEventListener("click", async () => {
    const res = await api(R.pin, "POST"); if (!res.success) return;
    L.is_pinned = res.is_pinned; renderHead(); toast(L.is_pinned ? "Pinned" : "Unpinned", "dark");
  });
  const drop = $("lvDrop");
  $("lvFileInput").addEventListener("change", e => { const f = e.target.files[0]; if (f) upload(f); });
  ["dragenter", "dragover"].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.add("over"); }));
  ["dragleave", "drop"].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.remove("over"); }));
  drop.addEventListener("drop", e => { const f = e.dataTransfer.files[0]; if (f) upload(f); });

  // notes + follow-ups component
  window.addEventListener("lfactivity:loaded", e => {
    const d = e.detail || {};
    if (d.subject_type !== "lead" || +d.subject_id !== L.id) return;
    ACT = d.items || []; actReady = true;
    const late = ACT.filter(isMissed).length, n = $("lvNAct");
    n.textContent = d.count; n.classList.toggle("late", late > 0);
    renderChips(); renderOverview();
  });
  // an e-mail was just sent from the composer for this lead
  window.addEventListener("lfmail:sent", e => { const d = e.detail || {}; if (!d.lead_id || +d.lead_id === L.id) loadEmails(); });

  /* ---------- boot ---------- */
  renderHead(); renderAbout(); renderChips(); renderOverview(); renderFiles();
  showTab((location.hash || "").replace("#", "") || "overview", false);
  loadEmails();
})();
</script>
@endsection