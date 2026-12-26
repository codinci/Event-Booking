<?php

return [
    // Turns this installation into a public demo with invented data. Off unless set
    // to exactly "true", and then the app refuses to run if App\Demo\DemoGuard finds
    // anything real within reach.
    'enabled' => env('DEMO_MODE') === true,

    // Each visitor's private copy of the data. Everything in here is disposable.
    'path' => env('DEMO_PATH', storage_path('demo')),

    // A copy nobody has used for this long is deleted.
    'idle_minutes' => max(5, (int) env('DEMO_IDLE_MINUTES', 60)),

    // Creating one more than this deletes the copy that was used longest ago.
    'max_visitors' => max(1, (int) env('DEMO_MAX_VISITORS', 200)),

    // New copies per IP address and hour.
    'new_per_hour' => max(1, (int) env('DEMO_NEW_PER_HOUR', 20)),

    // Where a hosting proxy puts the visitor's real address. Leave empty unless the
    // proxy always sets it, or visitors could choose their own.
    'client_ip_header' => env('DEMO_CLIENT_IP_HEADER'),
];
