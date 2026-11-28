<?php

declare(strict_types=1);

return [
    'impersonation' => [
        'ttl_minutes' => 30,
        'rate_limit' => 6,
        'panels' => [
            'dealer' => ['role' => 'dealer', 'path' => 'dealer'],
            'distributor' => ['role' => 'distributor', 'path' => 'distributor'],
            'seller' => ['role' => 'sales-rep', 'path' => 'seller'],
        ],
    ],
];
