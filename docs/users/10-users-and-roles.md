# Модуль Identity — пользователи, роли, права

Кластер **Система** (`/admin`), модуль Identity (всегда включён, `"core": true`). Управление пользователями **панели**, ролями, правами, API-токенами и журналом действий.

> Не путать с модулем Customer (клиенты вашего бизнеса, [06-customers.md](06-customers.md)).

## Пользователи (`/admin/users`)

- имя, email, пароль, аватар; **активность**; последний вход; **роли**;
- создание, редактирование, просмотр, деактивация, удаление (мягкое) + восстановление;
- **деактивированный/удалённый пользователь не может войти, его токены перестают работать**;
- защита: нельзя удалить самого себя; токен не может иметь больше прав, чем владелец (проверка не пересекается с super-admin bypass для безопасности).

## Роли (`/admin/roles`)

**Роль** = набор прав. Создание/редактирование/удаление; **матрица прав** (`SyncsPermissionMatrix`). Встроенная супер-роль **`super-admin`** — все права.

### Формат прав

`<module>.<resource>.<action>`, например `catalog.products.view`, `catalog.products.create`, `identity.users.update`. Базовые действия: `view`, `create`, `update`, `delete` + доменные (`publish`, `archive`, `anonymize`, `restore`, `export`, `receive`, `transfer`, `adjust`, `rotate-secret`, …).

**Одна строка — два механизма:** право для Filament Policy **и** ability для Sanctum-токена. Токен не может иметь abilities сверх прав владельца.

### Синхронизация

`php artisan permissions:sync` — идемпотентно создаёт права из всех включённых модулей; выполняется при установке и при каждом деплое. Права выключенных модулей не предлагаются.

## API-токены

**На карточке пользователя → токены** (Sanctum):

- имя токена; **abilities** (подмножество ваших прав); срок действия;
- **секрет показывается один раз**; отзыв;
- токены неактивных/удалённых пользователей не работают.

Для интеграций можно выпустить токен через `POST /api/v1/auth/token` — см. [12-api-quickstart.md](12-api-quickstart.md).

## Журнал действий (`/admin/activities`)

**Audit log** (spatie/laravel-activitylog): кто (`causer`), что сделал (`event`: created/updated/deleted/restored), над чем (`subject`), какие поля изменились (`attribute_changes`: `old` → `new`), свойства, время. Фильтры по субъекту/инициатору. Право `identity.activity.view`. API `GET /api/v1/admin/system/activity`.

## Права модуля Identity

- `identity.users.view/create/update/delete`
- `identity.roles.view/create/update/delete`
- `identity.tokens.view/create/update/delete`
- `identity.activity.view`

## Советы

- Принцип наименьших привилегий: роли под задачи; отдельные токены под интеграции с минимальными abilities.
- Не передавать `super-admin` токенам.
- Регулярно проверять журнал действий.
