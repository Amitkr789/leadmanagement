<?php

/*
 * Dashboard widget catalogue — the single source of truth for BOTH the server (validation) and the browser
 * (the widget library, default sizes). The drawing code for each widget lives in public/assets/js/lf-dashboard.js
 * under the same id.
 *
 *   w    = default width in grid columns (the grid has 12)      min / max = how far it may be resized
 *   super = only super admins may place it (it shows whole-team numbers)
 *
 * To add a widget: add it here, then add a function with the same id to the registry in lf-dashboard.js.
 */

return [

    // widths a widget can snap to (columns out of 12): quarter, third, half, two-thirds, full
    'widths' => [3, 4, 6, 8, 12],

    'max_widgets_per_dashboard' => 30,
    'max_dashboards_per_admin' => 15,
    'name_max' => 60,

    'widgets' => [
        // ------------------------------------------------------------------ key metrics
        'kpi_leads'         => ['title' => 'New leads',          'group' => 'Key metrics', 'icon' => 'person-lines-fill',  'desc' => 'Leads created in the range, with change vs the previous period.', 'w' => 3, 'min' => 3, 'max' => 6],
        'kpi_converted'     => ['title' => 'Converted',          'group' => 'Key metrics', 'icon' => 'trophy',             'desc' => 'Leads that became customers, and the conversion rate.',           'w' => 3, 'min' => 3, 'max' => 6],
        'kpi_revenue'       => ['title' => 'Revenue',            'group' => 'Key metrics', 'icon' => 'cash-stack',         'desc' => 'Invoiced revenue with a trend line.',                              'w' => 3, 'min' => 3, 'max' => 6],
        'kpi_tasks_done'    => ['title' => 'Tasks completed',    'group' => 'Key metrics', 'icon' => 'check2-square',      'desc' => 'Completed tasks vs the previous period.',                          'w' => 3, 'min' => 3, 'max' => 6],
        'kpi_reminders'     => ['title' => 'Open reminders',     'group' => 'Key metrics', 'icon' => 'bell',               'desc' => 'Scheduled reminders, how many are overdue or due today.',          'w' => 3, 'min' => 3, 'max' => 6],
        'kpi_ads'           => ['title' => 'Ad leads (Meta)',    'group' => 'Key metrics', 'icon' => 'facebook',           'desc' => 'Leads that came from Meta / Facebook ads.',                        'w' => 3, 'min' => 3, 'max' => 6],
        'kpi_avg_invoice'   => ['title' => 'Avg. invoice value', 'group' => 'Key metrics', 'icon' => 'receipt',            'desc' => 'Average value of invoices in the range.',                          'w' => 3, 'min' => 3, 'max' => 6],
        'kpi_tasks_overdue' => ['title' => 'Tasks overdue',      'group' => 'Key metrics', 'icon' => 'exclamation-triangle', 'desc' => 'Tasks that are past their due date.',                           'w' => 3, 'min' => 3, 'max' => 6],

        // ------------------------------------------------------------------ charts & panels
        'trend'         => ['title' => 'Performance trend',  'group' => 'Charts',       'icon' => 'graph-up',        'desc' => 'Leads, conversions or revenue over time (switch metric on the card).', 'w' => 8, 'min' => 6, 'max' => 12],
        'pipeline'      => ['title' => 'Lead pipeline',      'group' => 'Charts',       'icon' => 'funnel',          'desc' => 'New leads split by type: hot, warm, cold, converted, dealer.',          'w' => 4, 'min' => 4, 'max' => 12],
        'sources'       => ['title' => 'Leads by source',    'group' => 'Charts',       'icon' => 'pie-chart',       'desc' => 'Where your leads come from.',                                           'w' => 4, 'min' => 4, 'max' => 8],
        'focus'         => ['title' => 'Today’s focus',      'group' => 'Productivity', 'icon' => 'bullseye',        'desc' => 'Late and due-today reminders, late tasks, and the next reminders.',      'w' => 4, 'min' => 4, 'max' => 8],
        'ads'           => ['title' => 'Ad leads funnel',    'group' => 'Marketing',    'icon' => 'megaphone',       'desc' => 'Meta lead-ads: received, converted, pending, discarded.',               'w' => 4, 'min' => 4, 'max' => 12],
        'billing'       => ['title' => 'Billing snapshot',   'group' => 'Billing',      'icon' => 'receipt-cutoff',  'desc' => 'Invoices, quotations and proforma totals.',                             'w' => 4, 'min' => 4, 'max' => 8],
        'top_customers' => ['title' => 'Top customers',      'group' => 'Billing',      'icon' => 'people',          'desc' => 'Customers ranked by invoiced revenue.',                                 'w' => 4, 'min' => 4, 'max' => 12],
        'recent_leads'  => ['title' => 'Recent leads',       'group' => 'Leads',        'icon' => 'person-plus',     'desc' => 'The latest leads, one click to open.',                                  'w' => 4, 'min' => 4, 'max' => 12],

        // ------------------------------------------------------------------ not on the default dashboard — add from the library
        'recent_bills'  => ['title' => 'Recent invoices',    'group' => 'Billing',      'icon' => 'file-earmark-text', 'desc' => 'The latest invoices.',                                                'w' => 4, 'min' => 4, 'max' => 12],
        'inbox'         => ['title' => 'Chat & inventory',   'group' => 'Chat',         'icon' => 'chat-dots',       'desc' => 'WhatsApp conversations (escalated, unassigned) and stock overview.',    'w' => 4, 'min' => 4, 'max' => 8],
        'leaderboard'   => ['title' => 'Team leaderboard',   'group' => 'Team',         'icon' => 'trophy',          'desc' => 'Leads, revenue and tasks per team member (super admin, All team).',     'w' => 12, 'min' => 6, 'max' => 12, 'super' => true],
    ],

    // what a brand-new dashboard looks like (also what "Reset" restores). Order = order on screen.
    'default' => [
        ['id' => 'kpi_leads', 'w' => 3], ['id' => 'kpi_converted', 'w' => 3], ['id' => 'kpi_revenue', 'w' => 3], ['id' => 'kpi_tasks_done', 'w' => 3],
        ['id' => 'kpi_reminders', 'w' => 3], ['id' => 'kpi_ads', 'w' => 3], ['id' => 'kpi_avg_invoice', 'w' => 3], ['id' => 'kpi_tasks_overdue', 'w' => 3],
        ['id' => 'trend', 'w' => 8], ['id' => 'focus', 'w' => 4],
        ['id' => 'pipeline', 'w' => 4], ['id' => 'sources', 'w' => 4], ['id' => 'billing', 'w' => 4],
        ['id' => 'ads', 'w' => 4], ['id' => 'top_customers', 'w' => 4], ['id' => 'recent_leads', 'w' => 4],
    ],
];