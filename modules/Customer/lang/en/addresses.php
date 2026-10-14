<?php

return [
    'label' => 'Address',
    'plural' => 'Addresses',
    'fields' => [
        'label' => 'Label', 'company' => 'Company', 'first_name' => 'First name', 'last_name' => 'Last name', 'country' => 'Country',
        'region' => 'Region', 'city' => 'City', 'postcode' => 'Postcode', 'line1' => 'Address line 1', 'line2' => 'Apartment, suite',
        'phone' => 'Phone', 'tax_id' => 'Tax ID / VAT number', 'address' => 'Address',
        'default_billing' => 'Default billing', 'default_shipping' => 'Default shipping',
    ],
    'placeholders' => ['label' => 'Home, office, warehouse'],
    'hints' => ['first_is_default' => 'The first address automatically becomes the default one.'],
    'actions' => ['add' => 'Add address'],
    'empty' => ['heading' => 'No addresses', 'description' => 'Add a shipping or billing address.'],
];
