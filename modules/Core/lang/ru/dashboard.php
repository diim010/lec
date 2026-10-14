<?php

return [
    'period' => [
        'days' => ':days дн.',
        'custom' => 'Период',
        'from' => 'С',
        'to' => 'По',
    ],
    'vs_previous' => ':change к прошлому периоду',
    'no_baseline' => 'Нет данных за прошлый период',
    'integration_health' => [
        'heading' => 'Интеграции',
        'delivery_rate' => 'Успешные вебхуки',
        'delivery_rate_description' => ':succeeded из :total доставок',
        'no_deliveries' => 'За период доставок не было',
        'failed' => 'Ошибки доставки',
        'failed_description' => ':dead — ретраи исчерпаны',
        'endpoints' => 'Эндпоинты с проблемами',
        'endpoints_description' => 'отключено :disabled · с ошибками :failing',
        'endpoints_ok' => 'Все :total эндпоинтов в порядке',
        'outbox' => 'Очередь outbox',
        'outbox_oldest' => 'Самое старое ждёт :age',
        'outbox_empty' => 'Все события отправлены',
    ],
];
