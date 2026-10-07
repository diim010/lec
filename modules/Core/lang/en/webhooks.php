<?php

return [
    'label' => 'Webhook',
    'plural' => 'Webhooks',
    'deliveries' => 'Deliveries',
    'all_events' => 'All events (*)',
    'badge_tooltip' => 'Delivery failures',
    'sections' => ['endpoint' => 'Endpoint', 'subscription' => 'Subscription'],
    'fields' => ['name' => 'Name', 'secret' => 'Signing secret', 'is_active' => 'Active', 'events' => 'Events', 'failures' => 'Consecutive failures', 'last_success_at' => 'Last success'],
    'hints' => ['secret' => 'HMAC-SHA256: header Webhook-Signature = "t=<unix>,v1=<hex>". Leave empty to keep the current one.'],
    'actions' => ['ping' => 'Ping'],
    'notifications' => ['ping_queued' => 'Test event queued'],
    'empty' => ['heading' => 'No webhooks yet', 'description' => 'Subscribe external systems (ERP, CRM, WMS) to order, stock and quote events.'],
];
