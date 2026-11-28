# LEC Foundation

Фундамент для клиентских решений: e-commerce (движок опций товара), B2B, ERP, маркетинг.
Модульный монолит (DDD) на **Laravel 13**, **Filament 5**, **PostgreSQL 16**, REST API на **Sanctum**.
Каждый клиент получает отдельную инсталляцию (single-tenant), а нужные модули включаются конфигом.

> 📚 **Полная документация:** [docs/README.md](docs/README.md) — разделы для **пользователей** (админ-панель) и **разработчиков**.
> Архитектура: [ARCHITECTURE.md](ARCHITECTURE.md) · ADR: [docs/adr/](docs/adr/) · REST API: [docs/architecture/api.md](docs/architecture/api.md).

---

## Быстрый старт

```bash
docker compose up -d                    # pgsql :5433, pgsql-test :5434, redis :6380, mailpit :8026
composer install && cp .env.example .env && php artisan key:generate
php artisan migrate --seed              # + permissions:sync и демо-админ из SEED_ADMIN_EMAIL/SEED_ADMIN_PASSWORD
php artisan serve --port=8020           # админка: http://localhost:8020/admin
npm run build                           # фронтенд-ассеты (или npm run dev)
composer ci                             # pint · module:boundaries · deptrac · phpstan · тесты
```

Демо-админ по умолчанию: `admin@lec.test` / `admin-password-local` (только для локальной разработки; в production задавайте `SEED_ADMIN_EMAIL` и `SEED_ADMIN_PASSWORD`).
Подробная инструкция — [docs/development/01-local-setup.md](docs/development/01-local-setup.md).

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

**Включённые модули** (`modules/`): Core (всегда), Identity (всегда, `"core": true`), Tenancy, Localization, Tax, Customer, Catalog, Inventory, Marketing (частично), Pricing, а также каркасы Analytics и SocialPromotion.
Composer содержит зарезервированные PSR-4-пространства для будущих модулей **Sales, Finance, B2B, Procurement** — кода в них пока нет. Фактическое состояние и команды проверки — [docs/development/10-module-status.md](docs/development/10-module-status.md).

- **Границы модулей.** `php artisan module:boundaries` генерирует `deptrac.yaml` из `depends_on`. Модуль может использовать Core и *публичный* слой модулей, от которых зависит. CI падает на любом нарушении.
- **Взаимодействие.** Синхронно через `Domain/Contracts`, привязанные в контейнере. Асинхронно через доменные события (`DomainEvent`), которые пишутся в transactional outbox и рассылаются слушателям и вебхукам (HMAC-подпись, ретраи, dead-letter).
- **Деньги.** `Money` (brick/money): колонки `<name>_amount bigint` + `currency`. В API это `{"amount":"1999","currency":"EUR","formatted":"19,99 €"}`. Базовая валюта — `BASE_CURRENCY`.
- **Идентификаторы.** Внутри используется `bigint`, наружу (URL и API) — `public_id` (ULID).
- **Права.** Формат `<module>.<resource>.<action>`. Одна и та же строка служит permission для Policy и ability для токена Sanctum; токен не может иметь больше прав, чем его владелец. Супер-роль: `super-admin`.

Решения записаны в `docs/adr/`, модель данных — в `docs/architecture/data-model.md`, контракты и события — в `docs/architecture/module-contracts.md`, IA админки — в `docs/ux/admin-ia.md`.

## Сборка решения под клиента

```dotenv
MODULES_ENABLED=Catalog,Sales,B2B        # зависимости и core-модули подтягиваются автоматически; `*` — все
MODULES_DISABLED=Marketing
BASE_CURRENCY=EUR
CONTENT_LOCALES=ru,en
```

Клиентские доработки живут в отдельном модуле, ядро при этом не правится:

```bash
php artisan make:module ClientAcme --depends=Catalog,Pricing
composer dump-autoload && php artisan module:boundaries
php artisan permissions:sync
```

Точки расширения: контракты (`Domain/Contracts`, переопределяются в контейнере), доменные события, pipeline-этапы, custom fields (`core_custom_field_definitions`).
См. [docs/development/03-module-system.md](docs/development/03-module-system.md).

## REST API

- База: `/api/v1`. Аутентификация: `POST /api/v1/auth/token` → Bearer-токен с abilities.
- Admin-эндпоинты: `/api/v1/admin/*`, витринные: `/api/v1/store/*`. Health-check: `GET /up`.
- Ошибки в формате RFC 9457 (`application/problem+json`).
- Для POST/PATCH поддерживается `Idempotency-Key`. Rate limit по токену.
- Полный каталог эндпоинтов — [docs/architecture/api.md](docs/architecture/api.md); гайд для разработчиков — [docs/development/04-api-development.md](docs/development/04-api-development.md).

## Админ-панель

Filament 5, `/admin`, топ-навигация. Группы: **Продажи**, **Коммерция** (кластеры Каталог, Клиенты и B2B, Маркетинг), **Учёт** (кластер Склад и закупки), **Система** (кластер Настройки, пользователи, роли, вебхуки, журнал, тенанты). Каждый модуль добавляет свои экраны автоматически, видимость задают Policy. Общие компоненты: `MoneyColumn`, `MoneyEntry`, `MoneyInput`, `TranslatableTabs`.
Пользовательская документация — [docs/users/](docs/users/README.md); карта IA — [docs/ux/admin-ia.md](docs/ux/admin-ia.md).

## Документация

| Раздел | Для кого | Где |
|---|---|---|
| Обзор и быстрый старт | все | этот файл |
| Пользователи (админ-панель) | пользователи | [docs/users/](docs/users/README.md) |
| Разработчики | разработчики | [docs/development/](docs/development/README.md) |
| Архитектура | разработчики | [ARCHITECTURE.md](ARCHITECTURE.md) |
| REST API | интеграторы | [docs/architecture/api.md](docs/architecture/api.md) |
| Модель данных | разработчики | [docs/architecture/data-model.md](docs/architecture/data-model.md) |
| Контракты модулей | разработчики | [docs/architecture/module-contracts.md](docs/architecture/module-contracts.md) |
| ADR | разработчики | [docs/adr/](docs/adr/README.md) |
| UX / IA админки | дизайн/разработка | [docs/ux/admin-ia.md](docs/ux/admin-ia.md) |
| Требования (Discovery) | продукт/разработка | [docs/spec/](docs/spec/) |
| QA-гейты | QA | [docs/qa/](docs/qa/) |

## Статус спринта

| Фаза | Статус |
|---|---|
| 0. Discovery — `docs/spec/` | ✅ |
| 1. Architecture — `docs/adr/`, `docs/architecture/`, `docs/ux/` | ✅ |
| 2. Foundation — Core, Identity, инструменты, CI | ✅ гейт: `docs/qa/phase-2-gate.md` |
| 3. Модули: Localization → Tax → Customer → Catalog → Pricing → Inventory; P0/P1 маркетинга (акции, сегменты, кампании) готовы; Sales/Finance/B2B/Procurement — впереди | ⏳ гейт: `docs/qa/phase-3-gate.md`, статус: [docs/development/10-module-status.md](docs/development/10-module-status.md) |

## Лицензия

MIT (см. `composer.json`).
