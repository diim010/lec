# 0007. Доменные события и transactional outbox (подписчики модулей и webhooks)

- Статус: Accepted
- Дата: 2026-10-07
- Связано: 0001, 0002

## Контекст
`OrderPlaced` должен гарантированно привести к резерву (Inventory), счёту/кредитному холду (Finance), начислению баллов (Marketing) и webhook `order.placed`. Обычный `event()` после commit теряет событие при падении процесса между commit и постановкой в очередь; `event()` внутри транзакции — публикует то, что может откатиться. Кроме того, Inventory/Finance/Marketing не должны импортировать классы Sales, если граф зависимостей направлен иначе (0001).

## Решение
1. **Два вида событий**:
   - *Внутримодульные доменные события* — PHP-классы в `Domain/Events`, диспатчатся `AggregateRoot::releaseEvents()` после commit (`ShouldDispatchAfterCommit`), подписчики — только внутри того же модуля или модули, зависящие от источника.
   - *Интеграционные события* (всё, что потребляют другие модули или внешний мир) — реализуют `Modules\Core\Domain\Events\IntegrationEvent`, записываются в `core_outbox_messages` **в той же транзакции**, что и изменение агрегата.
2. **Конверт сообщения** (JSON, неизменяемый, версионируемый):
   ```json
   {
     "id": "01J9...ULID", "name": "sales.order.placed", "version": 1,
     "occurred_at": "2026-10-07T10:00:00.000000Z",
     "aggregate": {"type": "sales.order", "id": 123, "ulid": "01J9...", "version": 1},
     "correlation_id": "req-…", "causation_id": "01J9…|null",
     "actor": {"type": "user|customer|system|api_token", "id": 7},
     "data": { … схема события, см. module-contracts.md … }
   }
   ```
   Имя: `<module>.<aggregate>.<past_tense_verb>`. Ломающее изменение `data` → новая `version`, старая публикуется параллельно до окончания deprecation (2 минорных релиза).
3. **Relay**: `core:outbox:relay` (Horizon-процесс-демон, + `after commit` «пинок» для низкой задержки) выбирает `SELECT … WHERE published_at IS NULL AND available_at <= now() ORDER BY id LIMIT 100 FOR UPDATE SKIP LOCKED`, для каждого сообщения ставит по одной job на подписчика (`DeliverToConsumer`) и на каждый активный webhook-endpoint (`DeliverWebhook`), затем `published_at = now()`. Очереди: `events` (внутренние), `webhooks`.
4. **Подписка по имени, не по классу**: потребитель объявляет `#[ConsumesEvent('sales.order.placed', version: 1)]` на классе `Application/Listeners/*` и разбирает `data` в собственный DTO. Так Inventory реагирует на заказ, не импортируя `Modules\Sales\*` (deptrac остаётся ацикличным). Реестр подписчиков строится `ModuleRegistry` только по включённым модулям.
5. **Идемпотентность потребителей** (at-least-once): `core_inbox (consumer, message_id)` PK — вставка в той же транзакции, что и эффект; конфликт ⇒ сообщение уже обработано, выходим. Дополнительно — естественные уникальные ключи (`inv_reservations (source_type, source_line_id, stock_item_id)`, `mkt_loyalty_transactions (account_id, type, source_type, source_id)`).
6. **Порядок**: глобальный порядок не гарантируется. Envelope несёт `aggregate.version`; потребитель, зависящий от модуля-источника, перед эффектом перечитывает текущее состояние через его контракт (Finance/Marketing — `OrderReader::status()`); если потребитель не зависит от источника (Inventory ← Sales), гонку закрывает источник: Sales освобождает резерв синхронно при отмене и повторно — при получении `inventory.reservation.created` для уже отменённого заказа.
7. **Ретраи и DLQ**: job — `tries = 8`, backoff `10s, 30s, 2m, 10m, 30m, 1h, 3h, 6h`; после исчерпания — `failed_jobs` + Filament-уведомление + метрика `outbox_consumer_failed_total`. Для webhooks — `core_webhook_deliveries.status = dead`, ручной «Повторить» в панели.
8. **Webhooks**: публичное имя — алиас (`order.placed`, `stock.low`, `quote.accepted` …, см. module-contracts.md), подпись `X-Webhook-Signature: t=<unix>,v1=<hex HMAC-SHA256(secret, t + "." + body)>`, заголовки `X-Webhook-Id` (= message id, для дедупликации у получателя), `X-Webhook-Event`. Тайм-аут 10 с, 2xx = успех, 410 = автоотключение endpoint. Payload без внутренних `*_id` (только ulid). Endpoint отключается после 50 подряд неудач.
9. **Очистка**: опубликованные outbox-сообщения хранятся 30 дней (`core:outbox:prune`), inbox — 30 дней, доставки webhooks — 90 дней.
10. **Наблюдаемость**: метрики lag (`now() − min(occurred_at) where published_at is null`), алерт при lag > 60 с; `correlation_id` пробрасывается из `X-Request-Id` в логи всех потребителей.

## Последствия
+ Гарантированная доставка (at-least-once), отсутствие «фантомных» событий при откате.
+ Модули развязаны по направлению зависимостей.
− Eventual consistency: резерв появляется через секунды после заказа → синхронная проверка доступности при оформлении (`StockAvailability`) и обработка `inventory.reservation.failed` (0010, module-contracts.md).
− Дополнительная таблица под нагрузкой записи; индекс partial `WHERE published_at IS NULL` держит её дешёвой.

## Альтернативы
- *Laravel queued listeners с `afterCommit`* — отклонено: окно потери между commit и push в Redis.
- *Внешний брокер (Kafka/RabbitMQ)* — избыточно для монолита; outbox позволяет добавить брокер позже как ещё одного «подписчика» relay.
- *Event sourcing* — отклонено: сложность без бизнес-потребности (журнал движений Inventory — единственная проекция, реализуется append-only таблицей).

## Addendum 2026-10-07 (Phase 2 implementation)
- Phase 2 delivers: `Outbox::record()` (refuses to run outside a transaction), `RelayOutbox` (SKIP LOCKED, per-message savepoint, back-off, parks after 10 attempts), webhook fan-out by `webhookAlias()`, `DeliverWebhook` (atomic claim, SSRF guard + IP pinning, no redirects, back-off 1m/5m/30m/2h/12h, dead after 6, endpoint disabled after 20 consecutive failures), retry sweeper every 5 min.
- Signature header: `Webhook-Signature: t=<unix>,v1=<hex hmac-sha256(secret, "t.body")>`, plus `Webhook-Id`, `Webhook-Event`.
- **Deferred to Phase 3** (first cross-module flow, OrderPlaced): named, inbox-deduplicated consumers using `core_inbox`. Until then in-process listeners run after commit via Laravel events and must be idempotent.

## Addendum 2026-11-28 (P0, Marketing / SocialPromotion / Analytics)

- §4 выше описывает целевой API `#[ConsumesEvent]` + `EventConsumer::handle(Envelope)`, но **в коде его нет**. Реализованный рабочий паттерн: константы `CONSUMER`/`EVENT` в классе `Application/Listeners/*`, метод `consume(string $messageId, array $data): void`, wildcard `Event::listen('Modules\*\Domain\Events\*')` и `insertOrIgnore` в `core_inbox` **в той же транзакции**, что и эффект (образец — `Inventory\Application\Listeners\ReserveStockForOrder`).
- Все новые модули следуют **реальному** паттерну (константы + `consume()`), пока §4 не будет приведён к коду отдельной правкой. Имя `consumer` стабильно; версию события в него не включаем — версия живёт в envelope и реестре `(name, version)`.
- §9 (ретеншн outbox 30 дней) недостаточно для перестроения аналитики: `Analytics` пишет `analytics_event_log` атомарно с записью в `core_inbox` и хранит его 12–24 месяца ([ADR-0012](0012-analytics-read-models-and-publication-gate.md)).
