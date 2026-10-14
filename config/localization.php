<?php

return [
    // Exchange-rate feeds fetched daily (tag "localization.rate_providers"): cbr, ecb.
    'rate_providers' => array_values(array_filter(explode(',', (string) env('EXCHANGE_RATE_PROVIDERS', 'cbr')))),
];
