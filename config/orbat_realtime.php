<?php

return [
    'enabled' => env('ORBAT_REALTIME_ENABLED', false),
    'app_id' => env('REVERB_APP_ID'),
    'key' => env('REVERB_APP_KEY'),
    'secret' => env('REVERB_APP_SECRET'),
    'public_url' => env('ORBAT_REVERB_PUBLIC_URL', 'ws://127.0.0.1:8080'),
];
