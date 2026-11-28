<?php

return [
    'label' => 'Campaign',
    'plural' => 'Campaigns',
    'fields' => [
        'code' => 'Code', 'name' => 'Name', 'channel' => 'Channel', 'starts_at' => 'Starts at',
        'ends_at' => 'Ends at', 'is_active' => 'Active', 'promotions' => 'Promotions',
    ],
    'empty' => ['heading' => 'No campaigns', 'description' => 'Group promotions into a campaign to see how it performs.'],
];
