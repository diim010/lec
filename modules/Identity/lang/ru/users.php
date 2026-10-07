<?php

return [
    'label' => 'Пользователь',
    'plural' => 'Пользователи',
    'sections' => ['profile' => 'Профиль', 'security' => 'Безопасность', 'access' => 'Доступ'],
    'fields' => [
        'name' => 'Имя', 'email' => 'Email', 'locale' => 'Язык интерфейса', 'timezone' => 'Часовой пояс',
        'password' => 'Пароль', 'password_confirmation' => 'Повтор пароля', 'is_active' => 'Активен',
        'roles' => 'Роли', 'last_login_at' => 'Последний вход', 'created_at' => 'Создан', 'updated_at' => 'Изменён',
    ],
    'hints' => [
        'roles' => 'Доступны только роли, права которых есть у вас самих.',
        'password' => 'Минимум 12 символов. Оставьте пустым, чтобы не менять.',
        'is_active' => 'Неактивные пользователи не могут войти в панель и использовать API.',
    ],
    'errors' => ['role_not_assignable' => 'Нельзя назначить роль с правами, которых у вас нет.'],
    'placeholders' => ['default' => 'По умолчанию', 'never' => 'Никогда'],
    'actions' => ['deactivate' => 'Деактивировать'],
    'notifications' => ['deactivated' => 'Деактивировано пользователей: :count'],
];
