<?php

return [
    'tax_mode' => ['inclusive' => 'С налогом', 'exclusive' => 'Без налога'],
    'tax_mode_hint' => ['inclusive' => 'Цены в каталоге уже включают налог (B2C, РФ/ЕС).', 'exclusive' => 'Налог добавляется сверху (B2B, США).'],
    'tax_address_basis' => ['shipping' => 'Доставки', 'billing' => 'Плательщика', 'origin' => 'Отгрузки'],
    'channel_type' => ['storefront' => 'Интернет-магазин', 'b2b_portal' => 'B2B-портал', 'marketplace' => 'Маркетплейс', 'pos' => 'Розница (POS)'],
    'rounding_mode' => ['half_up' => 'Математическое (0,5 вверх)', 'half_even' => 'Банковское', 'up' => 'Всегда вверх', 'down' => 'Всегда вниз'],
    'dimension' => ['count' => 'Штучные', 'mass' => 'Масса', 'length' => 'Длина', 'volume' => 'Объём', 'area' => 'Площадь', 'time' => 'Время'],
];
