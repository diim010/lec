<?php

return [
    /*
    | Hosts exempt from the SSRF guard (e.g. an on-premise ERP on a private network).
    | Keep empty unless a customer installation explicitly needs it.
    */
    'allowed_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('WEBHOOK_ALLOWED_HOSTS', ''))))),
];
