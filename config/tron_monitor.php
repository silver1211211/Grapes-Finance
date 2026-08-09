<?php

return [
    'provider_url' => rtrim((string) env('TRON_MONITOR_PROVIDER_URL', env('TRON_FULL_HOST', 'https://api.trongrid.io')), '/'),
    'api_key' => env('TRON_MONITOR_API_KEY'),
    'poll_seconds' => max(1, (int) env('TRON_MONITOR_POLL_SECONDS', 3)),
    'request_timeout' => max(1, (int) env('TRON_MONITOR_REQUEST_TIMEOUT', 15)),
    'retry_seconds' => max(1, (int) env('TRON_MONITOR_RETRY_SECONDS', 5)),
    'start_block' => env('TRON_MONITOR_START_BLOCK'),
];
