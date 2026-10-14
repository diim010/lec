<?php

return [
    'class_kind' => ['standard' => 'Standard', 'reduced' => 'Reduced', 'zero' => 'Zero', 'exempt' => 'Exempt', 'shipping' => 'Shipping'],
    'class_kind_hint' => [
        'standard' => 'The main tax rate for most goods.',
        'reduced' => 'Preferential rate (food, books, medicine).',
        'zero' => 'Taxed at 0 % — shown in the tax summary.',
        'exempt' => 'Outside the tax base: rates are ignored and no tax is charged.',
        'shipping' => 'Tax on shipping.',
    ],
    'rule_type' => ['reverse_charge' => 'Reverse charge', 'exemption' => 'Exemption', 'rate_override' => 'Rate override', 'export_zero' => 'Export (0 %)'],
    'rule_type_hint' => [
        'reverse_charge' => 'The buyer accounts for the tax (EU B2B): 0 % and a legal note on the document.',
        'exemption' => 'No tax charged: exemption certificate, special customer status.',
        'rate_override' => 'Replaces the zone rate with the given one.',
        'export_zero' => 'Goods leaving the tax territory — 0 % rate.',
    ],
    'customer_type' => ['person' => 'Individual (B2C)', 'business' => 'Business (B2B)'],
    'tax_id_status' => ['valid' => 'Valid', 'invalid' => 'Invalid', 'unavailable' => 'Could not be checked'],
];
