<?php

return [
    'period' => [
        'days' => ':days days',
        'custom' => 'Custom',
        'from' => 'From',
        'to' => 'To',
    ],
    'vs_previous' => ':change vs previous period',
    'no_baseline' => 'No data for the previous period',
    'attention' => [
        'heading' => 'Needs attention',
        'description' => 'Tasks from every section, most urgent first',
        'columns' => [
            'source' => 'Section',
            'item' => 'Task',
            'metric' => 'Metric',
            'when' => 'When',
        ],
        'open' => 'Open',
        'empty_heading' => 'Everything is under control',
        'empty_description' => 'Nothing needs attention in the selected period.',
    ],
    'integration_health' => [
        'heading' => 'Integrations',
        'delivery_rate' => 'Webhook success rate',
        'delivery_rate_description' => ':succeeded of :total deliveries',
        'no_deliveries' => 'No deliveries in this period',
        'failed' => 'Failed deliveries',
        'failed_description' => ':dead gave up after all retries',
        'endpoints' => 'Endpoints needing attention',
        'endpoints_description' => ':disabled disabled · :failing failing',
        'endpoints_ok' => 'All :total endpoints healthy',
        'outbox' => 'Outbox backlog',
        'outbox_oldest' => 'Oldest waiting :age',
        'outbox_empty' => 'All events dispatched',
    ],
];
