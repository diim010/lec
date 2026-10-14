<?php

return [
    'label' => 'Stock movement',
    'plural' => 'Movements',
    'system' => 'System',
    'fields' => [
        'occurred_at' => 'Date',
        'type' => 'Type',
        'sku' => 'SKU',
        'warehouse' => 'Warehouse',
        'quantity' => 'Quantity',
        'balance_after' => 'Balance',
        'document' => 'Document',
        'author' => 'Author',
        'reason' => 'Reason',
    ],
    'filters' => ['from' => 'From', 'until' => 'Until', 'document_type' => 'Document type (e.g. sales.order)'],
    'actions' => ['reverse' => 'Reverse'],
    'reverse' => [
        'heading' => 'Reverse this movement (:quantity)?',
        'description' => 'A new opposite movement is posted; the original stays in the ledger. A movement can be reversed once.',
    ],
    'notifications' => ['reversed' => 'Movement reversed'],
    'errors' => [
        'not_reversible' => 'Only manual adjustments and stock counts can be reversed.',
        'already_reversed' => 'This movement has already been reversed.',
    ],
    'empty' => [
        'heading' => 'No movements',
        'description' => 'Every receipt, shipment, transfer and correction is recorded here and cannot be changed.',
    ],
];
