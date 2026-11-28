<?php

return [
    'label' => 'Distributor',
    'plural' => 'Distributors',
    'sections' => ['identity' => 'Identity', 'contact' => 'Contact & status'],
    'fields' => [
        'name' => 'Name',
        'code' => 'Code',
        'tenant' => 'Tenant',
        'contact_email' => 'Contact email',
        'contact_phone' => 'Contact phone',
        'is_active' => 'Active',
        'notes' => 'Notes',
        'created_at' => 'Created',
    ],
    'hints' => [
        'code' => 'Unique code. Letters, digits, dash, underscore. Stored lowercase.',
        'tenant' => 'Optional tenant this distributor belongs to.',
    ],
    'empty' => [
        'heading' => 'No distributors yet',
        'description' => 'Add distributors to administer them. Distributors are administered by the main administrator.',
    ],
];
