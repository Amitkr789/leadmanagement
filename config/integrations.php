<?php

/*
 | Integrations hub settings.
 |  handlers   = connectors that exist in CODE today (key => label). A module can be linked to one of them.
 |               Adding a new connector means writing it in IntegrationController, then listing it here.
 |  categories = groups shown in the hub and in the module form (key => [label, bootstrap icon]).
 */
return [
    'handlers' => [
        'gmail'        => 'Gmail',
        'yahoo'        => 'Yahoo Mail',
        'outlook'      => 'Outlook / Hotmail',
        'microsoft365' => 'Microsoft 365',
        'zoho'         => 'Zoho Mail',
        'custom'       => 'Custom SMTP',
    ],

    'categories' => [
        'email'     => ['Email', 'envelope'],
        'calendar'  => ['Calendar', 'calendar3'],
        'messaging' => ['Messaging', 'chat-dots'],
        'social'    => ['Social media', 'share'],
        'telephony' => ['Calls & SMS', 'telephone'],
        'payments'  => ['Payments', 'credit-card'],
        'developer' => ['Developer', 'code-slash'],
        'other'     => ['Other', 'grid'],
    ],
];