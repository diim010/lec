<?php

// Lets Larastan infer model properties from every module's migrations.
return [
    'parameters' => [
        'databaseMigrationsPath' => array_values(array_filter([
            __DIR__.'/database/migrations',
            ...glob(__DIR__.'/modules/*/database/migrations', GLOB_ONLYDIR) ?: [],
        ])),
    ],
];
