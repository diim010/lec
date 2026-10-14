<?php

return [
    'title' => 'Variants', 'label' => 'variant', 'plural' => 'variants',
    'fields' => [
        'sku' => 'SKU', 'combination' => 'Combination', 'is_active' => 'Active', 'weight' => 'Weight, g',
        'barcode' => 'Barcode', 'hash' => 'Combination hash',
    ],
    'delete_description' => 'The variant is removed from the product. If it has orders, deactivate it instead.',
    'bulk' => [
        'activate' => 'Activate', 'deactivate' => 'Deactivate',
        'deactivate_description' => 'Inactive variants cannot be ordered, order history is kept.',
        'activated' => 'Variants activated', 'deactivated' => 'Variants deactivated',
    ],
    'empty' => [
        'heading' => 'No variants yet',
        'description' => 'Mark options as “creates variants” and generate the combinations.',
    ],
    'generate' => [
        'action' => 'Generate variants', 'heading' => 'Generate variants', 'submit' => 'Create variants',
        'step_settings' => 'Settings', 'step_preview' => 'Preview',
        'sku_template' => 'SKU template', 'sku_hint' => 'Available tokens: :tokens',
        'activate' => 'Activate new variants', 'deactivate_orphans' => 'Deactivate outdated variants',
        'deactivate_orphans_hint' => 'Variants whose combination is no longer valid (a value was removed or an excluding rule was added).',
        'summary' => ':new to create, :excluded excluded by rules, :exists already exist',
        'orphans_keep' => 'Outdated variants: :count — they stay active.',
        'orphans_deactivate' => 'Outdated variants: :count — they will be deactivated.',
        'cannot_generate' => 'Cannot generate variants', 'status' => 'Status',
        'more_rows' => 'and :count more combinations…',
        'done' => 'Variants created: :count',
        'done_details' => 'Already existed: :exists · excluded by rules: :excluded · outdated deactivated: :orphans',
        'failed' => 'Variants not created',
    ],
];
