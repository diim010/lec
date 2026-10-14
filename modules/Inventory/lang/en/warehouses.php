<?php

return [
    'label' => 'Warehouse',
    'plural' => 'Warehouses',
    'sections' => [
        'main' => 'Warehouse',
        'address' => 'Address',
        'status' => 'Status',
        'channels' => 'Sales channels',
    ],
    'fields' => [
        'name' => 'Name',
        'code' => 'Code',
        'timezone' => 'Time zone',
        'country' => 'Country',
        'region' => 'Region',
        'city' => 'City',
        'postcode' => 'Postcode',
        'line1' => 'Address line 1',
        'line2' => 'Address line 2',
        'phone' => 'Phone',
        'is_active' => 'Active',
        'is_default' => 'Default warehouse',
        'priority' => 'Priority',
        'stock_items' => 'Stock records',
        'channels' => 'Channels',
        'channel' => 'Channel',
        'channel_priority' => 'Priority in channel',
    ],
    'hints' => [
        'code' => 'Latin letters, digits, dashes. Stored in capitals, e.g. MSK-1.',
        'timezone' => 'Used for cut-off times and document dates of this warehouse.',
        'address' => 'The shipping origin of goods from this warehouse.',
        'is_active' => 'Inactive warehouses are not used for new reservations and cannot receive stock.',
        'is_default' => 'The fallback warehouse for receipts. Only one warehouse can be the default.',
        'priority' => 'Lower numbers are served first when an order can be filled from several warehouses.',
        'channels' => 'Warehouses that serve a channel are reserved in this order. A channel without assignments uses every active warehouse.',
    ],
    'actions' => [
        'create' => 'New warehouse',
        'add_channel' => 'Add channel',
    ],
    'delete' => [
        'heading' => 'Delete warehouse :code?',
        'description' => 'Only an empty warehouse can be deleted. Its movement history is kept.',
        'refused' => 'The warehouse cannot be deleted',
        'done' => 'Warehouse deleted',
    ],
    'errors' => [
        'is_default' => 'This is the default warehouse: make another one the default first.',
        'has_stock' => 'The warehouse still holds or reserves stock: move or write it off first.',
        'code_taken' => 'This code is already used by another warehouse.',
    ],
    'empty' => [
        'heading' => 'No warehouses',
        'description' => 'Create a warehouse to start receiving and reserving stock.',
    ],
];
