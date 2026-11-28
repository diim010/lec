# Roadmap: маркетинг, продвижение в соцсетях и аналитика

> Статус: **черновик для согласования** · v0.3 · 2026-11-28
> Прогресс: **P0 выполнен**, **P1 частично выполнен** (2026-11-28) — ADR-0011/0012 приняты, модули Marketing / SocialPromotion / Analytics зарегистрированы, `permissions:sync` и `module:boundaries` зелёные; в Marketing есть движок промо, сегменты, кампании, Filament и 44 теста (включая права и безопасность). Далее — завершение P1 (интеграция с корзиной Sales, UI dry-run) и P2.
> Документ — план, а не описание сделанного. Код, конфигурация и зависимости этим файлом не меняются.
> Источники: [backlog.md](backlog.md) (MKT-001…006), [traceability.md](traceability.md), [personas.md](personas.md) (P4), [ux/admin-ia.md](../ux/admin-ia.md), [architecture/module-contracts.md](../architecture/module-contracts.md), [architecture/data-model.md](../architecture/data-model.md), ADR [0001](../adr/0001-modular-monolith-and-module-boundaries.md), [0007](../adr/0007-domain-events-and-transactional-outbox.md), [0009](../adr/0009-commerce-context-object.md), [0010](../adr/0010-extension-points-and-dependency-inversion.md), [ARCHITECTURE.md](../../ARCHITECTURE.md), [development/03-module-system.md](../development/03-module-system.md), [qa/phase-3-gate.md](../qa/phase-3-gate.md), `PRODUCT.md` делерской витрины.

---

## 0. Контекст и проверка предложенного объёма

### 0.1 Что реально есть

| Состояние | Модули | Следствие |
|---|---|---|
| Реализованы | Core, Identity, Localization, Tax, Customer, Catalog, Pricing, Inventory, **Tenancy** | Опора для новых модулей |
| Реализовано частично (2026-11-28) | **Marketing**: движок `EvaluatePromotions`, сегменты, кампании, Filament, демо-сидер, 44 теста (права/безопасность включены); REST API/купоны/лояльность — нет | P1 близок к завершению; P2 блокируется модулем Sales. См. [../development/09-marketing-module.md](../development/09-marketing-module.md) |
| Каркас (2026-11-28) | **Analytics**, **SocialPromotion**: `module.json`, provider, permissions; таблиц/экранов/API нет | P3/P4 не начаты; решения зафиксированы в ADR-0012 |
| PSR-4 зарезервирован, каталогов нет | Sales, Finance, B2B, Procurement | Marketing не может быть сдан до появления Sales; правка composer уже согласована для Analytics/SocialPromotion/Marketing |

`Sales\CartAdjuster`, `Sales\OrderReader`, `CartSnapshot` и события `sales.order.*` — единственный легальный способ применить промо и баллы и измерить результат. `Sales` ещё не реализован → фазы 1–2 имеют внешний prerequisite (X-000).

QA gate Phase 3 зафиксировал 6 High: F1 (Filament bulk-actions без авторизации), F2/F3 (утечки в публичном store API), F5 (email в outbox/webhook и неполная анонимизация). Купоны и публичные ссылки усиливают эти же поверхности — X-002 и X-005 являются входными гейтами, а не «потом».

### 0.2 Две скорости roadmap

В утверждённом Плане есть только промо/купоны/лояльность (MKT-001…006). Атрибуции, ROMI, LTV/CAC, когорты и соцпаблишинг в бэклоге **отсутствуют**. Строить их как обязательный MVP — значит считать метрики по несуществующим заказам и несуществующему spend.

- **Critical path (P0–P2):** промо, сегменты, купоны, лояльность + узкий отчёт по использованию. Закрывает E2E §8 («корзина + купон», «начисление баллов»).
- **Conditional track (P3–P5):** аналитика и соцпродвижение включаются **только после** отдельного бизнес-кейса: (1) 3 месяца реальных заказов, (2) известен владелец и источник spend, (3) получено согласие на обработку данных.

Допущения, которые нужно сломать до проектирования:

| # | Допущение | Почему опасно | Владелец |
|---|---|---|---|
| A1 | Промо запускает центральная команда | В `PRODUCT.md` дилер владеет витриной, брендом и ценами; ответ меняет tenant-измерение и то, чей spend считаем | Product |
| A2 | «Данные о заказах уже есть» | Sales/B2B/Finance не построены; KPI `orders / ltv / last order` в панели — заглушки | Backend owner |
| A3 | «Соцсети дадут продажи» | Нет каналов, нет spend, нет утверждённых кейсов и фото кампаний | Product/Marketing |

**ROMI не равен «выручке с промо».** Без контрольной группы и данных о расходах это отчётность, а не оценка эффективности; мультитач-атрибуция и A/B — отдельная фаза после накопления данных.

---

## 1. Цели и метрики

North Star: **доля заказов с управляемого маркетингового/социального канала при измеримой окупаемости промо**.

| Метрика | Формула / источник | Целевое значение | Готовность |
|---|---|---|---|
| Предсказуемость скидки | `marketing.promotion.redeemed` + разбор корзины; расхождение ожидаемой и применённой скидки | 0 расхождений | после P1 |
| Лимит купона | `mkt_coupon_redemptions`, уникальный индекс | 0 превышений | после P2 |
| Discount rate | `discount_total_base / revenue_base` (снимок курса!) | отчёт, без цели | после P2 |
| Redemption rate | использований / выпущено | отчёт | после P2 |
| CTR | `social.click` / показы | ≥ 2% за 30 дней | после P4 |
| Доля заказов с источником | `attribution_source` в `anl_order_fact` | ≥ 90% | после P4 |
| ROMI | (attr. gross profit − spend) / spend | ≥ 0 в MVP | **не готово**: нет spend |
| LTV / CAC | net revenue / маркетинговый spend | ≥ 3:1 (бенчмарк) | **не готово**: нет FIN и spend |
| Retention | доля клиентов с 2+ заказами за 90 дней | рост кв/кв | **не готово**: KPI — заглушки |
| Приватность | 0 PII в `analytics_*` / `social_*` ответах | 0 | P3 |

Все суммы — через `Money` (ADR-0003) и `exchange_rate_snapshot` (ADR-0004); агрегация только по `base_amount_minor`.

---

## 2. Архитектурные решения

### 2.1 Модули и границы

| Модуль | Префикс таблиц | `depends_on` | Обоснование |
|---|---|---|---|
| `Marketing` | `mkt_` | Core, Localization, Customer, Catalog (факт); **Sales** — цель P2 | реализует `Sales\CartAdjuster`; `Catalog` — условия по категориям с предками; `Customer` — сегменты и согласие. Pricing **не нужен**: промо корзины — не шаг цены |
| `SocialPromotion` | `social_` | Core, Localization, Customer, Catalog, Tenancy | контент из Catalog, согласие из Customer, локаль/валюта из Localization, субдомен из Tenancy. **Не зависит от Marketing и Sales** — интеграция через объявленные SocialPromotion extension-контракты и события |
| `Analytics` | `analytics_` | Core, Tenancy (факт); ADR-0012 | только `CommerceContext`, `Money`, `OutboxPublisher`, конверт события; tenant-измерение приходит как скаляр в payload. Запрещено `depends_on` на продюсеров: это вытягивает модули и ломает `MODULES_DISABLED` |

`depends_on` означает «импортирую публичный API и вытягиваю модуль», а не «читаю события». Чтение событий — по имени через `core_inbox`, без зависимостей. Граф ацикличен; все три модуля — листья/промежуточные узлы без обратных рёбер.

Регистрация: `make:module`, явные PSR-4 записи в `composer.json` (`autoload` + `autoload-dev`), `module:boundaries`, `permissions:sync`, ADR-0001 и `ARCHITECTURE.md`. Права задаём явно (`social.*`, `analytics.*`), а не из `strtolower('SocialPromotion')`; `translationNamespace()` переопределяем на `social`.

### 2.2 Публичные контракты

| Владелец | Контракт | Назначение |
|---|---|---|
| Marketing | `CouponValidator`, `LoyaltyService`, `SegmentMembership` | уже описаны в `module-contracts.md` |
| SocialPromotion | `CampaignDirectory`, `AttributionResolver`, `PostPublisher` (port, rebind на провайдер) | контент и публикация |
| SocialPromotion | `SocialCampaignTargetProvider` (тег `social.campaign.targets`) | реализует Marketing; без Marketing точка пуста |
| Analytics | `MetricsQuery::get()/series()`, `MetricDefinitionProvider` (тег `analytics.metric.definitions`) | read-only доступ только к своим роллапам; метрики объявляют владельцы |

Новые DTO кладём в `Application/Data/` — так требуют код, deptrac и `03-module-system.md` (в `module-contracts.md` написано `Application/DTO` — расхождение фиксируем в X-008).

### 2.3 События и подписчики

Фактический рабочий паттерн в репозитории — `CONSUMER`/`EVENT` константы, `consume($messageId, array $data)` и `insertOrIgnore` в `core_inbox` **в той же транзакции**, что и эффект (образец: `Inventory\Application\Listeners\ReserveStockForOrder`). ADR-0007 описывает `#[ConsumesEvent]`/`EventConsumer`, но в коде их нет — новые модули следуют коду, расхождение устраняется задачей X-008.

| consumer | События | Эффект |
|---|---|---|
| `marketing.on_order_placed/cancelled/completed` | `sales.order.*` | redemptions, счётчики купона, баллы `pending → available/reverted`; перед эффектом перечитать `OrderReader::status()` и сверить версию агрегата; publish `marketing.promotion.redeemed` |
| `marketing.on_cart_abandoned` | `sales.cart.abandoned` | освободить `CouponHold`, не списавать лимит |
| `marketing.on_payment_refunded` | `sales.payment.refunded`, `sales.order.awaiting_approval` → `cancelled` | revert скидки/баллов по уникальному ключу |
| `marketing.on_customer_anonymized` | `customer.customer.anonymized` | чистит сегменты, баллы и ПДн в payload (F5) |
| `social.on_catalog_*` | `catalog.product.published/archived`, `catalog.variant.deleted` | снять запланированные посты, пометить карточки недоступными |
| `social.on_consent_changed` | `customer.marketing_consent_changed` | остановить запланированные посты и выйти из аудиторий за SLA 24 ч |
| `social.conversion` | `sales.order.placed/completed` | конверсия по атрибуции → `social.conversion.attributed` |
| `analytics.*` | order/payment/finance/marketing/social/customer/catalog/pricing | воронка, деньги, промо, соцканалы, SCD-измерения |

 Правила: один consumer = одна строка в `core_inbox`; имена стабильны; подписки регистрируются только для включённых модулей; в payload — только ID и ULID, без email/телефона/IP.

### 2.4 Хранение и производительность

- append-only `analytics_event_log` (12–24 мес., `message_id`, `name`, `version`, `occurred_at`, aggregate id/type, payload без ПДн) — пишется **атомарно на ингесте**, до проекции; иначе событие теряется при падении consumer'а, а `core_outbox_messages` живёт 30 дней и full replay из него невозможен;
- `analytics_fact_*` immutable (grain: строка события/строка заказа, натуральный ключ `(message_id, line_no)`); коррекция — новая строка с `replaces_fact_id`, `source_message_id` и причиной, не `UPDATE`;
- `partition_month` материализуется отдельной колонкой; PK секционированной таблицы — `(message_id, partition_month)`, глобальный UNIQUE по одному `message_id` не обещается, дедупликация остаётся за `core_inbox(consumer, message_id)`;
- `aggregate_version`, `tenant_id` материализуются отдельными колонками; watermark по `(tenant_id, aggregate_type, aggregate_id)` отбрасывает версии ≤ уже обработанной; ordering по `occurred_at`/ULID запрещён;
- `analytics_rollup_daily` — ключ `(tenant_id, date_key, metric_code, dimension_type, dimension_key, currency)` + `base_value_minor bigint`/`count`, все колонки `NOT NULL` (сентинэлы `direct`/`unknown` вместо NULL); дельта-агрегация или сериализация по ключу, `SET base_value = EXCLUDED.base_value` недопустим; роллап пересчитывается по точному окну при коррекции; материализованные view — только для тяжёлых когорт ночью;
- партиционирование фактов по месяцу, `BRIN(occurred_at)`, btree по `(date_key, channel_id, metric_code)`; отдельная очередь `analytics`, SLO lag p95 < 60 с;
- в факте: `document_amount_minor + currency` и `base_amount_minor + exchange_rate_snapshot_id` **снимка документа** (не курс на дату возврата); суммы разных валют не складываются; политика округления фиксируется;
- SCD-2: as-of join по `occurred_at` к версии измерения, детерминированный tie-break по `message_id`; вместе с `customer_key` хранится и псевдоним;

### 2.5 Приватность

- `customer_key = vN:HMAC(app_secret, tenant_id, customer_id)`; псевдонимизация — extension point модуля Analytics (ADR-0010), не новая обязанность Core; dual-read при ротации ключа, чтобы не сломать когорты и SCD-2; `click_key` — HMAC, не открытый хэш IP;
- `customer.customer.registered` сейчас несёт email — сначала убрать ПДн из события (X-005), потом подписываться.
- Добавить событие `customer.marketing_consent_changed` (только ID, состояние, at); отзыв согласия — остановка запланированных постов и выход из сегментов за 24 ч (SLA + алерт).
- В `analytics_event_log` пишется **только whitelist полей конверта** с redaction до записи (иначе F5 станет постоянным на 12–24 мес.); для уже записанных ПДн — crypto-shredding по ключу клиента, append-only лог не правится.
- Retention: `social_click_sessions` 30 дней; `analytics_event_log` 12–24 мес.; роллапы бессрочно обезличены. Экспорт только агрегатов, под отдельным правом и с аудитом без значений ПДн.

### 2.6 Машины состояний

| Сущность | Переходы | Запрет |
|---|---|---|
| Promotion | `scheduled → active → paused → expired`; `paused → active` | `expired → active`, физическое удаление |
| Coupon | `active → exhausted/canceled/expired`; `exhausted → active` при revert | повтор после `canceled` |
| CouponHold (резерв в корзине) | `reserved → captured/released/expired`; TTL 30 мин, `sales.cart.abandoned` → `released` | списание без `captured` после истечения |
| LoyaltyPoints | `pending → available → redeemed → reverted`; `available → expired (TTL)` | начисление без `source_type/source_id` |
| SocialPost | `draft → approved → scheduled → publishing → published → archived`; `approved/scheduled → draft` при отзыве одобрения; `scheduled → cancelled`; только webhook-подтверждение снимает `publishing` | прямой `draft → published` без approver; retry при неопределённом исходе (таймаут/500 без подтверждения) — только после внешней проверки |
| SocialChannel | `draft → active → paused → disabled`; `paused → active` | публикация в `paused/disabled` |
| Проекция Analytics | `ingested → projected → stale → rebuilding → projected → corrected`; событие неопределённого порядка → `pending_recheck` с таймаутом и ретраем; дедупликация через `core_inbox` | тихая перезапись истории; выдача несвежей проекции без пометки |

Публикация в соцсеть необратима: по умолчанию **human approval gate** с причиной в activity log, авто-publish выключен.

### 2.7 Разрешённое расхождение в документах

`backlog.md` MKT-001 говорит «применяется шагом Pricing pipeline», а `module-contracts.md` и ADR-0010 — `Sales\CartAdjuster`. **Решение:** канонический расчёт промо корзины — `CartAdjuster`; `Pricing\PriceCalculationStage` для витрины переиспользует тот же `PromotionEngine` и помечает результат `source=promotion`, который `CartAdjuster` не применяет повторно. Фиксируем ADR (X-001) до кода.

### 2.8 Явные ограничения итерации

Не делаем: MKT-006 (Won't), брокеры/Kafka, новые composer-зависимости, правку ядра, FK между модулями, импорт чужих Eloquent-моделей (особенно в Analytics), мультитенантную изоляцию Tenancy, скрапинг соцсетей, ПДн в `analytics_*`/`social_*`, реальные ключи платформ в демо, рефакторинг соседних файлов «заодно».

---

## 3. Roadmap по фазам

| Фаза | Цель | Предпосылки | Definition of Done | Гейт |
|---|---|---|---|---|
| **P0** | Контракты и скелеты | X-000, X-001, X-007, одобрение PSR-4 | 3 manifest зарегистрированы; 2 ADR; `deptrac` 0; `permissions:sync`; расхождения §2.7/§7 сняты | Архитектурный review + CI |
| **P1** | Домен маркетинга на контрактных фикстурах | P0 | MKT-001, 003, 004, 011, 012; dry-run = расчёт корзины; `source=promotion` в разложении; **фиктивные адаптеры не попадают в production**; Filament cluster | Доменный review + Pest + browser |
| **P2** | Промо в корзине, купоны и лояльность | P0 + Sales + X-002/X-005 | MKT-002, 005…010, 013…017; `CouponHold` корректно освобождается; 100 параллельных checkout → ровно 1 списание; E2E §8 | Functional + pen-test + browser |
| **P3** | Аналитический фундамент | P0 + X-005/X-008 + демо-поток событий из P1/P2 (не «3 месяца заказов») | ANL-001…006, 009…012, 014, 015; rebuild расхождение < 0,01%; 0 PII; p95 < 500 мс | Functional + perf + security + browser |
| **P4** | Продвижение в соцсетях | P1 + P3 + OQ-1/OQ-2 | SOC-001…016; HMAC/replay; fake-провайдеры; human gate; kill-switch; подтверждение публикации | Functional + pen-test + browser |
| **P5** | Оптимизация и рост | P2 + P4 + P3 + 3 месяца данных | когорты, мультитач-атрибуция, spend-инжест, ROMI | E2E + perf + продуктовый review |

Порядок важен: нельзя начинать с «чистого» Marketing, пока его главный контракт живёт в несуществующем Sales; фиктивные адаптеры потом забывают удалить.

---

## 4. Список задач

Приоритеты: **M** Must, **S** Should, **C** Could, **W** Won't. Тесты: **U** unit, **F** feature, **A** API, **E** E2E, **Ar** arch/deptrac, **P** performance, **S** security. SP — story points.

### 4.1 Сквозные

| ID | Задача | П | Зависит | Критерии приёмки | Тесты | SP |
|---|---|---|---|---|---|---|
| X-000 | Зафиксировать контракты Sales до старта P1 | M | — | Сигнатуры `CartAdjuster`, `OrderReader`, `CartSnapshot`, `OrderPlaced` v1 согласованы; fallback при выключенном Sales | review | 2 |
| X-001 | ADR: промо = `Sales\CartAdjuster`, канонический расчёт один | M | X-000 | ADR принят; `backlog.md` MKT-001 обновлён; 0 двойных скидок | review | 2 |
| X-002 | Закрыть F1/F2/F3 из QA gate | M | — | bulk-actions авторизованы; store API не отдаёт приватные атрибуты и неактивные варианты/категории | F, S | 8 |
| X-003 | Создать `SocialPromotion`, `Analytics` через `make:module`, PSR-4, `module:boundaries` | M | одобрение | `module:list` показывает 11 модулей; deptrac 0; права заданы явно | Ar, F | 3 |
| X-004 | Обновить индексы docs и пользовательские разделы | M | X-003; проверка на каждом гейте P0–P4 | `docs/README.md`, `users/README.md`, `traceability.md` ссылаются на новые ID | browser | 3 |
| X-005 | Закрыть F5: утечка email в outbox и неполная анонимизация | M | — | ПДн нет в payload; `customer.anonymized` чистит outbox/webhook/сегменты/баллы; S-ревью 0 High | F, S | 8 |
| X-006 | Сохранить UTM/источник в контексте и снимке заказа | M | X-000 | `Core\ContextStep` (SocialPromotion) кладёт атрибуцию в `CommerceContext`, Sales пишет nullable `attribution` в заказ | A, review | 5 |
| X-007 | ADR: read-модели Analytics и human gate для необратимых действий | M | X-001 | ADR принят; список документированных таблиц по умолчанию пуст; авто-publish запрещён | review | 3 |
| X-008 | Снять расхождения документации с кодом | M | — | `Application/Data` vs `DTO`; `#[ConsumesEvent]` vs `CONSUMER`+`consume()`; `topNavigation()`; `mkt_campaigns.channel` без social | review | 5 |

### 4.2 Marketing

| ID | Задача | П | Зависит | Критерии приёмки | Тесты | SP |
|---|---|---|---|---|---|---|
| MKT-001 | Движок «условия → действия» | M | X-001, MKT-003, X-006 | Условия: сумма, товар/категория+предки, группа, сегмент, канал, период; действия: %/фикс, free shipping; priority, `stackable`, `stop_further_rules`; состояние по §2.6; разложение содержит `source=promotion` и не применяется повторно | U, F | 13 |
| MKT-002 | Купоны с лимитами и сроком, `CouponHold` | M | MKT-001, Sales | Код уникален; лимиты общий/на клиента; hold  `reserved → captured` с TTL 30 мин, `sales.cart.abandoned` → `released`; просроченный/исчерпанный → 422 Problem; списание атомарно | U, F, A, S | 8 |
| MKT-003 | Динамические сегменты + `SegmentMembership` | M | CUS-001, X-005 | Состав по условиям; `group_changed`/`anonymized` инвалидируют membership; согласие учитывается | U, F | 8 |
| MKT-004 | Кампании + отчёт по использованию | S | MKT-001, MKT-002 | Группировка по периоду/каналу; скидка в базовой валюте по снимку | F, A | 5 |
| MKT-005 | Лояльность: ледгер, `pending → available` | M | Sales (completed), X-001 | Идемпотентно по `(account_id,type,source_type,source_id)`; revert при отмене; баланс = проекция леджера | U, F | 13 |
| MKT-006 | A/B-тесты промо | W | — | Не в этой итерации | — | — |
| MKT-007 | `PromotionAdjuster implements Sales\CartAdjuster` | M | MKT-001, X-001, X-006 | Порядок по priority; `Adjustment` содержит `promotion_id` и `source=promotion`; 0 двойных скидок; гейт X-001 проверен | U, F, S | 8 |
| MKT-008 | `LoyaltyRedemptionAdjuster` | M | MKT-005 | Списание ≤ баланса; валюта из `CommerceContext`; двойное списание невозможно | U, F | 5 |
| MKT-009 | Consumers `sales.order.*` | M | MKT-002, MKT-005 | `core_inbox` + перечитка `OrderReader::status()`; placed/cancelled/completed идемпотентны | F, E | 8 |
| MKT-010 | `CouponValidator`, `LoyaltyService`, API и privileges | M | MKT-002, MKT-005 | Публичный контракт применения купона: payload, 409/422, Idempotency-Key, rate limit; admin-эндпоинты требуют abilities; токен без ability → 403 | A, S | 5 |
| MKT-011 | Скелет: manifest, `marketing.*` права, Filament cluster, en/ru | M | X-003 | Кластер в Commerce; пустой кластер скрыт; seeder | F, Ar | 5 |
| MKT-012 | Filament: Promotions / Coupons / Segments / Campaigns / Loyalty | M | MKT-001…005 | Policy везде; bulk authorized; bulk-actions из F1 не воспроизведены | F, browser | 8 |
| MKT-013 | Гонки счётчиков | M | MKT-002 | 100 параллельных checkout на купон с лимитом 1 → ровно 1 успех; row lock + unique index | F, S | 5 |
| MKT-014 | Seeder демо-данных | S | MKT-012 | `migrate:fresh --seed` воспроизводим | F | 3 |
| MKT-015 | Dry-run «Протестировать на корзине» | M | MKT-001, MKT-007 | Результат = расчёт корзины; конфликт правил показан `Callout` | F, browser | 5 |
| MKT-016 | Governance прав и согласия | M | X-005, MKT-003 | `marketing.promotions.activate`, `marketing.coupons.issue`, `marketing.loyalty.adjust`; 429 + `Retry-After`; аудит; алерт «dry-run ≠ реальный расчёт» | F, A, S | 5 |
| MKT-017 | Производитель `marketing.promotion.redeemed` и consumer'ы refund/cancel | M | MKT-009, X-000 | Событие publish в транзакции списания; `sales.payment.refunded` и `awaiting_approval → cancelled` дают revert по уникальному ключу; версия агрегата проверяется | F, E | 5 |

### 4.3 SocialPromotion

| ID | Задача | П | Зависит | Критерии приёмки | Тесты | SP |
|---|---|---|---|---|---|---|
| SOC-001 | Скелет, manifest, `social.*` права, `translationNamespace()='social'` | M | X-003 | Таблицы `social_*`; 0 нарушений deptrac; cluster в MarketingCluster (Core) | Ar, F | 3 |
| SOC-002 | Каналы и аккаунты платформ | M | SOC-001 | Секреты зашифрованы и не логируются; статусы по §2.6; ротация | F, S | 8 |
| SOC-003 | Контент из Catalog + CampaignDirectory | M | SOC-001, Catalog; Marketing через `social.campaign.targets` | Архивированный товар не попадает в пост; переводы; цена со снимком | U, F | 8 |
| SOC-004 | Публикация: очередь, `publishing/in_flight`, backoff, DLQ | M | SOC-002, SOC-003, SOC-015 | 100 повторных dispatch → 1 внешний вызов; состояние снимается только webhook-подтверждением; зависшие джобы детектируются; повторная валидация цены/статуса товара в момент публикации | F, E | 8 |
| SOC-005 | `PostPublisher` + fake-провайдеры (Telegram/VK как адаптеры) | M | SOC-002, SOC-015 | Контракт payload/успех/ошибка/таймаут/backoff; подмена биндинга; fake не делает сетевых вызовов; таймаут/429/500/redirect покрыты | U, F | 13 |
| SOC-006 | Webhook-приёмник и подтверждение публикации | M | SOC-002 | HMAC + timestamp/nonce → повтор 401; payload подтверждения снимает `publishing`, неопределённый исход не запускает retry; Problem Details; rate limit | A, S | 8 |
| SOC-007 | UTM-ссылки и `/s/{slug}` | M | SOC-003, X-006 | Ссылка содержит campaign/source/medium; только whitelist хостов; 404 на неизвестный slug | F, A, S | 8 |
| SOC-008 | События `social.post.published`, `social.click.recorded`, `social.conversion.attributed` | M | SOC-004, SOC-007 | Payload без ПДн; publish в той же транзакции | F | 5 |
| SOC-009 | Filament: Channels / Posts / Calendar / Clicks | M | SOC-001…004 | Policy; секреты не видны; `deferBadge()`; ru/en | F, browser | 8 |
| SOC-010 | Планировщик по таймзоне канала | S | SOC-004, SOC-015 | Отмена до публикации работает; после — недоступна | F, E | 5 |
| SOC-011 | Приватность и согласие | M | X-005, SOC-003 | `accepts_marketing` проверяется в домене; consumer `social.on_consent_changed` за 24 ч; `click_key` вместо IP; ретеншн 30 дней | F, S | 5 |
| SOC-012 hardening | SSRF, open redirect, утечка секретов, XSS | M | SOC-006, SOC-007 | Тесты на внутренние адреса, `javascript:`, `//evil`, `<script>`; 0 утечек | A, S | 8 |
| SOC-013 | Отчёт по охвату/CTR/конверсии | S | P3, SOC-008 | Виджет читает `analytics_rollup_daily`, не дёргает платформы | F, P, browser | 5 |
| SOC-014 | Seeder + fake platform demo | S | SOC-005 | Демо-канал и 3 поста; seeder зелёный | F | 3 |
| SOC-015 | Human approval gate и kill-switch | M | SOC-001 | Публикация только после одобрения с причиной в activity log; отзыв одобрения → `draft`; SLA распространения kill-switch и тест in-flight | F, E, S | 8 |
| SOC-016 | Observability соцпаблишинга | S | SOC-004, SOC-015 | Метрики: глубина DLQ, частота ошибок, время одобрения, активации kill-switch; алерты | F | 3 |

### 4.4 Analytics

| ID | Задача | П | Зависит | Критерии приёмки | Тесты | SP |
|---|---|---|---|---|---|---|
| ANL-001 | Ingestion по рабочему паттерну `CONSUMER`+`core_inbox` | M | X-008 | Дубль доставки → 0 эффекта; event_log пишется в одной транзакции с `core_inbox`; реестр `(name, version)` с алертом на новую версию; DLQ = `failed_jobs` + quarantine без ПДн; нет импортов продюсеров | F, Ar | 8 |
| ANL-002 | `analytics_event_log`, `analytics_fact_*`, `analytics_rollup_daily`, SCD-2 | M | ANL-001 | Grain и retention описаны; PK `(message_id, partition_month)`, `tenant_id`/`aggregate_version`/`dimension_type` NOT NULL; индексы; партиции; as-of join SCD-2 | F, P | 13 |
| ANL-003 | Consumers всех событий из §2.3 | M | ANL-002 | Натуральный ключ `(message_id, line_no)`; факты immutable; коррекция новой строкой с `replaces_fact_id`; роллап считается по точному окну; дельта-агрегация или сериализация | F | 13 |
| ANL-004 | `MetricsQuery` и реестр метрик | M | ANL-003 | revenue/AOV/conversion/romo/loyalty/social; `Money` и базовая валюта; каждая метрика имеет владельца | U, F | 8 |
| ANL-005 | Rebuild/реконсиляция | M | ANL-003 | rebuild в shadow-таблицу с полуоткрытым окном и swap, не пишет `core_inbox`; деньги и count сходятся **точно** (процент только для CTR-подобных); 100k < 60 с; checksum/watermark партиции; runbook и владелец `analytics.projection.stale` | F, P | 8 |
| ANL-006 | `AnalyticsCluster`: RevenueOverview / CampaignAttribution / DataQuality | M | ANL-004 | Виджеты скрыты без права; 1 grouped query на виджет; p95 < 500 мс; во время `rebuilding/stale` отдаётся помеченная несвежая проекция | F, browser | 8 |
| ANL-007 | Когорты и retention | S | ANL-003 | Когорты по неделе первого заказа; обезличенные клиенты корректно исключены | U, F | 8 |
| ANL-008 | Атрибуция last-click → multi-touch | S | SOC-008, X-006 | ≥ 90% заказов с источником; unknown → direct; пересчёт при повторном клике | U, F | 8 |
| ANL-009 | Admin API `/api/v1/admin/analytics/*` | M | ANL-004 | abilities `analytics.reports.view`; whitelist полей; cursor pagination; 429 | A, S | 8 |
| ANL-010 | Приватность и retention | M | ANL-002, X-005 | `vN:HMAC` с dual-read и tenant_id; whitelist/redaction конверта до записи; 0 PII; TTL; crypto-shredding; экспорт только агрегатов | F, S | 8 |
| ANL-011 | Производительность | M | ANL-005 | EXPLAIN-тесты на 100k фактов; роллапы, а не `SUM()` в request | P | 5 |
| ANL-012 | Безопасность API и Filament | M | ANL-009 | field allowlist; injection-тесты sort/filter; 404 для чужого tenant; 403 без права | A, S | 8 |
| ANL-013 | Seeder демо-фактов | S | ANL-005 | 30 дней воспроизводимых данных | F | 3 |
| ANL-014 | Out-of-order и корректировки | M | ANL-003 | watermark по `(tenant_id, aggregate_type, aggregate_id)`, версии ≤ watermark только в лог; `pending_recheck` с таймаутом/ретраем/алертом; late-window и правило restatement прошлых дат | F | 8 |
| ANL-015 | Observability и retention событий | S | ANL-001 | event→fact lag по `occurred_at`, свежесть по `date_key`, глубина inbox/DLQ, `analytics_event_gap`, `analytics_rebuild_drift`, no-data-алерт, алерт при приближении retention; `correlation_id` в логах; gap-detector «опубликовано, но нет в event_log» | F | 5 |

---

## 5. Трассируемость

| ID | Тесты | Ключевая проверка | Фаза |
|---|---|---|---|
| MKT-001/017 | U, F | приоритет и `stop_further_rules`, 0 двойных скидок, событие redemption | P1/P2 |
| MKT-002 | F, A, S | лимит купона не превышается | P2 |
| MKT-003 | U, F | сегмент после анонимизации | P1 |
| MKT-005 | F, E | идемпотентное начисление | P1/P2 |
| MKT-015 | F, browser | dry-run = корзина | P2 |
| SOC-006 | A, S | HMAC + replay → 401 | P4 |
| SOC-007 | F, A, S | нет SSRF/open redirect | P4 |
| SOC-015/016 | F, E, S | 100% публикаций с approver, алертинг DLQ | P4 |
| ANL-003 | F | `core_inbox` idempotency | P3 |
| ANL-009/012 | A, S | field allowlist, 404 cross-tenant | P3 |
| ANL-010 | F, S | 0 PII после анонимизации | P3 |

Полная матрица — в [traceability.md](traceability.md); новые ID переносятся туда задачей X-004 при старте фазы.

---

## 6. Гейты качества

1. **Статика:** `pint --dirty`, `module:boundaries`, `deptrac analyse` (0), `phpstan` (0 новых ошибок).
2. **Тесты:** `php artisan test --compact modules/<Module>` зелёный; на каждое изменённое решение — тест.
3. **Browser:** реальный прогон в `/admin` (создание → редактирование → фильтр → action), 0 консольных ошибок, скриншот.
4. **Pen-test:** для публичных поверхностей — authn/authz, BOLA/IDOR, SQLi в sort/filter, XSS, mass assignment, CSRF, SSRF/open redirect, HMAC/replay; 0 Critical/High.
5. **Документация:** en/ru, индексы, user-доки, ADR при новом решении.
6. **Данные:** миграция с `down()`, фабрики, seeder, `migrate:fresh --seed`, деньги через `Money`.

---

## 7. Откат и локализация сбоев

| Уровень | Действие | Время |
|---|---|---|
| Конфигурация | `MODULES_DISABLED=Marketing,SocialPromotion,Analytics` + `config:clear`: роуты → 404, навигации и consumer'ов нет | < 60 с |
| Очередь | Остановить consumer'ы модуля; outbox не теряется и догоняет после включения | < 30 с |
| Публикация Social | Kill-switch канала + `scheduled → cancelled`; опубликованное не откатывается молча | сразу |
| Данные | Не удалять ледгер/inbox/проекции «для чистоты»; откатываем поведение, не историю | < 5 мин |
| Баллы/купоны | Revert по уникальному ключу; баланс пересобирается из леджера | < 1 мин |
| Analytics | `analytics:rebuild` в shadow-таблицу из `analytics_event_log` с точным окном и swap; старые партиции не перезаписываются, источник — архив/снапшот роллапов | по объёму |

Проверка: `MODULES_DISABLED` для каждого модуля по отдельности и вместе → нет роутов/виджетов/badge, нет осиротевших сообщений (X-004/HRD).

---

## 8. Риски и открытые вопросы

| ID | Вопрос / риск | Блокирует | Дефолт до решения |
|---|---|---|---|
| OQ-1 | Какие соцплатформы в MVP? | SOC-005 | 2 fake-провайдера с реальным контрактом |
| OQ-2 | Кто approver публикации, допустим ли авто-publish? | SOC-015 | только назначенный approver, авто-publish выключен |
| OQ-3 | Где канонический расчёт промо? | MKT-007 | `CartAdjuster`; Pricing-стадия не применяет скидку повторно |
| OQ-4 | Сохраняет ли Sales атрибуцию в заказе? | ANL-008 | X-006: `ContextStep` + nullable `attribution` в событии |
| OQ-5 | Кто владеет бюджетом и данными spend — производитель или дилер? | ROMI/CAC | не считаем до ответа |
| OQ-6 | Валюта баллов и TTL? | MKT-005 | базовая валюта, `pointValue Money`, TTL 90 дней |
| OQ-7 | Разрешено ли Analytics читать чужие таблицы напрямую? | ANL-002 | по умолчанию ни одну; только события и свои проекции |
| OQ-8 | Видимость по `tenant_id` в Social/Analytics | SOC-002, ANL-006 | super-admin видит всё, остальные — свой тенант; BOLA-тест |
| OQ-9 | Хранить события Analytics 12–24 мес. при ретеншне outbox 30 дней? | ANL-015 | да, отдельный ретеншн |
| OQ-10 | Идентификатор лимита купона для гостя | MKT-002 | `customer_id` из `CustomerRegistrar::ensure()` |
| OQ-11 | Лимиты coupon/social/export API | MKT-016, SOC-012 | настраиваемые, консервативный дефолт, 429 + `Retry-After` |
| OQ-12 | Как быть с `mkt_campaigns.channel` (нет social)? | SOC-003 | **Решено в P0:** social-кампании хранятся отдельно в `social_*`, связь с `mkt_campaigns` по `campaign_id` без FK (ADR-0001 §7) |

Не-цели: SMS/email-рассылочный сервис, хранение карт (PCI), аналитика в реальном времени в MVP, персональный ретаргетинг без согласия, A/B-тесты в этой итерации.

---

## 9. Критерии готовности Roadmap

Все ID в §4 уникальны и связаны зависимостями; каждая фаза имеет DoD и гейт; у каждого модуля ацикличный `depends_on`; метрики имеют источник и целевое значение (или пометку «не готово»); открытые вопросы имеют владельца; индексы документации обновлены; документ открывается в браузере без битых ссылок.
