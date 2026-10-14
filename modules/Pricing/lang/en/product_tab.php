<?php

return [
    'title' => 'Prices',
    'help' => 'Explicit prices of this product\'s variants in every price list. Variants without a price in a list that converts automatically are priced from its source list at the current exchange rate.',
    'auto' => 'auto-conversion',
    'auto_hint' => 'This list converts missing prices from its source list.',
    'empty' => ['heading' => 'No explicit prices', 'description' => 'Add a price for a variant in a price list, or open the price list to paste many rows at once.'],
];
