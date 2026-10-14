<?php

return [
    'errors' => ['in_use' => 'Currency :code is in use (channels, rates, countries or base) and cannot be deleted.', 'decimals_locked' => 'The precision of :code cannot change: it is already used in amounts.'],
    'label' => 'Currency', 'plural' => 'Currencies', 'numeric_code' => 'Numeric code', 'symbol' => 'Symbol', 'decimals' => 'Decimals',
    'rounding' => 'Rounding', 'rounding_hint' => 'Used for conversion and tax calculation. The base currency precision cannot be changed.',
    'rounding_mode' => 'Rounding mode', 'cash_step' => 'Cash step', 'cash_step_hint' => 'In minor units: 5 = round to 0.05 (CHF).',
    'is_base' => 'Base', 'is_base_hint' => 'Accounting and reporting currency. Change only before the first documents exist.',
];
