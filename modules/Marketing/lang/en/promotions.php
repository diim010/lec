<?php

return [
    'sections' => ['identity' => 'Identity', 'rules' => 'Rules'],
    'label' => 'Promotion',
    'plural' => 'Promotions',
    'fields' => [
        'code' => 'Code', 'name' => 'Name', 'status' => 'Status', 'priority' => 'Priority',
        'match_mode' => 'Conditions match', 'conditions' => 'Conditions', 'actions' => 'Actions',
        'valid_from' => 'Valid from', 'valid_to' => 'Valid to', 'is_stackable' => 'Stackable',
        'stop_further_rules' => 'Stop further rules', 'campaigns' => 'Campaigns',
    ],
    'hints' => [
        'priority' => 'Lower priority is evaluated first.',
        'stop_further_rules' => 'No other promotion is evaluated after this one applies.',
        'conditions' => 'Unknown condition types never grant a discount.',
    ],
    'condition' => ['type' => 'Condition', 'value' => 'Value'],
    'action' => ['type' => 'Action', 'value' => 'Value / amounts'],
    'empty' => ['heading' => 'No promotions', 'description' => 'Create a promotion to offer a discount without a developer.'],
];
