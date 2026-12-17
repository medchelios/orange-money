<?php

return [
    'base_url' => env('ORANGE_MONEY_B2B_BASE_URL', 'https://api.orange.com'),
    'client_id' => env('ORANGE_MONEY_B2B_CLIENT_ID'),
    'client_secret' => env('ORANGE_MONEY_B2B_CLIENT_SECRET'),

    // bw, cd, cf, ci, cm, gn, gw, lr, ma, mg, ml, sl, sn, or sx (sandbox).
    'country' => env('ORANGE_MONEY_COUNTRY', 'gn'),

    // Leave empty to use the country's currency (GNF in Guinea, OUV in the sandbox).
    'currency' => env('ORANGE_MONEY_CURRENCY'),

    // HTTP timeout in seconds.
    'timeout' => env('ORANGE_MONEY_TIMEOUT', 30),

    'callback' => [
        // Registers the notification routes under the path below.
        'enabled' => env('ORANGE_MONEY_CALLBACK_ENABLED', false),
        'path' => env('ORANGE_MONEY_CALLBACK_PATH', 'orange-money'),
        // Exact Authorization header Orange sends back, e.g. "Basic dXNlcjpwYXNz".
        'auth_header' => env('ORANGE_MONEY_B2B_AUTH_HEADER'),
    ],
];
