<?php

return [
    'label' => 'Price list',
    'plural' => 'Price lists',
    'sections' => ['main' => 'Price list', 'conversion' => 'Automatic conversion', 'status' => 'Status and validity'],
    'fields' => [
        'name' => 'Name', 'code' => 'Code', 'currency' => 'Currency', 'type' => 'Type', 'tax_mode' => 'Prices', 'parent' => 'Parent list',
        'auto_convert' => 'Price missing variants by converting another list', 'source_list' => 'Source list', 'markup' => 'Markup',
        'rounding' => 'Price rounding', 'ending' => 'Price ending', 'step' => 'Step (minor units)', 'is_active' => 'Active',
        'priority' => 'Priority', 'valid_from' => 'Valid from', 'valid_to' => 'Valid until', 'prices_count' => 'Prices', 'assignments_count' => 'Assignments',
    ],
    'hints' => [
        'code' => 'Lowercase letters, digits, dashes and underscores, for example retail-eur.',
        'currency' => 'A list holds prices in a single currency.',
        'currency_locked' => 'The currency cannot change while the list contains prices.',
        'parent' => 'Variants without a price here are priced from the parent list (same currency).',
        'conversion' => 'Variants without an explicit price are converted from another list at the current exchange rate.',
        'source_list' => 'A list in another currency, usually the base-currency retail list.',
        'markup' => 'Added to the converted price, for example 2.5 for +2.5 %.',
        'ending' => 'The price is rounded up to the next one ending in these digits: 99 gives 12.99.',
        'step' => 'The price is rounded to the nearest multiple of this many minor units: 50 gives 12.50.',
        'priority' => 'Among lists with the same specificity the higher priority wins.',
        'valid_to' => 'The list stops applying at this moment; leave empty for no end.',
    ],
    'placeholders' => ['no_parent' => 'No parent list'],
    'callout' => [
        'heading' => 'How a price list is chosen',
        'description' => 'Assignments are checked from the most specific (company, customer, customer group, channel); a list in the currency of the request wins. Without a match the retail list that has no assignments is used.',
    ],
    'empty' => ['heading' => 'No price lists yet', 'description' => 'Create a retail list to price your catalog; add wholesale or contract lists and assign them to customer groups or companies.'],
    'delete_description' => 'Lists that are the parent or the conversion source of another list cannot be deleted.',
    'bulk' => ['delete' => 'Delete selected', 'deleted' => ':count price list(s) deleted', 'skipped' => ':count skipped: no permission or used by other lists.'],
];
