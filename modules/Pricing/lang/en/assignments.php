<?php

return [
    'label' => 'Assignment',
    'plural' => 'Assignments',
    'title' => 'Assignments',
    'fields' => ['channel' => 'Channel', 'group' => 'Customer group', 'customer' => 'Customer', 'company' => 'Company ID', 'priority' => 'Priority', 'scope' => 'Applies to', 'specificity' => 'Specificity'],
    'hints' => [
        'company' => 'Company id from the B2B module (contract prices).',
        'priority' => 'Among equally specific assignments the higher priority wins.',
        'specificity' => 'Company 8, customer 4, group 2, channel 1 — the sum of the chosen scopes.',
    ],
    'scope' => ['company' => 'Company #:id', 'customer' => 'Customer: :name', 'group' => 'Group: :name', 'channel' => 'Channel: :name'],
    'actions' => ['add' => 'Assign'],
    'callout' => [
        'heading' => 'Who gets this list',
        'description' => 'Choose at least one scope. Several scopes in one assignment narrow it: all of them must match the customer.',
    ],
    'empty' => ['heading' => 'Not assigned', 'description' => 'An unassigned retail list is the default for everyone; other lists apply only to the channels, groups, customers or companies you assign.'],
];
