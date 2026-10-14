<?php

return [
    'label' => 'Attribute', 'plural' => 'Attributes',
    'set_label' => 'Attribute set', 'set_plural' => 'Attribute sets',
    'fields' => [
        'is_visible_on_storefront' => 'Show on storefront',
        'name' => 'Name', 'code' => 'Code', 'type' => 'Type', 'unit' => 'Unit', 'options' => 'Choices',
        'options_count' => 'Choices', 'attributes_count' => 'Attributes',
        'is_translatable' => 'Translatable', 'is_filterable' => 'Storefront filter', 'is_searchable' => 'Searchable', 'is_comparable' => 'Comparable',
    ],
    'hints' => [
        'visible_on_storefront' => 'Without the flag the attribute is visible in the back office only (cost, supplier, etc.).', 'code' => 'Letters, digits, dash and underscore. Cannot be changed after creation.'],
    'options' => ['add' => 'Add choice', 'code' => 'Code', 'label' => 'Label :locale', 'swatch' => 'Color'],
    'set_attributes' => [
        'title' => 'Set attributes', 'add' => 'Add attribute', 'attribute' => 'Attribute', 'group' => 'Group', 'required' => 'Required',
    ],
    'delete_description' => 'Values of this attribute stop being shown on products.',
    'set_delete_description' => 'Products with this set are left without an attribute set.',
    'empty' => ['heading' => 'No attributes yet', 'description' => 'Attributes describe a product (material, weight) and never create variants.'],
    'set_empty' => ['heading' => 'No sets yet', 'description' => 'A set groups attributes for a kind of product, for example “Clothing”.'],
];
