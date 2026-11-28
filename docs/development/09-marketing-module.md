# Модуль Marketing: движок промо, сегменты, кампании

Пользовательская сторона — [../users/13-marketing.md](../users/13-marketing.md). Архитектурные решения — [ADR-0011](../adr/0011-canonical-promotion-calculation.md), [roadmap](../spec/roadmap-marketing-social-analytics.md). Ниже — фактическое состояние кода на 2026-11-28.

## Карта модуля

`modules/Marketing/module.json`: `Core`, `Localization`, `Customer`, `Catalog` (Sales **не** в зависимостях — модуля ещё нет). Все 12 модулей включаются по конфигу (`MODULES_ENABLED`/`MODULES_DISABLED`).

| Слой | Файлы |
|---|---|
| Домен | `Domain/Models/{Promotion,Segment,SegmentMember,Campaign}.php`, `Domain/Enums/{PromotionStatus,PromotionMatchMode,PromotionActionType}.php`, `Domain/Services/PromotionConditionEvaluator.php`, `Domain/Contracts/SegmentMembership.php`, `Domain/Policies/*` |
| Приложение | `Application/Actions/EvaluatePromotions.php`, `Application/Data/{CartSnapshotData,CartLineData,AdjustmentData,PromotionEvaluationData}.php` |
| Инфраструктура | `Infrastructure/EloquentSegmentMembership.php` |
| Админка | `Filament/Resources/{Promotions,Segments,Campaigns}/*`, кластер `Core\Filament\Clusters\MarketingCluster` |
| Данные | `database/migrations/2026_11_28_000000_create_marketing_tables.php`, `database/seeders/MarketingSeeder.php`, фабрики |
| Тесты | `tests/Unit/PromotionConditionEvaluatorTest.php`, `tests/Feature/{EvaluatePromotions,SegmentMembership,MarketingPanel,MarketingPolicy,MarketingSecurity}Test.php` |

## Модель данных (фактическая миграция)

| Таблица | Назначение | Ключевые колонки |
|---|---|---|
| `mkt_promotions` | правила промо | `public_id ULID`, `code` UNIQUE(64), `name jsonb`, `status` (`scheduled|active|paused|expired`, CHECK), `priority smallint`, `match_mode` (`all|any`, CHECK), `conditions jsonb`, `actions jsonb`, `is_stackable`, `stop_further_rules`, `valid_from/valid_to`, soft deletes; индексы `(status, priority) WHERE deleted_at IS NULL` и GIN по `conditions` |
| `mkt_segments` | сегменты | `code` UNIQUE, `name jsonb`, `conditions jsonb`, `is_active`, soft deletes; GIN-индекс по `conditions` |
| `mkt_segment_members` | снимок состава сегмента | `segment_id` FK CASCADE, `customer_id bigint` **без FK** (ADR-0001), `joined_at`, UNIQUE `(segment_id, customer_id)` |
| `mkt_campaigns` | кампании | `code` UNIQUE, `name jsonb`, `channel varchar(32)` (по умолчанию `onsite`), `starts_at/ends_at`, `is_active`, soft deletes |
| `mkt_campaign_promotions` | связь campaign ↔ promotion | составной PK, FK CASCADE |

**Отличие от целевой модели** ([data-model.md](../architecture/data-model.md), раздел 13): нет `mkt_coupons`, `mkt_promotion_redemptions`, `mkt_loyalty_*`; нет полей `requires_coupon`, `usage_limit*`, `times_used`, `status` у кампаний. `conditions`/`actions` — плоские массивы объектов, а не дерево `all/any` (логика `all/any` живёт в `match_mode`).

## Расчёт промо

`EvaluatePromotions` (наследник `Modules\Core\Application\Action`) — единственная каноническая точка расчёта на данный момент.

```php
$result = EvaluatePromotions::make()->handle($cartSnapshot, dryRun: false);
// PromotionEvaluationData: adjustments[], appliedPromotionIds[], breakdown[], discountTotal: Money, isDryRun
```

Вход — только неизменяемый `CartSnapshotData` (ключ, `Money subtotal`, строки, `customerId`, `customerGroupId`, `channelId`, `segmentIds`, `couponCodes`, `attributes`, `isFirstOrder`). Eloquent внутри `Domain` не передаётся; модуль сам читает `Promotion::query()->active()` (TODO по ADR-0011: заменить на доменный сервис/репозиторий при появлении Sales).

### Детерминированный порядок

1. Берутся только акции `status=active` и попадающие в `valid_from/valid_to` (scope `active()`).
2. Сортировка: `priority ASC`, `id ASC` — результат не зависит от порядка вставки и покрыт тестом.
3. Для каждой акции `PromotionConditionEvaluator::matches($conditions, $matchMode, $cart)`.
4. Несовместимость: если уже применена акция с `is_stackable=false`, последующие акции пропускаются; несовместимая акция после совместимых тоже не применяется.
5. Каждое действие даёт `AdjustmentData` с `source='promotion'`, `promotionId` и `promotionCode`; итог — сумма `Money`.
6. `stop_further_rules=true` прерывает цикл после обработки этой акции (даже если действий не было).
7. `dryRun=true` только помечает результат; расчёт и разложение идентичны реальному.

### Действия

| `type` | Что читает | Ограничение |
|---|---|---|
| `percent_off` | `value` (строка процента) | процент от `subtotal`, `Money::percentage()` |
| `fixed_off` | `amounts[<currency>]` | если валюты корзины нет в `amounts`, действие пропускается |
| `free_shipping` | — | `amount = 0`, `freeShipping = true`; скидка деньгами не меняется |

### Условия

`PromotionConditionEvaluator`: fail closed. Пустой список → `true`; неизвестный `type` → `false`; `any` → хотя бы одно `true`; `all` → ни одного `false`.

Поддерживаемые типы: `cart_subtotal_min`, `cart_subtotal_max`, `customer_group_in`, `customer_type_in`, `accepts_marketing`, `channel_in`, `segment_in`, `product_in`, `category_in`, `coupon_required`, `first_order`, `date_window`.

```json
{"type":"customer_group_in","value":[2]}
```

> Форма Filament использует `TextInput` для `value`, поэтому списковые условия и `fixed_off` (объект `amounts`) через UI пока сохраняются как строки и движком не распознаются. Тесты и сидер используют корректные массивы. При доработке формы — заменить поле на JSON-редактор/Select с multiple и добавить cast/валидацию.

## Сегменты

`EloquentSegmentMembership implements SegmentMembership` — публичный контракт модуля (`segmentsOf(int $customerId): array<int>`).

- Читает клиента через `Customer\Domain\Contracts\CustomerDirectory::find()` (без импорта чужих Eloquent-моделей).
- Строит минимальный `CartSnapshotData` с `customer_type` и `accepts_marketing` из `CustomerData`.
- Берёт **активные** сегменты и прогоняет их условия через тот же `PromotionConditionEvaluator` в режиме `all`; возвращает `modelKeys()`.
- Неизвестный клиент → `[]`; сегменты без совпадений → `[]`.

`segmentsOf()` возвращает внутренние `int` (контракт уже объявлен так); при использовании вне модуля помните про ADR-0002 (наружу — ULID).

## Права и админка

`MarketingServiceProvider::permissions()`:

- `marketing.promotions.*` + `activate`;
- `marketing.coupons.*` + `issue` (пока без реализации);
- `marketing.segments.*`;
- `marketing.campaigns.*`;
- `marketing.loyalty.*` + `adjust` (пока без реализации).

Привязки: `Gate::policy(Promotion|Segment|Campaign → ResourcePolicy с prefix)`. `php artisan permissions:sync` после изменений.

Ресурсы Filament: `ManageRecords` + `CreateAction` в модалке; `code` недоступен на редактировании; `TranslatableTabs` для `name`; `Repeater` для условий/действий; таблицы с поиском, `members_count` у сегментов. Кластер `MarketingCluster` в группе `Commerce`; пустой кластер скрывается через `canAccessClusteredComponents()`. Переводы — `marketing::{campaigns,promotions,segments,enums}` (ru/en).

## Тесты

```bash
php artisan test --compact modules/Marketing/tests
```

Последний прогон: **44 passed, 164 assertions**. Покрытие: пустые/неактивные акции, процент, детерминированный порядок, `stop_further_rules`, несовместимость, валюты `fixed_off`, free shipping, dry-run, период действия; fail closed и все типы условий; membership через мок `CustomerDirectory`; рендер экранов, создание/валидация/дубликаты, видимость записей в таблицах; карта прав/abilities и супер-роль; SQLi/XSS/mass-assignment и вредоносные правила. `forceDelete` для супер-администратора запрещён (модели мягко удаляются).

## Известные расхождения с планом (важно при продолжении работ)

| План / ADR | Факт |
|---|---|
| ADR-0011: `PromotionEngine` — доменный сервис; канонический вызов через `Sales\CartAdjuster` | Реализован `Application\Actions\EvaluatePromotions`; Sales и `CartAdjuster` отсутствуют. Не регистрировать второй adjuster без модуля Sales. |
| ADR-0011: `marketing.promotion.redeemed` в транзакции списания | Событий и redemptions нет. |
| MKT-002/005: купоны, лимиты, лояльность | Только объявленные permissions; таблиц и API нет. |
| MKT-015: UI dry-run | Флаг `dryRun` есть в Action, кнопки в Filament нет. |
| MKT-001: категории с предками | `category_in` проверяет только прямые `categoryIds` строки корзины. |
| Catalog в `conditions` | Идентификаторы берутся из снимка; поиска по каталогу внутри движка нет. |
| [architecture/api.md](../architecture/api.md) раздел Marketing | Целевой каталог; `routes/api.php` модуля пуст. |

При реализации следующих фаз обновляйте эту таблицу и [../development/10-module-status.md](10-module-status.md), не переписывая принятые ADR (изменение — только новым ADR со статусом `Supersedes 00NN`).
