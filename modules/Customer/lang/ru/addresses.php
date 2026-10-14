<?php

return [
    'label' => 'Адрес',
    'plural' => 'Адреса',
    'fields' => [
        'label' => 'Название', 'company' => 'Компания', 'first_name' => 'Имя', 'last_name' => 'Фамилия', 'country' => 'Страна',
        'region' => 'Регион', 'city' => 'Город', 'postcode' => 'Индекс', 'line1' => 'Адрес', 'line2' => 'Квартира, офис',
        'phone' => 'Телефон', 'tax_id' => 'ИНН / налоговый номер', 'address' => 'Адрес',
        'default_billing' => 'Платёжный по умолчанию', 'default_shipping' => 'Доставка по умолчанию',
    ],
    'placeholders' => ['label' => 'Дом, офис, склад'],
    'hints' => ['first_is_default' => 'Первый адрес автоматически становится адресом по умолчанию.'],
    'actions' => ['add' => 'Добавить адрес'],
    'empty' => ['heading' => 'Адресов нет', 'description' => 'Добавьте адрес доставки или плательщика.'],
];
