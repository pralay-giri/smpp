<?php

return [
    'jcli_host' => env('JASMIN_JCLI_HOST', 'jasmin'),
    'jcli_port' => (int) env('JASMIN_JCLI_PORT', 8990),
    'jcli_user' => env('JASMIN_JCLI_USER', 'jcliadmin'),
    'jcli_password' => env('JASMIN_JCLI_PASSWORD', 'jclipwd'),

    'http_host' => env('JASMIN_HTTP_HOST', 'jasmin'),
    'http_port' => (int) env('JASMIN_HTTP_PORT', 1401),
    'api_user' => env('JASMIN_API_USER', 'smpp_tester'),
    'api_password' => env('JASMIN_API_PASSWORD', 'smpp_tester_pwd'),

    'dlr_callback_host' => env('DLR_CALLBACK_HOST', 'smpp-ui'),
    'dlr_callback_port' => (int) env('DLR_CALLBACK_PORT', 80),

    'log_dir' => env('JASMIN_LOG_DIR', '/app/logs/jasmin'),
    'tz_offset_minutes' => (int) env('TZ_OFFSET_MINUTES', 330),
];
