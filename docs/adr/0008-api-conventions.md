# 0008. Конвенции REST API

- Статус: Accepted
- Дата: 2026-10-07
- Связано: 0002, 0003, 0009; каталог эндпоинтов — `docs/architecture/api.md`

## Контекст
API используют storefront/мобильные клиенты (анонимно и от имени покупателя), B2B-порталы и интеграторы (ERP/1С/маркетплейсы) с токенами. Нужна единая, проверяемая контрактными тестами форма ответов, ошибок, пагинации и безопасные повторы запросов.

## Решение

### Пространства и версия
- `/api/v1/store/*` — публичный/клиентский контур: гостевые запросы (каталог, корзина по `X-Cart-Token`), токены покупателя/сотрудника компании (abilities `store.*`). Контекст (канал, валюта, локаль) обязателен.
- `/api/v1/admin/*` — администраторский/интеграционный контур: только токены сотрудников, abilities = права `module.resource.action` (`catalog.products.read`, `sales.orders.cancel`). Политики (Policies) общие с Filament.
- Версия в URL (`v1`); несовместимые изменения → `v2` с параллельной поддержкой `v1` ≥ 6 месяцев, заголовки `Deprecation`/`Sunset` (RFC 9745/8594).
- Каждый модуль регистрирует роуты в `ModuleContract::routes()` внутри групп `store`/`admin`; отключённый модуль = нет роутов.

### Ресурсы
- Тело: `{"data": {...}|[...], "meta": {...}, "links": {...}}`. Поле `id` = ULID (0002). Даты — ISO 8601 UTC с `Z`. Деньги — `{"amount": "1999", "currency": "EUR", "formatted": "19,99 €"}` (0003). Переводимые поля — строкой в локали запроса; admin `?locales=all` — объектом.
- Фильтры/сортировка/includes — spatie/laravel-query-builder: `?filter[status]=paid&filter[placed_at][gte]=2026-01-01&sort=-placed_at&include=lines,payments&fields[orders]=number,total`. Разрешённые фильтры/сортировки/includes явно перечислены в Query-классе; неизвестный параметр → 400 `invalid-query-parameter`.

### Пагинация
- По умолчанию **курсорная**: `?page[size]=50&page[cursor]=<opaque>`; `size` 1..200 (default 25). Ответ: `meta.pagination = {"per_page": 50, "next_cursor": "…|null", "prev_cursor": "…|null"}`, `links.next/prev`. Курсор — base64url от `(sort_key, ulid)`; стабильный порядок всегда дополняется `ulid` как tie-breaker.
- Offset-пагинация (`page[number]`) допускается только для малых справочников (валюты, локали, налоговые классы) — `meta.pagination.total` присутствует только там.

### Ошибки — RFC 9457 Problem Details
`Content-Type: application/problem+json`, единый обработчик `Modules\Core\Http\ApiExceptionHandler`:
```json
{
  "type": "https://docs.<host>/problems/validation-failed",
  "title": "Validation failed",
  "status": 422,
  "detail": "The given data was invalid.",
  "instance": "/api/v1/store/carts/01J9…/lines",
  "code": "validation-failed",
  "trace_id": "4bf92f3577b34da6",
  "errors": [{"pointer": "/lines/0/quantity", "detail": "Must be at least 1.", "code": "min"}]
}
```
Каталог `code` (стабильные): `validation-failed` 422, `unauthenticated` 401, `forbidden` 403, `not-found` 404, `method-not-allowed` 405, `conflict` 409, `idempotency-key-in-use` 409, `idempotency-key-mismatch` 422, `precondition-failed` 412, `precondition-required` 428, `rate-limited` 429, `unsupported-currency` 422, `unsupported-locale` 422, `exchange-rate-not-found` 422, `invalid-configuration` 422 (конфигуратор, с `errors[]` по опциям), `out-of-stock` 409, `credit-limit-exceeded` 409, `invalid-state-transition` 409, `invalid-query-parameter` 400, `internal-error` 500 (без деталей в prod). Доменные исключения реализуют `ProvidesProblemDetails`. 404 возвращается и при отсутствии прав на конкретный объект в store-контуре (защита от BOLA-энумерации).

### Idempotency-Key
- Обязателен для `POST` создания заказов, оплат, возвратов, `checkout`, `quotes/{id}/convert`; допускается для всех `POST`/`PATCH`. Формат: 1..255 символов (рекомендуется UUID/ULID).
- Middleware `Idempotency` хранит в `core_idempotency_keys` (scope = token id или cart token + key): `request_hash` (sha256 метода, пути, тела), статус `processing|completed`, ответ (статус, заголовки, тело). TTL 24 ч.
- Повтор с тем же ключом и телом → сохранённый ответ + `Idempotent-Replayed: true`; тот же ключ, другое тело → 422 `idempotency-key-mismatch`; параллельный запрос, пока первый `processing` → 409 `idempotency-key-in-use` + `Retry-After: 1`. 5xx не кешируются (ключ освобождается).

### Конкурентность
- Изменяемые агрегаты имеют `version integer`; ответ отдаёт `ETag: W/"<ulid>-<version>"`. `PATCH`/`PUT`/state-transition в admin принимают `If-Match`; несовпадение → 412. Для `sales.orders`, `fin.invoices`, `b2b.quotes` `If-Match` обязателен (иначе 428).
- `GET` поддерживает `If-None-Match` → 304.

### Безопасность и лимиты
- Sanctum personal access tokens с `expires_at` (admin — по умолчанию 90 дней), abilities проверяются middleware `ability:` + Policy (BOLA). Mass assignment — только через laravel-data DTO.
- Rate limiting (`RateLimiter::for`): store гость 60 r/min на IP, store токен 120 r/min, admin 600 r/min на токен, `auth/*` 10 r/min на IP+email. Заголовки `RateLimit-Limit/Remaining/Reset`, 429 с `Retry-After`.
- `X-Request-Id` принимается/генерируется, возвращается в ответе и пишется в логи как `correlation_id`.
- Действия над состоянием — отдельные эндпоинты-команды (`POST /orders/{id}/cancel`), а не `PATCH status`.

### Контекст запроса
Заголовки `X-Channel` (код канала; по умолчанию — канал по hostname или дефолтный), `Accept-Language`, `X-Currency`/`?currency=`; ответ содержит `Content-Language` и `Vary: Accept-Language, X-Currency, X-Channel` (0009).

### Документация и контракт
Scribe → OpenAPI 3.1 на `/docs`; контрактные тесты (Pest) валидируют ответы против сгенерированной схемы.

## Последствия
+ Единообразие для всех модулей; клиенты могут безопасно ретраить.
− Хранение ответов идемпотентности (прунинг ежечасно по `expires_at`).

## Альтернативы
- *JSON:API строго* — отклонено: тяжёлый формат `relationships/included` для конфигуратора; берём «JSON:API-подобный» конверт.
- *GraphQL* — вне объёма MVP.

## Addendum 2026-10-07 (Phase 2 implementation)
- Idempotency records are stored in the cache store (Redis, 24 h TTL), lock acquired before lookup, scope per token / user / client IP, only 2xx replayed. **Production requirement:** the cache Redis must use `maxmemory-policy noeviction` (or a dedicated Redis DB) so stored keys are not evicted. `core_idempotency_keys` remains reserved for a durable implementation.
- Problem details carry `code` in snake_case (`not_found`, `validation_failed`, `rate_limited`); `type` URLs use the kebab-case form. `trace_id` = `X-Request-Id` or a generated UUID. 403/404/5xx never expose exception messages.
- Token TTL: default 90 days (`SANCTUM_TOKEN_TTL_DAYS`), maximum 365; expiry is mandatory for tokens issued in the panel.
- Authenticated API traffic is throttled by the `api` limiter (`API_RATE_LIMIT`, default 120/min per user); the token endpoint has `throttle:10,1`. Guests are keyed by IP — configure `TrustProxies` correctly behind a load balancer.
