# Состояние модулей (фактическое)

Источник истины — `modules/*/module.json`, `php artisan module:list`, `php artisan route:list --except-vendor` и код. Планы и целевые спецификации ([roadmap](../spec/roadmap-marketing-social-analytics.md), [architecture/api.md](../architecture/api.md), [data-model.md](../architecture/data-model.md)) могут описывать будущее состояние; этот документ фиксирует **что есть сейчас** (проверено 2026-11-28).

## Включённые модули

| # | Модуль | Версия | Зависимости | Состояние | Экраны / API |
|---|---|---|---|---|---|
| 1 | **Core** | 0.1.0 | — | Реализован, всегда загружается | Дашборд, `admin/system/*`, webhooks, events, activity, custom fields, общие компоненты и кластеры |
| 2 | **Tenancy** | 0.1.0 | Core | Реализован (реестр, **не** мультитенантность данных) | `admin/tenants`, `admin/distributors`; REST API нет |
| 3 | **Analytics** | 0.1.0 | Core, Tenancy | **Каркас**: provider + permissions, без таблиц/кода | Нет ([ADR-0012](../adr/0012-analytics-read-models-and-publication-gate.md)) |
| 4 | **Localization** | 0.1.0 | Core | Реализован | `admin/settings/*`, API locale/currency/country/unit/channel/rate |
| 5 | **Tax** | 0.1.0 | Core, Localization | Реализован | Налоговые зоны/классы/ставки/правила, API `admin/tax/*` |
| 6 | **Catalog** | 0.1.0 | Core, Localization, Tax | Реализован | Кластер `admin/catalog`, store/admin API |
| 7 | **Customer** | 0.1.0 | Core, Localization | Реализован | Кластер `admin/customers`, API `admin/customers*`, `admin/customer-groups*` |
| 8 | **Identity** | 0.1.0 | Core | Реализован, `core: true` | Пользователи, роли, права, токены |
| 9 | **Inventory** | 0.1.0 | Core, Localization, Catalog | Реализован | Кластер `admin/warehouse`, API складов/остатков/движений |
| 10 | **Marketing** | 0.1.0 | Core, Localization, Customer, Catalog | **Частично (P0/P1)**: промо/сегменты/кампании, сидер, Filament, 44 теста; купонов/лояльности/API нет | `admin/marketing/{promotions,segments,campaigns}` ([09-marketing-module.md](09-marketing-module.md)) |
| 11 | **Pricing** | 0.1.0 | Core, Localization, Tax, Catalog, Customer | Реализован | Прайс-листы/правила, API `admin/price-lists*`, `store/prices`, `admin/pricing/resolve` |
| 12 | **SocialPromotion** | 0.1.0 | Core, Localization, Customer, Catalog, Tenancy | **Каркас**: provider + permissions, namespace `social`, без таблиц/кода | Нет ([ADR-0012](../adr/0012-analytics-read-models-and-publication-gate.md)) |

Зарезервированы в composer PSR-4, **каталогов кода нет**: **Sales**, **Finance**, **B2B**, **Procurement**. Это главный блокировщик для promo→cart ([ADR-0011](../adr/0011-canonical-promotion-calculation.md)), заказов, счетов, B2B-согласований и закупок.

## Как проверять

```bash
php artisan module:list                          # модули, версии, enabled, зависимости
php artisan route:list --except-vendor           # фактические admin-экраны
php artisan route:list --path=api/v1             # фактические REST-эндпоинты
php artisan module:boundaries                    # перегенерировать deptrac.yaml
grep -n 'psr-4' -A 40 composer.json              # зарезервированные неймспейсы
```

`MODULES_ENABLED=*` включает все модули. Список `MODULES_ENABLED=...` или `MODULES_DISABLED=...` выключает ненужные; зависимости и core-модули подтягиваются автоматически. Отключённый модуль не регистрирует провайдер, миграции, маршруты и экраны. `deptrac.yaml` генерируется из `depends_on`; публичный слой модуля — `Domain/{Contracts,Events,Enums,ValueObjects,Exceptions}` и `Application/Data`.

## Roadmap в терминах состояния

| Фаза | Что уже есть | Что осталось |
|---|---|---|
| P0 — контракты и скелеты | ADR-0011/0012, каркасы Marketing/Analytics/SocialPromotion, права, `module:boundaries` | — |
| P1 — домен маркетинга | Движок `EvaluatePromotions`, сегменты, кампании, Filament, демо-сидер, тесты | Интеграция с корзиной (Sales), UI dry-run, валидация JSON-условий в форме |
| P2 — промо в корзине | — | `Sales\CartAdjuster`, купоны/лимиты, лояльность, consumer'ы `sales.order.*`, API |
| P3 — аналитика | Каркас Analytics | Ingestion событий, read-модели, метрики, rebuild, API, Filament |
| P4 — соцпродвижение | Каркас SocialPromotion | Каналы, контент, human gate, fake-провайдеры, webhook-подтверждение, ссылки `/s/{slug}` |

P3/P4 — **условные**: включаются только при отдельном бизнес-кейсе (реальные заказы, владелец spend, согласия). Подробности — [roadmap](../spec/roadmap-marketing-social-analytics.md).

## Правило обновления

При добавлении модуля/экрана/эндпоинта обновите: этот файл, [03-module-system.md](03-module-system.md) (если меняется перечень), [docs/README.md](../README.md) и файл документации пользователя/разработчика. Если меняется архитектурное решение — новый ADR, а не правка принятого.
