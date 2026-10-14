<?php

return [
    'label' => 'Product',
    'plural' => 'Products',

    'tabs' => [
        'all' => 'All', 'active' => 'Active', 'draft' => 'Drafts', 'archived' => 'Archived',
        'card' => 'Product', 'main' => 'Main', 'options' => 'Options', 'seo' => 'SEO',
    ],

    'sections' => ['publication' => 'Publication', 'summary' => 'Summary', 'characteristics' => 'Characteristics'],

    'fields' => [
        'name' => 'Name', 'short_description' => 'Short description', 'description' => 'Description',
        'sku' => 'SKU', 'type' => 'Type', 'status' => 'Status', 'brand' => 'Brand',
        'categories' => 'Categories', 'categories_hint' => 'The first selected category is the primary one.',
        'attribute_set' => 'Attribute set', 'weight' => 'Weight', 'tax_class' => 'Tax class',
        'tax_class_default' => 'Default', 'is_visible' => 'Visible in the storefront', 'published_at' => 'Published from',
        'meta_title' => 'Title', 'meta_description' => 'Description', 'slug' => 'URL slug',
        'variants_count' => 'Variants', 'updated_at' => 'Updated',
    ],

    'filters' => ['has_variants' => 'Has variants', 'untranslated' => 'Not translated to'],

    'summary' => [
        'variants' => 'Variants: :total (:active active)',
        'updated' => 'Updated :when',
    ],

    'actions' => [
        'publish' => 'Publish', 'unpublish' => 'Unpublish', 'archive' => 'Archive',
        'change_status' => 'Change status', 'more' => 'More',
    ],

    'confirm' => [
        'archive_heading' => 'Archive “:name”?',
        'archive_description' => 'The product disappears from the storefront. You can move it back to drafts at any time.',
    ],

    'bulk' => [
        'archive_heading' => 'Archive the selected products?',
        'archive_description' => 'The products disappear from the storefront. You can move them back to drafts at any time.',
    ],

    'notifications' => [
        'not_allowed' => 'You are not allowed to do this',
        'status_changed' => 'Status changed for :count product(s) → “:status”',
        'status_failed' => 'Could not change the status of :count product(s)',
        'save_failed' => 'Product not saved',
    ],

    'empty' => [
        'heading' => 'The catalog is empty',
        'description' => 'Create your first product — everything else can be set up later.',
    ],

    'errors' => ['sku_taken' => 'This SKU already exists.', 'slug_taken' => 'This slug is already used by another product.'],

    'options' => [
        'title' => 'Product options', 'add' => 'Add option', 'option' => 'Option from the library', 'new_option' => 'New option',
        'values_count' => ':count values', 'required' => 'Required', 'affects_variant' => 'Creates variants',
        'allowed_values' => 'Allowed values', 'allowed_values_hint' => 'Tick the values the customer can choose for this product.',
        'default_value' => 'Default value', 'no_default' => 'No default',
        'price_overrides' => 'Price adjustments for this product', 'price_overrides_hint' => 'Override the library price modifier for this product only.',
        'add_override' => 'Add adjustment', 'value' => 'Value',
        'regenerate_heading' => 'Regenerate variants after changing options',
        'regenerate_description' => 'Existing variants are not touched. Run the generator in the “Variants” tab: only missing combinations are created.',
    ],

    'rules' => [
        'title' => 'Option rules', 'description' => 'Relations between options: what is required, what is incompatible, what is shown only on a condition.',
        'add' => 'Add rule', 'add_condition' => 'Add condition', 'condition' => 'Condition', 'target' => 'Rule target',
        'match' => 'Applies when', 'match_all' => 'All conditions', 'match_any' => 'Any condition',
        'option' => 'Option', 'operator' => 'Operator', 'values' => 'Values', 'value' => 'Number',
        'target_option' => 'Target option', 'target_values' => 'Target values', 'target_values_hint' => 'Empty — the rule applies to the whole option.',
        'message' => 'Message to the customer', 'active' => 'Rule is active', 'and' => 'and', 'or' => 'or',
        'operators' => [
            'in' => 'is one of', 'not_in' => 'is not one of', 'filled' => 'is filled', 'empty' => 'is empty',
            'gt' => '>', 'gte' => '≥', 'lt' => '<', 'lte' => '≤',
        ],
        'summary' => [
            'requires' => 'If :condition — :target is required',
            'excludes' => 'If :condition — :target is unavailable',
            'shows_if' => 'Show :target if :condition',
        ],
        'hidden_heading' => 'Some rules cannot be shown in the editor',
        'hidden_description' => 'Rules with complex conditions: :count. They stay in effect and are not changed when you save.',
    ],

    'configurator' => [
        'action' => 'Configurator preview', 'heading' => 'Configurator preview',
        'description' => 'Choose options the way a customer would. Nothing is saved.',
        'close' => 'Close', 'currency' => 'Currency', 'quantity' => 'Quantity', 'result' => 'Result',
        'valid' => 'Configuration is valid', 'invalid' => 'Configuration is invalid', 'errors' => 'What is wrong',
        'weight' => 'Weight: :grams g', 'price' => 'Price: :price', 'in_stock' => 'In stock: :qty', 'out_of_stock' => 'Out of stock',
    ],
];
