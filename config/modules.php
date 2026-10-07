<?php

return [
    /*
    | Modules enabled for this installation. "*" enables every module found in
    | modules/. Otherwise a comma-separated list; dependencies and "core"
    | modules are always pulled in automatically.
    */
    'enabled' => env('MODULES_ENABLED', '*') === '*'
        ? '*'
        : array_values(array_filter(array_map('trim', explode(',', (string) env('MODULES_ENABLED'))))),

    'disabled' => array_values(array_filter(array_map('trim', explode(',', (string) env('MODULES_DISABLED', ''))))),

    'path' => base_path('modules'),
];
