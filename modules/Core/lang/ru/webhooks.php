<?php

return [
    'label' => 'Вебхук',
    'plural' => 'Вебхуки',
    'deliveries' => 'Доставки',
    'all_events' => 'Все события (*)',
    'badge_tooltip' => 'Ошибки доставки',
    'sections' => ['endpoint' => 'Получатель', 'subscription' => 'Подписка'],
    'fields' => ['name' => 'Название', 'secret' => 'Секрет подписи', 'is_active' => 'Активен', 'events' => 'События', 'failures' => 'Ошибок подряд', 'last_success_at' => 'Последний успех'],
    'hints' => ['secret' => 'HMAC-SHA256: заголовок Webhook-Signature = "t=<unix>,v1=<hex>". Оставьте пустым, чтобы не менять.'],
    'actions' => ['ping' => 'Проверить'],
    'notifications' => ['ping_queued' => 'Тестовое событие поставлено в очередь'],
    'empty' => ['heading' => 'Нет вебхуков', 'description' => 'Подпишите внешние системы (ERP, CRM, склад) на события заказов, остатков и котировок.'],
];
