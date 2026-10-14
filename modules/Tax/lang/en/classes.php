<?php

return [
    'label' => 'Tax class', 'plural' => 'Tax classes', 'kind' => 'Kind', 'kind_hint' => 'Drives behaviour: "Exempt" takes the product out of the tax base.',
    'rates_count' => 'Rates',
    'default_hint' => 'Assigned to products without an explicit class. Only one class can be the default.',
    'delete_blocked' => 'The default class or a class with rates cannot be deleted — deactivate it instead.',
    'empty' => ['heading' => 'No tax classes yet', 'description' => 'Classes group products by tax treatment: standard, reduced, zero rate…'],
];
