<?php

/*
 | Which URL needs which module. The first matching pattern wins.
 |   'module_key'            company needs that module
 |   ['a', 'b']              company needs at least one of them
 |   '*'                     always open (even without a plan)
 | A URL that matches nothing here (dashboard, users, profile) is open to every company with a usable plan.
 | The keys are the "Key" column on the Modules page (console), e.g. leads, deals, support_tickets.
 */
return [
    'paths' => [
        // always open, even with no plan: pay / sign out / profile, and the polls the top bar runs on every page
        'admin/plan*'                => '*',
        'admin/profile*'             => '*',
        'admin/logout'               => '*',
        'admin/leads/reminders*'     => '*',
        'admin/tasks-notifications*' => '*',
        'admin/reminders/data' => '*',

        // lookups shared by several pages (the leads, contacts, companies and deals screens all use them)
        'admin/leads/contacts*'  => ['leads', 'contacts', 'companies', 'deals'],
        'admin/leads/companies*' => ['leads', 'contacts', 'companies', 'deals'],
        'admin/leads/deals*'     => ['leads', 'deals'],

        'admin/leads*'          => 'leads',
        'admin/deals*'          => 'deals',
        'admin/contacts*'       => 'contacts',
        'admin/companies*'      => 'companies',
        'admin/tickets*'        => 'support_tickets',
        'admin/tasks*'          => 'tasks',
        'admin/reminders*'      => 'tasks',
        'admin/chat*'           => 'chat',
        'admin/knowledge-base*' => 'knowledge_base',
        'admin/chatbot-settings*' => 'ai_chatbot',

        // pages that are no longer in the sidebar but still exist
        'admin/inventory*'      => 'products',
        'admin/meta-leads*'     => 'meta_leads',
        'admin/billing*'        => 'quotes_invoices',
    ],
];