<?php

return [
    'enabled' => env('AUDIT_LOG_ENABLED', true),

    'slow_query_ms' => (int) env('SLOW_QUERY_LOG_MS', 250),

    'cumulative_query_ms' => (int) env('CUMULATIVE_QUERY_LOG_MS', 750),
];
