<?php

/*
 * Module defaults. Override per installation by publishing config/tax.php
 * (e.g. 'rounding' => env('TAX_ROUNDING', 'per_line')).
 */
return [
    // per_line | per_document (ADR-0006 §7)
    'rounding' => 'per_line',

    // EU VAT number validation through VIES; the null validator reports "unavailable" when disabled.
    'vies' => [
        'enabled' => false,
        'url' => 'https://ec.europa.eu/taxation_customs/vies/rest-api',
        'timeout' => 8,
    ],
];
