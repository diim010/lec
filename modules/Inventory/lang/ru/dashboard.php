<?php

return [
    'heading' => 'Склад',
    'available' => 'Доступно к продаже',
    'available_description' => 'Позиций: :positions · Складов: :warehouses',
    'low' => 'Ниже минимума',
    'low_description' => ':share% позиций пора пополнить',
    'low_none' => 'Все позиции выше минимума',
    'out' => 'Нет в наличии',
    'out_description' => 'Свободного остатка нет',
    'out_none' => 'Дефицита нет',
    'movements' => 'Движения',
    'movements_description' => 'За :days дн. · приход, расход, перемещения',
    'attention' => [
        'type' => 'Склад',
        'out_detail' => ':sku · :warehouse · нет в наличии',
        'negative_detail' => ':sku · :warehouse · отрицательный остаток',
        'low_detail' => ':sku · :warehouse · минимум :point',
    ],
];
