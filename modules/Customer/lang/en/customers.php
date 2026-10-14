<?php

return [
    'label' => 'Customer',
    'plural' => 'Customers',
    'tabs' => [
        'all' => 'All', 'persons' => 'Persons', 'businesses' => 'Businesses', 'marketing' => 'Marketing consent',
        'profile' => 'Profile', 'addresses' => 'Addresses', 'business' => 'Business details', 'preferences' => 'Preferences & consent',
    ],
    'sections' => ['preferences' => 'Preferences', 'consent' => 'Marketing consent', 'kpi' => 'Key figures', 'details' => 'Details'],
    'fields' => [
        'name' => 'Customer', 'type' => 'Type', 'first_name' => 'First name', 'last_name' => 'Last name', 'email' => 'Email', 'phone' => 'Phone',
        'group' => 'Group', 'status' => 'Status', 'is_active' => 'Active', 'notes' => 'Internal notes', 'tax_id' => 'Tax ID / VAT number',
        'locale' => 'Language', 'currency' => 'Currency', 'birth_date' => 'Date of birth', 'accepts_marketing' => 'Marketing',
        'marketing_consent_at' => 'Consent given', 'created_at' => 'Created', 'anonymized_at' => 'Anonymized',
    ],
    'hints' => [
        'type' => 'Businesses can carry a tax ID and belong to B2B groups.',
        'email' => 'Unique among customers, case-insensitive.',
        'phone' => 'International E.164 format, e.g. +14155550123.',
        'group' => 'The group drives the customer\'s price list and promotions.',
        'is_active' => 'An inactive customer cannot place new orders.',
        'notes' => 'Visible to staff only; never shown in emails or the storefront.',
        'tax_id' => 'VAT / tax number when the company is not set up in the B2B module.',
        'locale' => 'Language for the customer\'s emails and documents.',
        'currency' => 'Preferred currency; the channel currency is used when empty.',
        'consent' => 'Consent is stored with a timestamp (GDPR, 152-FZ). Withdrawing it clears the timestamp.',
    ],
    'validation' => ['phone' => 'Use the E.164 format: +14155550123.'],
    'consent' => ['given_at' => 'Consent given :date'],
    'kpi' => [
        'pending' => 'Filled in once the Sales module is connected.',
        'orders' => 'Orders', 'ltv' => 'Lifetime value', 'last_order' => 'Last order',
    ],
    'actions' => ['create' => 'Create customer', 'anonymize' => 'Anonymize (GDPR)', 'change_group' => 'Change group'],
    'anonymize' => [
        'modal_heading' => 'Anonymize customer ":name"?',
        'modal_description' => 'Name, email, phone, tax ID, date of birth, notes and all addresses are erased permanently. Orders and invoices are kept without personal data. This cannot be undone.',
        'confirm_label' => 'Type the email :email to confirm',
        'confirm_mismatch' => 'The email does not match.',
        'submit' => 'Anonymize permanently',
    ],
    'anonymized' => [
        'heading' => 'Customer anonymized',
        'description' => 'Personal data has been erased. The record only remains to keep orders and reports consistent.',
    ],
    'notifications' => ['anonymized' => 'Customer anonymized', 'group_changed' => 'Group changed for :count customers'],
    'empty' => ['heading' => 'No customers yet', 'description' => 'Customers appear when they check out; you can also add them manually.'],
    'errors' => [
        'restore_email_taken' => 'Cannot restore: another active customer already uses this email.',
        'anonymized' => 'An anonymized customer cannot be modified.',
        'email_taken' => 'A customer with this email already exists.',
    ],
];
