<?php

use Illuminate\Support\Env;

return [
    /*
     | Minutes after which an order reservation expires and is swept back into free stock.
     | null (default) keeps reservations until the order releases or consumes them.
     */
    'reservation_ttl_minutes' => Env::get('INVENTORY_RESERVATION_TTL_MINUTES'),

    /*
     | Hard bounds for hostile or mistaken input (numeric(18,4) holds far more).
     */
    'max_reservation_lines' => 500,
];
