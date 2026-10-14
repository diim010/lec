<?php

return [
    'label' => 'Price',
    'plural' => 'Prices',
    'title' => 'Prices',
    'saved' => 'Price saved',
    'always' => 'Always',
    'fields' => [
        'sku' => 'SKU', 'variant' => 'Variant', 'price_list' => 'Price list', 'min_quantity' => 'From quantity', 'price' => 'Price', 'compare_at' => 'Compare-at price',
        'valid_from' => 'Valid from', 'valid_to' => 'Valid until', 'validity' => 'Validity',
    ],
    'hints' => [
        'variant' => 'Search by SKU or product name.',
        'min_quantity' => 'The price applies from this quantity: 1 is the base price, larger values are quantity tiers.',
        'compare_at' => 'The "old" price shown crossed out; shown only when higher than the price.',
        'valid_to' => 'Leave empty for no end. Periods of the same tier must not overlap.',
    ],
    'actions' => ['add' => 'Add price', 'import' => 'Paste from spreadsheet'],
    'filters' => ['tiers' => 'Quantity tiers only', 'validity' => 'Validity', 'current' => 'In force now', 'scheduled' => 'Scheduled', 'expired' => 'Expired'],
    'empty' => ['heading' => 'No prices yet', 'description' => 'Add prices one by one or paste SKU, quantity and price columns from a spreadsheet.'],
    'import' => [
        'heading' => 'Import prices',
        'description' => 'One row per line; columns separated by tab or semicolon: SKU; from quantity; price; compare-at price; valid from; valid to (YYYY-MM-DD).',
        'field' => 'Rows',
        'hint' => 'Prices in the list currency, up to :max rows. Existing prices with the same SKU, quantity and start date are updated. Nothing is saved if any row is invalid.',
        'submit' => 'Import',
        'failed' => 'Import failed',
        'done' => 'Prices imported: :created new, :updated updated',
    ],
    'bulk' => [
        'adjust' => 'Change by percent',
        'adjust_heading' => 'Change selected prices',
        'adjust_description' => 'Raises or lowers the selected prices (and keeps compare-at prices unchanged).',
        'percent' => 'Change',
        'percent_hint' => 'Positive raises, negative lowers: -10 gives a 10 % reduction.',
        'adjusted' => ':count price(s) updated',
        'skipped' => ':count skipped: no permission or invalid result.',
    ],
];
