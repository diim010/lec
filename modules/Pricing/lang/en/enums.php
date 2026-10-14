<?php

return [
    'list_type' => ['retail' => 'Retail', 'wholesale' => 'Wholesale', 'contract' => 'Contract', 'customer' => 'Personal'],
    'list_type_hint' => [
        'retail' => 'Public prices for the storefront. A retail list without assignments is the default list.',
        'wholesale' => 'Prices for trade customers, usually assigned to a customer group.',
        'contract' => 'Negotiated prices of a company contract.',
        'customer' => 'Personal prices of a single customer.',
    ],
    'rule_action' => ['percent_off' => 'Percent off', 'fixed_off' => 'Fixed amount off', 'fixed_price' => 'Fixed price', 'tier_table' => 'Quantity discount table'],
    'rule_action_hint' => [
        'percent_off' => 'Reduces the unit price by a percentage.',
        'fixed_off' => 'Subtracts an amount per unit (set per currency).',
        'fixed_price' => 'Replaces the unit price (set per currency).',
        'tier_table' => 'A percentage that grows with the ordered quantity.',
    ],
    'rounding' => ['none' => 'No rounding', 'ending' => 'Price ending', 'step' => 'Round to a step'],
    'rounding_hint' => [
        'none' => 'Converted prices keep the currency rounding only.',
        'ending' => 'Rounds up to the next price ending, for example .99.',
        'step' => 'Rounds to the nearest multiple of the step.',
    ],
];
