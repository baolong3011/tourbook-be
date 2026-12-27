<?php

// Limits of the chatbot (step 3.4). Every number can be changed with an environment variable.
return [
    'limits' => [
        'guest' => ['minute' => (int) env('AI_GUEST_MINUTE', 3), 'day' => (int) env('AI_GUEST_DAY', 5)],
        'user' => ['minute' => (int) env('AI_USER_MINUTE', 5), 'day' => (int) env('AI_USER_DAY', 20)],
        'admin' => ['minute' => (int) env('AI_ADMIN_MINUTE', 6), 'day' => (int) env('AI_ADMIN_DAY', 30)],
        // Guests behind one address, such as a class or an office. Stops a guest who keeps clearing cookies.
        'address' => ['minute' => (int) env('AI_ADDRESS_MINUTE', 8), 'day' => (int) env('AI_ADDRESS_DAY', 30)],
        // Everyone together. Must stay below the quota shown in Google AI Studio.
        'site' => ['minute' => (int) env('AI_SITE_MINUTE', 8), 'day' => (int) env('AI_SITE_DAY', 200)],
    ],

    // Paid price of Gemini 2.5 Flash in USD per million tokens. Used for an estimate only.
    'price' => ['in' => (float) env('AI_PRICE_IN', 0.30), 'out' => (float) env('AI_PRICE_OUT', 2.50), 'vnd' => (float) env('AI_USD_VND', 26000)],

    // The web server proves who it is with the identity token that Vercel signs for each deployment.
    'vercel' => [
        'required' => env('APP_ENV', 'production') !== 'local',
        'issuer' => 'https://oidc.vercel.com/tour-book',
        'audience' => 'https://vercel.com/tour-book',
        'subject' => 'owner:tour-book:project:tourbook-web:environment:production',
    ],
];
