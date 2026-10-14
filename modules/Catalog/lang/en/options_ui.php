<?php

return [
    'label' => 'Option', 'plural' => 'Option library',
    'used_in' => 'Used in :count product(s)',
    'fields' => [
        'name' => 'Name', 'help_text' => 'Hint for the customer', 'code' => 'Code', 'type' => 'Type', 'is_active' => 'Active', 'sort' => 'Sort order',
        'values_count' => 'Values', 'products_count' => 'Used in', 'updated_at' => 'Updated',
        'price_modifier' => 'Price modifier', 'amount' => 'Amount', 'percent' => 'Percent',
    ],
    'hints' => ['code' => 'Letters, digits, dash and underscore. Cannot be changed after creation.', 'type_locked' => 'The type cannot be changed after creation.'],
    'filters' => ['in_use' => 'Used in products'],
    'config' => [
        'max_length' => 'Max length', 'regex' => 'Format (regex)', 'min' => 'Minimum', 'max' => 'Maximum', 'step' => 'Step',
        'min_days' => 'Not earlier than (days from today)', 'max_days' => 'Not later than (days from today)', 'extensions' => 'Allowed extensions', 'max_size_kb' => 'Max size',
    ],
    'sections' => [
        'basics' => 'Basics', 'values' => 'Values', 'values_description' => 'Drag rows to reorder. The price modifier here is the default; a product can override it.',
        'settings' => 'Settings', 'usage' => 'Usage',
    ],
    'values' => [
        'add' => 'Add value', 'label' => 'Label :locale', 'code' => 'Code', 'swatch' => 'Color', 'price_modifier' => 'Price modifier',
        'price_amount' => 'Amount', 'price_percent' => '%', 'weight' => 'Weight', 'sku_suffix' => 'SKU suffix', 'active' => 'On',
    ],
    'usage' => [
        'none' => 'The option is not used in any product yet.',
        'warning' => 'The option is used in products: it cannot be deleted, and value changes affect those products.',
        'more' => 'and :count more',
    ],
    'empty' => [
        'heading' => 'The option library is empty',
        'description' => 'Options (Color, Size, Engraving) are reused across all products.',
    ],
];
