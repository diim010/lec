<?php

return [
    'product_type' => ['simple' => 'Simple', 'configurable' => 'Configurable', 'bundle' => 'Bundle', 'service' => 'Service'],
    'product_type_hint' => [
        'simple' => 'One variant, no options: a T-shirt of one colour and size.',
        'configurable' => 'The buyer picks options (colour, size, engraving); every combination is its own variant.',
        'bundle' => 'A set of ready-made variants of other products.',
        'service' => 'Intangible item without stock: delivery, installation.',
    ],
    'product_status' => ['draft' => 'Draft', 'active' => 'Active', 'archived' => 'Archived'],
    'option_type' => [
        'select' => 'Dropdown', 'radio' => 'Radio buttons', 'swatch' => 'Swatches (colour)', 'checkbox' => 'Checkboxes',
        'text' => 'Text', 'number' => 'Number', 'file' => 'File', 'date' => 'Date',
    ],
    'rule_type' => ['requires' => 'Requires', 'excludes' => 'Excludes', 'shows_if' => 'Show only if'],
    'rule_type_hint' => [
        'requires' => 'When the condition holds the target (option or its values) is mandatory.',
        'excludes' => 'When the condition holds the target is unavailable; such combinations are not created as variants.',
        'shows_if' => 'The target is available only while the condition holds.',
    ],
    'price_modifier' => ['none' => 'No surcharge', 'fixed' => 'Fixed amount', 'percent' => 'Percent'],
    'attribute_type' => [
        'text' => 'Text', 'textarea' => 'Long text', 'number' => 'Number', 'boolean' => 'Yes / no',
        'select' => 'One of a list', 'multiselect' => 'Several of a list', 'date' => 'Date', 'color' => 'Colour',
    ],
    'variant_plan' => ['new' => 'Will be created', 'exists' => 'Already exists', 'excluded' => 'Excluded by a rule'],
];
