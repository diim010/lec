<?php

return [
    'heading' => 'Stock',
    'available' => 'Available to sell',
    'available_description' => ':positions items · :warehouses warehouses',
    'low' => 'Below reorder point',
    'low_description' => ':share% of items need replenishment',
    'low_none' => 'Every item is above its reorder point',
    'out' => 'Out of stock',
    'out_description' => 'No free stock left',
    'out_none' => 'No shortages',
    'movements' => 'Movements',
    'movements_description' => 'Last :days days · receipts, issues, transfers',
    'attention' => [
        'type' => 'Stock',
        'out_detail' => ':sku · :warehouse · out of stock',
        'negative_detail' => ':sku · :warehouse · negative balance',
        'low_detail' => ':sku · :warehouse · reorder point :point',
    ],
];
