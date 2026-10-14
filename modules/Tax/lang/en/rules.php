<?php

return [
    'label' => 'Tax rule', 'plural' => 'Tax rules (exceptions)', 'type' => 'Type',
    'sections' => ['rule' => 'Rule', 'conditions' => 'Conditions', 'legal_note' => 'Legal note', 'status' => 'Status', 'period' => 'Validity period'],
    'conditions_hint' => 'The rule applies only when ALL conditions hold. Empty fields do not restrict.',
    'any' => 'Any', 'eu' => 'European Union',
    'customer_type' => 'Customer type', 'tax_id_status' => 'Tax id',
    'both_in' => 'Seller and buyer are both in', 'both_in_hint' => 'Ship-from country (channel/warehouse) and the buyer country.',
    'buyer_outside' => 'Buyer is outside',
    'cross_border' => 'Seller and buyer countries differ', 'cross_border_hint' => 'Requires the origin address on the document.',
    'certificate' => 'Has an exemption certificate', 'certificate_hint' => 'An approved certificate of the customer or company.',
    'zones' => 'Only in zones', 'classes' => 'Only for classes',
    'override_rate' => 'Rate', 'override_rate_hint' => 'Replaces the zone rates for matching lines.',
    'legal_note' => 'Text', 'legal_note_hint' => 'Printed on invoices and orders, e.g. "Reverse charge — Art. 196 Directive 2006/112/EC".',
    'priority_hint' => 'Rules are checked in ascending order: lower number first.',
    'stop_processing' => 'Stop after applying', 'stop_processing_hint' => 'Later rules are not checked for the line.',
    'callout' => ['heading' => 'Rules run before rates', 'description' => 'A matching rule changes the rate of the line. Lines in "Exempt" classes are never affected.'],
    'chips' => [
        'always' => 'Always', 'cross_border' => 'Cross-border sale', 'both_in' => 'Both parties in :area', 'buyer_outside' => 'Buyer outside :area',
        'certificate' => 'Certificate', 'zones' => 'Zones: :count', 'classes' => 'Classes: :classes',
        'customer_type' => ['person' => 'B2C', 'business' => 'B2B'],
        'tax_id_status' => ['valid' => 'Tax id verified', 'invalid' => 'Tax id invalid', 'unavailable' => 'Tax id unchecked'],
    ],
    'empty' => ['heading' => 'No rules yet', 'description' => 'Rules describe exceptions: EU reverse charge, certificate exemptions, exports.'],
];
