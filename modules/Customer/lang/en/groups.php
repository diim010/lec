<?php

return [
    'label' => 'Customer group',
    'plural' => 'Customer groups',
    'fields' => ['code' => 'Code', 'name' => 'Name', 'is_b2b' => 'B2B', 'is_default' => 'Default', 'customers' => 'Customers'],
    'hints' => [
        'code' => 'Latin letters, e.g. retail, wholesale. Cannot be changed after creation.',
        'is_b2b' => 'Wholesale group: prices and taxes are calculated as for businesses.',
        'is_default' => 'New customers are placed into this group.',
    ],
    'delete_description' => 'Only an empty group can be deleted.',
    'empty' => ['heading' => 'No groups', 'description' => 'Groups drive prices and promotions: retail, wholesale, VIP.'],
    'errors' => ['has_customers' => 'The group still has customers: move them to another group first.'],
];
