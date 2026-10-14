<?php

return [
    'label' => 'Price rule',
    'plural' => 'Price rules',
    'sections' => ['rule' => 'Rule', 'conditions' => 'Conditions', 'action' => 'Action', 'status' => 'Status', 'period' => 'Validity'],
    'fields' => [
        'name' => 'Name', 'price_list' => 'Price list', 'groups' => 'Customer groups', 'channels' => 'Channels', 'categories' => 'Categories', 'brands' => 'Brands',
        'min_quantity' => 'Minimum quantity', 'action' => 'Action', 'percent' => 'Percent off', 'amounts' => 'Amounts by currency', 'currency' => 'Currency',
        'amount' => 'Amount', 'tiers' => 'Quantity tiers', 'tier_quantity' => 'From quantity', 'tier_percent' => 'Percent off', 'is_active' => 'Active',
        'priority' => 'Priority', 'stop_processing' => 'Stop after this rule', 'valid_from' => 'Valid from', 'valid_to' => 'Valid until', 'validity' => 'Validity',
    ],
    'hints' => [
        'price_list' => 'Leave empty to apply the rule to every price list.',
        'conditions' => 'All filled conditions must match; leave a field empty to ignore it.',
        'categories' => 'Subcategories of the chosen categories match too.',
        'min_quantity' => 'The rule applies from this ordered quantity.',
        'amounts' => 'Amounts in each currency, in major units. A missing currency falls back to the base currency converted at the current rate.',
        'tiers' => 'The tier with the highest quantity not above the ordered quantity applies.',
        'priority' => 'Rules run from the lowest number to the highest.',
        'stop_processing' => 'Later rules are skipped when this one matches.',
        'valid_to' => 'Leave empty for no end.',
    ],
    'placeholders' => ['all_lists' => 'All price lists', 'any' => 'Any', 'always' => 'Always'],
    'actions' => ['add_currency' => 'Add currency', 'add_tier' => 'Add tier'],
    'callout' => [
        'heading' => 'Where rules apply',
        'description' => 'Rules adjust the unit price after quantity tiers and option modifiers, and before currency conversion rounding. The price before rules is kept as the original price.',
    ],
    'summary' => [
        'groups' => 'Groups: :names', 'channels' => 'Channels: :names', 'categories' => 'Categories: :names', 'brands' => 'Brands: :names',
        'products' => 'Products: :count', 'min_quantity' => 'From :qty pcs',
    ],
    'empty' => ['heading' => 'No price rules', 'description' => 'Rules discount prices for customer groups, categories, brands or large orders without editing every price.'],
];
