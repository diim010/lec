 w# LEC Foundation

Фундамент для клиентских решений: e-commerce (движок опций товара), B2B, ERP, маркетинг.
Модульный монолит (DDD) на **Laravel 13**, **Filament 5**, **PostgreSQL 16**, REST API на **Sanctum**.
Каждый клиент получает отдельную инсталляцию (single-tenant), а нужные модули включаются конфигом.

## Быстрый старт

```bash
docker compose up -d             w          # pgsql :5433, pgsql-test :5434, redis :6380, mailpit :8026
composer install && cp .env.example .env && php artisan key:generate
php artisan migrate --seed           # + permissions:sync и демо-админ из SEED_ADMIN_EMAIL/SEED_ADMIN_PASSWORD
php artisan serve --port=8020        # админка: /admin
composer ci                          # pint · module:boundaries · deptrac · phpstan · тесты
```

## Архитектура

```
app/                     bootstrap: ModulesServiceProvider, панели Filament
modules/<Name>/
  module.json            name, version, depends_on, core
  src/Domain/            Models, Enums, Events, Contracts, ValueObjects   ← публичное API модуля: Contracts, Events, Enums, ValueObjects
  src/Application/       Actions (use-cases), Data (DTO)                  ← Data тоже публичное
  src/Infrastructure/    реализации контрактов, интеграции
  src/Http/Api/V1/       Controllers, Requests, Resources
  src/Filament/          Resources, Pages, Widgets (подключаются в панель автоматически)
  database/ routes/api.php lang/{ru,en} tests/
```

- **Границы модулей.** `php artisan module:boundaries` генерирует `deptrac.yaml` из `depends_on`. Модуль может использовать Core и *публичный* слой модулей, от которых зависит. CI падает на любом нарушении.
- **Взаимодействие.** Синхронно через `Domain/Contracts`, привязанные в контейнере. Асинхронно через доменные события (`DomainEvent`), которые пишутся в transactional outbox и рассылаются слушателям и вебхукам (HMAC-подпись, ретраи, dead-letter).
- **Деньги.** `Money` (brick/money): колонки `<name>_amount bigint` + `currency`. В API это `{"amount":"1999","currency":"EUR","formatted":"19,99 €"}`.
- **Идентификаторы.** Внутри используется `bigint`, наружу (URL и API) — `public_id` (ULID).
- **Права.** Формат `<module>.<resource>.<action>`. Одна и та же строка служит permission для Policy и ability для токена Sanctum; токен не может иметь больше прав, чем его владелец.

Решения записаны в `docs/adr/`, модель данных — в `docs/architecture/data-model.md`, контракты и события — в `docs/architecture/module-contracts.md`, IA админки — в `docs/ux/admin-ia.md`.

## Сборка решения под клиента

```dotenv
MODULES_ENABLED=Catalog,Sales,B2B        # зависимости и core-модули подтягиваются автоматически
MODULES_DISABLED=Marketing
BASE_CURRENCY=EUR
CONTENT_LOCALES=de,en
```

Клиентские доработки живут в отдельном модуле, ядро при этом не правится:

```bash
php artisan make:module ClientAcme --depends=Sales,Catalog
composer dump-autoload && php artisan module:boundaries
```

Точки расширения: контракты (`Domain/Contracts`, переопределяются в контейнере), события, pipeline-этапы, custom fields (`core_custom_field_definitions`).

## REST API

- База: `/api/v1`. Аутентификация: `POST /api/v1/auth/token` → Bearer-токен с abilities.
- Ошибки в формате RFC 9457 (`application/problem+json`).
- Для POST/PATCH поддерживается `Idempotency-Key`. Rate limit по токену.

## Админ-панель

Группы (по частоте работы): **Продажи**, **Коммерция** (кластеры Каталог, Клиенты и B2B, Маркетинг), **Учёт** (кластер Склад и закупки, счета), **Система** (Настройки, пользователи, роли, вебхуки, журнал). Каждый модуль добавляет свои экраны автоматически, а видимость задают Policy. Общие компоненты: `MoneyColumn`, `MoneyEntry`, `MoneyInput`, `TranslatableTabs`.

## Статус спринта

| Фаза | Статус |
|---|---|
| 0. Discovery — `docs/spec/` | ✅ |
| 1. Architecture — `docs/adr/`, `docs/architecture/`, `docs/ux/` | ✅ |
| 2. Foundation — Core, Identity, инструменты, CI | ✅ гейт: `docs/qa/phase-2-gate.md` |
| 3. Модули: Localization → Tax → Customer → Catalog → Pricing → Inventory → Sales → Finance → B2B → Procurement → Marketing | ⏳ |
