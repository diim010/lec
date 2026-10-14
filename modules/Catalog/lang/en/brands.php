<?php

return [
    'label' => 'Brand', 'plural' => 'Brands',
    'fields' => ['name' => 'Name', 'description' => 'Description', 'code' => 'Code', 'is_active' => 'Active', 'products' => 'Products'],
    'hints' => ['code' => 'Letters, digits, dash and underscore.'],
    'delete_description' => 'Products of this brand will be left without a brand.',
    'empty' => ['heading' => 'No brands yet', 'description' => 'Brands help shoppers filter the catalog.'],
];
