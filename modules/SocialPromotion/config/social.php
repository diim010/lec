<?php

declare(strict_types=1);

return [
    /*
     * Destinations accepted by the tracked redirect. Anything else is rejected
     * so a stored link can never become an open redirect or an SSRF probe.
     */
    'allowed_hosts' => array_values(array_filter(array_map(
        static fn (string $host): string => strtolower(trim($host)),
        explode(',', (string) (getenv('SOCIAL_ALLOWED_HOSTS') ?: 'example.test,localhost')),
    ))),

    'kill_switch' => filter_var(getenv('SOCIAL_KILL_SWITCH') ?: false, FILTER_VALIDATE_BOOLEAN),

    'self_approval' => filter_var(getenv('SOCIAL_SELF_APPROVAL') ?: false, FILTER_VALIDATE_BOOLEAN),

    'click_retention_days' => max(1, (int) (getenv('SOCIAL_CLICK_RETENTION_DAYS') ?: 30)),

    'default_locale' => (string) (getenv('SOCIAL_DEFAULT_LOCALE') ?: 'en'),
];
