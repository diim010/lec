<?php

return [
    'plural' => 'API-токены',
    'fields' => ['name' => 'Название', 'abilities' => 'Права токена', 'last_used_at' => 'Использован', 'expires_at' => 'Истекает'],
    'actions' => ['issue' => 'Выпустить токен', 'revoke' => 'Отозвать'],
    'notifications' => ['issued' => 'Токен выпущен', 'copy_now' => 'Скопируйте токен сейчас — он больше не будет показан: :token'],
];
