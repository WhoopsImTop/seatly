<?php

return [
    'guest_portal_url' => env('GUEST_PORTAL_URL', 'http://localhost:3000'),

    'allergy_options' => [
        'Gluten',
        'Laktose',
        'Nüsse',
        'Erdnüsse',
        'Schalentiere',
        'Fisch',
        'Eier',
        'Soja',
        'Sellerie',
        'Senf',
        'Sesam',
        'Lupinen',
    ],

    'default_plan' => 'starter',

    'vapid' => [
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'subject' => env('VAPID_SUBJECT', 'mailto:hello@example.com'),
    ],

    'plans' => [
        'starter' => [
            'name' => 'Starter',
            'price_eur' => 0,
            'description' => 'Grundfunktionen für ein Restaurant',
        ],
        'pro' => [
            'name' => 'Pro',
            'price_eur' => 49,
            'description' => 'Erweiterte Auswertungen und Prioritäts-Support',
        ],
    ],
];
