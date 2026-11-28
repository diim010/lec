<?php

return [
    'label' => 'Tenant',
    'plural' => 'Tenants & subdomains',
    'sections' => ['identity' => 'Identity', 'contact' => 'Contact & status'],
    'fields' => [
        'name' => 'Name',
        'subdomain' => 'Subdomain',
        'domain' => 'Custom domain',
        'contact_email' => 'Contact email',
        'is_active' => 'Active',
        'notes' => 'Notes',
        'distributors' => 'Distributors',
        'created_at' => 'Created',
    ],
    'hints' => [
        'subdomain' => 'Single DNS label: lowercase letters, digits, hyphens. Used as <label>.your-domain. Reserved names are blocked.',
        'domain' => 'Optional custom hostname (no https://, no path). Stored lowercase.',
    ],
    'empty' => [
        'heading' => 'No tenants yet',
        'description' => 'Create a tenant to assign a subdomain. Tenants are administered by the main administrator.',
    ],
];
