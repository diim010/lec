<?php

return [
    'label' => 'Tax zone', 'plural' => 'Tax zones',
    'sections' => ['zone' => 'Zone', 'status' => 'Status'],
    'members' => 'Zone territory',
    'members_hint' => 'Country, region or postcode. The most specific match wins: postcode → region → country; ties go to the zone with the higher priority.',
    'country' => 'Country', 'region' => 'Region', 'postcode' => 'Postcode',
    'postcode_hint' => '75* — prefix, 190000-199999 — range, comma separated — several.',
    'add_member' => 'Add territory',
    'priority_hint' => 'On equal specificity the higher number wins.',
    'rates_count' => 'Rates',
    'delete_blocked' => 'A zone with rates cannot be deleted — deactivate it instead.',
    'empty' => ['heading' => 'No tax zones yet', 'description' => 'Create a zone (country/region/postcode), then set rates in the matrix.'],
];
