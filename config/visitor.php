<?php

$skipPrefixes = env(
    'VISITOR_NOTIFY_SKIP_PREFIXES',
    'admin,dashboard,filament,nova,horizon,telescope,pulse,livewire,sanctum'
);

return [

    /*
    |--------------------------------------------------------------------------
    | Visitor email notifications
    |--------------------------------------------------------------------------
    |
    | When enabled and a recipient is set, one email is sent per visitor
    | session after the response has been prepared. The feature is a no-op
    | when disabled or when VISITOR_NOTIFY_TO is missing or invalid.
    |
    | Mail is sent on the terminating middleware, not through the queue.
    | This host cannot run a queue worker.
    |
    */

    'enabled' => filter_var(env('VISITOR_NOTIFY_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

    'to' => env('VISITOR_NOTIFY_TO'),

    // Empty uses the default mailer (MAIL_MAILER): smtp, resend, log, ses, ...
    'mailer' => env('VISITOR_NOTIFY_MAILER'),

    'daily_cap' => (int) env('VISITOR_NOTIFY_DAILY_CAP', 50),

    'timezone' => env('VISITOR_NOTIFY_TIMEZONE', 'Asia/Riyadh'),

    'skip_prefixes' => array_values(array_filter(array_map(
        static function ($prefix) {
            return trim((string) $prefix, " \t\n\r\0\x0B/");
        },
        explode(',', (string) $skipPrefixes)
    ))),

    // Exact paths (no leading slash). Laravel's health route is /up.
    'skip_paths' => ['up', 'health', 'healthz'],

    'geo' => [
        'enabled' => filter_var(env('VISITOR_NOTIFY_GEO_ENABLED', true), FILTER_VALIDATE_BOOLEAN),

        // {ip} is replaced with the visitor IP. ipwho.is is HTTPS and needs no key.
        'url' => env('VISITOR_NOTIFY_GEO_URL', 'https://ipwho.is/{ip}'),

        // Applied after the response is sent. Clamped to 0.5–5 seconds in code.
        'timeout' => (float) env('VISITOR_NOTIFY_GEO_TIMEOUT', 2),
    ],

];
