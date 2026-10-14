<?php

return [
    'movement_type' => [
        'receipt' => 'Receipt',
        'issue' => 'Issue',
        'transfer_in' => 'Transfer in',
        'transfer_out' => 'Transfer out',
        'adjustment' => 'Adjustment',
        'return' => 'Return',
        'count' => 'Stock count',
    ],
    'reservation_status' => [
        'active' => 'Active',
        'released' => 'Released',
        'consumed' => 'Shipped',
        'expired' => 'Expired',
    ],
    'backorder_policy' => ['deny' => 'Deny', 'allow' => 'Allow backorders'],
    'backorder_policy_hint' => [
        'deny' => 'Sell only what is on hand; orders without stock are put on hold.',
        'allow' => 'Accept orders beyond stock (pre-order, made to order). Available may go negative.',
    ],
];
