<?php

return [
    'label' => 'Category', 'plural' => 'Categories', 'root' => 'Catalog root',
    'fields' => [
        'name' => 'Name', 'slug' => 'URL slug', 'description' => 'Description', 'parent' => 'Parent category',
        'is_active' => 'Active', 'children' => 'Subcategories', 'products' => 'Products',
    ],
    'hints' => ['slug' => 'If empty, the slug is built from the name.'],
    'actions' => [
        'add_child' => 'Add subcategory', 'move' => 'Move', 'move_heading' => 'Move “:name”',
        'move_up' => 'Move up', 'move_down' => 'Move down',
    ],
    'notifications' => ['created' => 'Category created', 'moved' => 'Category moved'],
    'delete_blocked' => 'Delete or move the subcategories first (:count)',
    'delete_description' => 'Products (:count) lose their link to this category; the products themselves are kept.',
    'empty' => ['heading' => 'No categories yet', 'description' => 'Build the category tree, for example “Clothing › Men › T-shirts”.'],
];
