<?php
return [
    'socket_client_ip' => env('PIGARDEN_SOCKET_CLIENT_IP', '127.0.0.1'),
    'socket_client_port' => env('PIGARDEN_SOCKET_CLIENT_PORT', 8084),
    'socket_client_user' => env('PIGARDEN_SOCKET_CLIENT_USER', ''),
    'socket_client_pwd' => env('PIGARDEN_SOCKET_CLIENT_PWD', ''),

    // Seconds to wait when opening the socket to piGarden. Keep it short: an
    // unreachable Pi must fail fast, otherwise every page blocks on the TCP
    // connect timeout (a page renders more than one status call).
    'socket_client_connect_timeout' => env('PIGARDEN_SOCKET_CLIENT_CONNECT_TIMEOUT', 5),
    // Seconds to wait for piGarden's reply once connected (building the status
    // is a fork-heavy bash script on the Pi, so allow more than the connect).
    // An open/close is slower still — valve pulse, rain checks, then the status
    // itself — and at 15s it timed out mid-command: the valve had moved but the
    // UI reported an error. The request is async, so a longer wait costs the
    // page nothing.
    'socket_client_read_timeout' => env('PIGARDEN_SOCKET_CLIENT_READ_TIMEOUT', 30),

    // Seconds the status is shared between all the visitors of the public page and
    // of /jsonDashboardStatus (0 = ask piGarden every time)
    'status_cache_seconds' => env('PIGARDEN_STATUS_CACHE_SECONDS', 5),

    // Seconds between two attempts to save the schedules of a zone
    'schedule_retry_delay' => 2,

    'tz' => env('PIGARDEN_TZ', 'Europe/Rome'),

    // Read via config() (not env()) in routes so it keeps working with `php artisan config:cache`
    'force_https' => env('APP_FORCE_HTTPS', false),
    'pigarden_version_support' => [
        'ver' => 0,
        'sub' => 6,
    ],

    'cron_in' => [
        'start' => [ 0, 5, 10, 15, 30, 60, 120, 180, 240, 300, 600 ],
        'length' => [ 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 15, 20, 30, 60, 120, 180, 240, 300 ]
    ],

    'timeout_json_dashboard_status' => env('PIGARDEN_TIMEOUT_DASHBOARD_STATUS', 20000),

    'max_record_log' => env('PIGARDEN_MAX_RECORD_LOG', 0),

    // Days the routine log lines are kept ("not raining", weather readings, status
    // requests). Solenoids, commands, warnings and errors always stay (0 = keep all).
    'routine_log_days' => env('PIGARDEN_ROUTINE_LOG_DAYS', 0),

    'version' => [
        'ver' => 0,
        'sub' => 6,
        'rel' => 2
    ],
];
