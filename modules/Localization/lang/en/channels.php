<?php

return [
    'errors' => ['undeletable' => 'The default or last active channel cannot be deleted or deactivated.'],
    'label' => 'Sales channel', 'plural' => 'Sales channels', 'type' => 'Type', 'hostname' => 'Hostname',
    'hostname_hint' => 'The channel is resolved from the request host or the X-Channel header.',
    'locales' => 'Languages', 'default_locale' => 'Default language', 'currencies' => 'Currencies', 'default_currency' => 'Default currency',
    'tax_mode' => 'Prices', 'tax_address_basis' => 'Tax address basis', 'origin_address' => 'Ship-from address',
    'countries' => 'Shipping countries', 'countries_hint' => 'Nothing selected — ship to all active countries.',
    'default_hint' => 'Used when no channel matches the request host.',
    'tabs' => ['general' => 'General', 'locales' => 'Languages & currencies', 'tax' => 'Tax', 'shipping' => 'Shipping'],
    'sections' => ['status' => 'Status'],
];
