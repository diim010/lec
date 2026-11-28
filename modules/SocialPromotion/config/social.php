<?php

declare(strict_types=1);

return [
    /*
     * Destinations accepted by the tracked redirect. Anything else is rejected
     * so a stored link can never become an open redirect or an SSRF probe.
     */
    'allowed_hosts' => array_values(array_filter(array_map(
        static fn (string $host): string => strtolower(trim($host)),
        explode(',', (string) env('SOCIAL_ALLOWED_HOSTS', '')),
    ))),

    'kill_switch' => (bool) env('SOCIAL_KILL_SWITCH', false),

    'self_approval' => (bool) env('SOCIAL_SELF_APPROVAL', false),

    'click_retention_days' => (int) env('SOCIAL_CLICK_RETENTION_DAYS', 30),

    'default_locale' => (string) env('SOCIAL_DEFAULT_LOCALE', 'en'),
];
