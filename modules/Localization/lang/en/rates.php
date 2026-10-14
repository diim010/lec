<?php

return [
    'errors' => ['out_of_bounds' => 'The rate is outside the allowed bounds.', 'immutable' => 'Rates from external feeds are immutable — add a new manual rate.', 'deviation' => 'The rate deviates more than 50 % from the last one (:last). Confirm the deviation.'],
    'label' => 'Exchange rate', 'plural' => 'Exchange rates', 'base' => 'From', 'quote' => 'To', 'rate' => 'Rate', 'pair' => 'Pair',
    'rate_hint' => '1 :base = rate × :quote', 'valid_from' => 'Valid from', 'source' => 'Source', 'fetched_at' => 'Fetched',
    'converter' => 'Converter', 'amount' => 'Amount', 'close' => 'Close', 'via' => 'at :rate (:source)',
    'no_rate' => 'No rate :from → :to', 'fetch_now' => 'Fetch rates', 'fetch' => 'From :source', 'manual' => 'Manual rate',
    'fetched' => 'Rates fetched: :count (:source)', 'fetch_failed' => 'Could not fetch rates (:source)',
    'empty' => 'No rates yet — fetch them from CBR/ECB or enter manually.',
];
