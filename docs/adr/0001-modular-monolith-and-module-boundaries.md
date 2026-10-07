# 0001. Модульный монолит и границы модулей (deptrac)

- Статус: Accepted
- Дата: 2026-10-07
- Связано: 0007, 0010

## Контекст
Фундамент собирается под конкретного клиента (single-tenant, одна инсталляция на клиента), модули включаются конфигом. Команда небольшая, домены сильно связаны транзакционно (заказ ↔ резерв ↔ счёт), одна БД PostgreSQL. Нужна возможность отключить модуль (например, весь ERP) без правок ядра и не допустить «большого кома грязи».

## Решение
1. **Модульный монолит**: один Laravel-процесс, одна БД, модули в `modules/<Name>/` (namespace `Modules\<Name>\`, PSR-4 `"Modules\\": "modules/"`). Микросервисы не используем — нет потребности в независимом деплое/масштабировании, а распределённые транзакции резко удорожают разработку.
2. **Модули**: `Core` (shared kernel), `Identity`, `Localization`, `Tax`, `Customer`, `Catalog`, `Pricing`, `Inventory`, `Sales`, `Finance`, `B2B`, `Procurement`, `Marketing`. Клиентские доработки — `modules/Client*/` или composer-пакеты.
3. **Слои внутри модуля**: `Domain` (Models, ValueObjects, Enums, Events, Exceptions, Contracts) → `Application` (Actions, DTO, Queries, Listeners) → `Infrastructure` → `Http`/`Filament`/`Providers`. Domain не зависит от Http/Filament.
4. **Публичный API модуля** = `Domain/Contracts/*` (интерфейсы + DTO из `Application/DTO`, которые они возвращают) + `Domain/Events/*` (схемы событий). Всё остальное — internal.
5. **Граф зависимостей** (`module.json → depends_on`, ацикличный; `ModuleRegistry` сортирует топологически и регистрирует только включённые):

```mermaid
graph LR
  Core
  Identity --> Core
  Localization --> Core
  Tax --> Localization
  Customer --> Localization
  Catalog --> Tax
  Pricing --> Catalog
  Pricing --> Customer
  Inventory --> Catalog
  Sales --> Pricing
  Sales --> Inventory
  Sales --> Customer
  Finance --> Sales
  B2B --> Finance
  B2B --> Sales
  Procurement --> Inventory
  Marketing --> Sales
```
(транзитивные зависимости на Core/Localization опущены). Обратные направления (например, Inventory реагирует на заказ из Sales) — только через события по имени (0007) или extension-контракты, объявленные нижележащим модулем (0010).

6. **Правила, проверяемые автоматически** (`deptrac.yaml` + `tests/Arch/ModuleBoundariesTest.php`):
   - слой на модуль: `Catalog_Public` = `Modules\Catalog\Domain\Contracts`, `Modules\Catalog\Domain\Events`, `Modules\Catalog\Application\DTO`, `Modules\Catalog\Domain\ValueObjects`; `Catalog_Internal` = остальное;
   - модуль X может зависеть от `Y_Public` только если Y ∈ depends_on(X); от `Y_Internal` — никогда;
   - `Core` доступен всем; Core не зависит ни от одного модуля;
   - Pest Arch: `Domain` не использует `Illuminate\Http`, `Filament`; контроллеры не используют Eloquent-модели чужих модулей; `Action`-классы `final` и имеют один публичный метод `handle()`.
7. **Данные**: таблицы с префиксом модуля (`core_`, `loc_`, `tax_`, `cust_`, `catalog_`, `pricing_`, `inv_`, `sales_`, `fin_`, `b2b_`, `proc_`, `mkt_`; Identity использует стандартные `users`, `personal_access_tokens`, таблицы spatie). Межмодульные ссылки — колонка `<entity>_id bigint` **без FK-constraint** и без каскадов; целостность обеспечивает модуль-владелец через события удаления/архивации (предпочтительно soft delete/архив вместо удаления). FK внутри модуля — обычные, с `ON DELETE CASCADE/RESTRICT` по смыслу.
8. **Транзакции**: синхронный вызов контракта другого модуля в той же DB-транзакции допустим (это преимущество монолита), если вызывающий модуль зависит от вызываемого (например, Procurement → `Inventory\StockLedger::receive()` при проведении приёмки).
9. **Бизнес-логика** — только в `Action`-классах (`Modules\Core\Application\Action`), переиспользуемых Filament, API, очередями и консолью. Контроллеры и Filament-ресурсы тонкие.

## Последствия
+ Включение/выключение модуля = конфиг (`MODULES_ENABLED`), без правок кода.
+ Нарушение границ ловится в CI до ревью.
+ Возможен будущий вынос модуля в сервис: связи уже по ID и событиям.
− Нет FK между модулями → нужны reconciliation-проверки (команда `module:integrity`, Phase 4) и дисциплина soft delete.
− Чтения «через контракт» добавляют маппинг в DTO; для отчётов допускаются read-модели/SQL-вьюхи в модуле-потребителе только по документированным таблицам (исключение фиксируется в ADR).

## Альтернативы
- *Микросервисы* — отклонено: операционная стоимость, распределённые транзакции, нет независимых команд.
- *Классический Laravel `app/` без модулей* — отклонено: нельзя собирать решение под клиента, границы не проверяются.
- *nwidart/laravel-modules* — отклонено: тянет свою структуру/генераторы, а нам нужен минимальный `ModuleRegistry` с `depends_on` и Filament-плагинами.

## Addendum 2026-10-07 (Phase 2 implementation)
- Public layer is named `<Module>.Public` in the generated `deptrac.yaml` (`php artisan module:boundaries`, CI fails if out of sync).
- Accepted exception: Domain enums and models may implement Filament *presentation contracts* only (`HasLabel`, `HasColor`, `HasIcon`, `HasDescription`, `FilamentUser`). No other Filament/HTTP dependency in Domain (Pest arch test).
- Modules flagged `"core": true` (Core, Identity) cannot be disabled; `ModuleRegistry` throws.
