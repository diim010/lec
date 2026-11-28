# Вебхуки

**Система → Вебхуки** (`/admin/webhook-endpoints`, модуль Core). Исходящие вебхуки доставляют доменные события вашей системе по HTTP с подписью, ретраями и журналом доставок.

## Как это работает

1. Доменное событие (`DomainEvent`, имя `<module>.<aggregate>.<verb>`, например `sales.order.placed`) записывается в **transactional outbox** (`core_outbox_messages`) в той же транзакции, что и изменение данных ([ADR-0007](../adr/0007-domain-events-and-transactional-outbox.md)).
2. `RelayOutbox` рассылает события внутренним слушателям и подписанным вебхукам (гарантия **at-least-once**; дубликаты возможны — используйте `Webhook-Id`/`message_id` для дедупликации).
3. Событие отправляется только если у события есть публичный `webhookAlias`, и ваша подписка включает это событие.

Список событий и схем: `GET /api/v1/admin/system/events`. Отправка **ping** для проверки endpoint.

## Настройка endpoint

| Поле | Описание |
|---|---|
| URL | HTTPS-адрес приёмника; проверяется защита от SSRF (`OutboundUrlGuard`), редиректы не следуются, DNS закрепляется |
| События | какие события слать |
| Secret | секрет для подписи; **возвращается один раз** при создании; можно **ротировать** (`rotate-secret`) |
| Активность | выключенный endpoint не получает доставки |

Рекомендация: отдельный endpoint на интеграцию, свой секрет.

## Формат запроса

`POST` JSON, `Content-Type: application/json`, `User-Agent: <APP_NAME> Webhooks`, таймаут 10 с.

Заголовки:

| Заголовок | Значение |
|---|---|
| `Webhook-Id` | `message_id` (ULID) — для идемпотентной обработки |
| `Webhook-Event` | имя события/алиас |
| `Webhook-Signature` | `t=<unix>,v1=<hex hmac-sha256(secret, "<t>.<body>")>` |

### Проверка подписи

```php
$t = ...; // из t=
$expected = 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$rawBody, $secret);
hash_equals($expected, $header);
// отклонять |time() - $t| > 300 сек (защита от replay)
```

Тело — **сырые байты** запроса; считать HMAC по ним до JSON-декодирования.

## Доставки

**Система → Вебхуки → Доставки**: статус доставки, попытки, код ответа, тело ответа (обрезается), длительность, время следующей попытки.

| Статус | Смысл |
|---|---|
| `pending` / `sending` | в очереди / отправляется |
| `succeeded` | принято (2xx) |
| `failed` | ошибка, будет повтор |
| `dead` | исчерпаны попытки |

- **Ретраи с экспоненциальной задержкой**: до **6** попыток; паузы 60 с, 300 с, 1800 с, 7200 с, 43200 с.
- **Ручной повтор** неудачной доставки (`retry`, `POST /api/v1/admin/system/webhook-deliveries/{id}/retry`).
- Ваш endpoint должен отвечать **2xx** быстро (≤10 с); не-2xx или таймаут = ошибка.
- Если endpoint **20** раз подряд завершается неудачей — он **автоматически отключается** (`is_active=false`, причина записывается); включите вручную.

## Права

`core.webhooks.view/create/update/delete` по схеме `<module>.<resource>.<action>`.

API: `/api/v1/admin/system/webhooks*`, `/api/v1/admin/system/webhook-deliveries/{id}/retry`, `/api/v1/admin/system/events` — см. [docs/architecture/api.md](../architecture/api.md).
