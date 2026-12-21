<?php

return [
    /*
    |--------------------------------------------------------------------------
    | External Stock Management App
    |--------------------------------------------------------------------------
    | All stock-sync credentials live in .env so they are never stored in the
    | database. After editing .env run `php artisan config:clear` (or
    | `config:cache` in production).
    */

    'enabled' => filter_var(env('STOCK_SYNC_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

    'base_url' => rtrim(trim((string) env('STOCK_SYNC_BASE_URL', '')), '/'),

    'api_key' => trim((string) env('STOCK_SYNC_API_KEY', '')),

    'timeout' => max(1, min(120, (int) env('STOCK_SYNC_TIMEOUT', 15))),

    'auto_push' => filter_var(env('STOCK_SYNC_AUTO_PUSH', true), FILTER_VALIDATE_BOOLEAN),

    'auto_pull' => filter_var(env('STOCK_SYNC_AUTO_PULL', true), FILTER_VALIDATE_BOOLEAN),
];
