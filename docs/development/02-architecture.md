# Архитектура

Краткая версия. Полный текст — [../../ARCHITECTURE.md](../../ARCHITECTURE.md) (EN), решения — [../adr/](../adr/README.md), контракты — [../architecture/module-contracts.md](../architecture/module-contracts.md), модель данных — [../architecture/data-model.md](../architecture/data-model.md).

## Принципы

- **Модульный монолит (DDD).** Вся доменная логика в `modules/<Name>/`; `app/` — только bootstrap (провайдеры, панель Filament).
- **Single-tenant.** Каждый клиент — отдельная инсталляция; модули включаются конфигом (`MODULES_ENABLED`/`MODULES_DISABLED`, core всегда).
- **Границы модулей жёсткие.** Модуль видит Core + **публичный** слой модулей из `depends_on`. Проверка deptrac в CI.
- **Зависимости направлены внутрь.** Внешний код зависит от `Domain/Contracts`, реализации привязываются в контейнере; конкретики фреймворка — в `Infrastructure`.
- **События для связи.** Синхронно — контракты; асинхронно — доменные события через **transactional outbox** + вебхуки.

## Стек

| Слой | Технология |
|---|---|
| Runtime | PHP 8.5 (треб. `^8.3`), Laravel 13 |
| Admin UI | Filament 5 |
| БД | PostgreSQL 16 |
| Кэш/очереди | Redis 7 |
| Auth | Sanctum 4 (Bearer + abilities) |
| Деньги | brick/money (integer minor units) |
| Права | spatie/laravel-permission |
| DTO | spatie/laravel-data |
| Переводы | spatie/laravel-translatable (JSONB) |
| Фильтры API | spatie/laravel-query-builder |
| Audit | spatie/laravel-activitylog |
| Настройки | spatie/laravel-settings |
| Анализ | PHPStan (larastan), deptrac |
| Стиль | Laravel Pint |
| Тесты | Pest 4 + PHPUnit 12 |
| Фронтенд | Vite 8, Tailwind 4 |

## Слои модуля

```
modules/<Name>/
├── module.json
├── src/
│   ├── Domain/            # бизнес-логика, независима от фреймворка
│   │   ├── Models/  Enums/  Events/  Contracts/  ValueObjects/  Exceptions/  Policies/  Services/
│   ├── Application/       # оркестрация use-case
│   │   ├── Actions/  Data/  Listeners/
│   ├── Infrastructure/    # реализации контрактов, интеграции
│   ├── Http/Api/V1/       # REST: Controllers, Requests, Resources
│   ├── Filament/          # админ-панель: Resources, Pages, Widgets, Clusters
│   ├── Providers/         # ModuleServiceProvider
│   └── Console/           # artisan-команды
├── database/  (migrations/ factories/ seeders/)
├── routes/api.php
├── lang/{ru,en}/
└── tests/{Feature,Unit}/
```

**Публичная поверхность модуля** (видна другим): `Domain/Contracts`, `Domain/Events`, `Domain/Enums`, `Domain/ValueObjects`, `Domain/Exceptions`, `Application/Data`. Всё остальное приватно. Модели **не** пересекают границы — только DTO/события с public IDs.

## Конвенции данных

- **Идентификаторы:** внутри `bigint` autoincrement; наружу `public_id` ULID ([ADR-0002](../adr/0002-ulid-public-ids-bigint-pk.md)).
- **Деньги:** `<name>_amount bigint` + `currency char(3)`; `MoneyCast`; `Money` (brick/money); `{"amount":"1999","currency":"EUR","formatted":"19,99 €"}` ([ADR-0003](../adr/0003-money-integer-minor-units.md)). Конвертация со снимком курса ([ADR-0004](../adr/0004-multi-currency-exchange-rate-snapshots.md)). Базовая валюта `BASE_CURRENCY`.
- **Переводы:** JSONB-колонки spatie/laravel-translatable, `{"ru":"...","en":"..."}` ([ADR-0005](../adr/0005-translatable-jsonb-content.md)); локали `CONTENT_LOCALES`.
- **Права:** `<module>.<resource>.<action>`; `Permissions::crud()`, `readOnly()`; одна строка = Policy + Sanctum ability; супер-роль `super-admin`. `php artisan permissions:sync`.
- **Таблицы:** префикс модуля (`cat_`, `inv_`, `ten_`, `core_`, …); soft deletes; `LogsActivity`.

## Межмодульное взаимодействие

### Синхронно — контракты

Интерфейсы в `Domain/Contracts/`, привязка в сервис-провайдере; потребитель зависит от интерфейса. Примеры (полный список — module-contracts.md): `CurrencyProvider`, `LocaleProvider`, `TaxCalculator`, `TaxZoneResolver`, `PriceResolver`, `ConfigurationResolver`, `StockAvailability`, `ReservationService`, `CustomerDirectory`, `CurrencyConverter`, `ExchangeRateProvider`. Переопределяются через `app->singleton`/`bind` в `bootModule()`.

### Асинхронно — доменные события

`DomainEvent` ([ADR-0007](../adr/0007-domain-events-and-transactional-outbox.md)):

- имя `<module>.<aggregate>.<verb>`; `version()`; `webhookAlias()` (null = внутреннее); `payload()` с public IDs + снимками, без Eloquent;
- `RecordsDomainEvents`; событие пишется в `core_outbox_messages` **в той же транзакции**;
- `outbox:relay` → Laravel-listeners + вебхуки; at-least-once.

## Инфраструктура Core

- **Webhooks:** HMAC-подпись, ретраи (6, экспоненциальные), dead-letter, автоотключение, SSRF-защита. [users/09-webhooks.md](../users/09-webhooks.md).
- **Transactional outbox.**
- **Document numbers:** `DocumentNumberGenerator`, последовательные без дыр, префиксы/паттерны.
- **Exchange rates:** провайдеры (ECB, CBR…), `FetchExchangeRates`, `ExchangeRateSnapshot`.
- **Custom fields:** `core_custom_field_definitions`.
- **CommerceContext** ([ADR-0009](../adr/0009-commerce-context-object.md)): канал, клиент, валюта, локаль, налоговый контекст.
- **Пайплайны расширения** (например `PriceCalculationStage`).

## REST API

`/api/v1`, `/api/v1/admin/*`, `/api/v1/store/*`; Sanctum; RFC 9457; `Idempotency-Key`; курсорная пагинация; `filter[]`/`sort`/`include`; per-token rate limit; `X-Channel`, `Accept-Language`, `X-Currency`. [04-api-development.md](04-api-development.md).

## Админ-панель

Filament 5 `/admin`; ресурсы модулей подключаются автоматически; топ-навигация; группы + кластеры; Policy-видимость; общие компоненты. [05-admin-panel-development.md](05-admin-panel-development.md), [../ux/admin-ia.md](../ux/admin-ia.md).
