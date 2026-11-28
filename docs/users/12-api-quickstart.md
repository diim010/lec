# REST API — быстрый старт для пользователей-интеграторов

Полный справочник — [docs/architecture/api.md](../architecture/api.md); конвенции — [ADR-0008](../adr/0008-api-conventions.md). Здесь — минимальный сценарий.

## База

- Base URL: `<ваша-инсталляция>/api/v1`.
- Admin-эндпоинты: `/api/v1/admin/*`; витринные (публичные чтения): `/api/v1/store/*`.
- Health-check: `GET /up`.
- `Accept: application/json`. Язык контента: `Accept-Language`; канал: `X-Channel`; валюта: `X-Currency` / `?currency=`.

## 1. Получить токен

```http
POST /api/v1/auth/token
Content-Type: application/json

{
  "email": "admin@example.com",
  "password": "...",
  "token_name": "integration",
  "abilities": ["catalog.products.view", "catalog.products.create"]
}
```

Ответ содержит **Bearer-токен** (секрет показывается один раз). `abilities` ⊆ ваших прав; сверх них токен получить нельзя. Rate limit 10/min на выпуск. `GET /api/v1/auth/me` — текущий пользователь и права токена. `DELETE /api/v1/auth/token` — отзыв. Либо создайте токен в админке ([10-users-and-roles.md](10-users-and-roles.md)).

## 2. Запросы

```http
Authorization: Bearer <token>
```

```bash
curl -sS "$BASE/api/v1/store/products" -H "Authorization: Bearer $TOKEN" -H "Accept: application/json"
```

## 3. Что умеет API (выборка)

- **Catalog:** `/api/v1/store/products`, `/api/v1/store/products/{idOrSlug}`, `/api/v1/store/products/{idOrSlug}/configure`, `/api/v1/store/categories*`, `/api/v1/store/brands`, `/api/v1/admin/products*`, `/api/v1/admin/variants*`, `/api/v1/admin/options*`, `/api/v1/admin/attributes*`, `/api/v1/admin/categories*`, `/api/v1/admin/brands*`.
- **Pricing:** `/api/v1/store/prices`, `/api/v1/admin/price-lists*`, `/api/v1/admin/price-rules*`, `POST /api/v1/admin/pricing/resolve`.
- **Inventory:** `/api/v1/admin/warehouses*`, `/api/v1/admin/stock*`, `/api/v1/admin/stock-movements*`, `POST /api/v1/admin/stock/receive|transfer|adjust`.
- **Customer:** `/api/v1/admin/customers*`, `/api/v1/admin/customer-groups*`.
- **Tax:** `/api/v1/admin/tax/*`.
- **Localization:** `/api/v1/admin/{locales,currencies,countries,units,channels,exchange-rates}*`, `/api/v1/store/context`, `/api/v1/store/countries`, `/api/v1/store/currencies`.
- **Identity:** `/api/v1/admin/auth/*`, `/api/v1/admin/users*`, `/api/v1/admin/roles*`, `/api/v1/admin/permissions`.
- **Core:** `/api/v1/admin/system/webhooks*`, `/api/v1/admin/system/events`, `/api/v1/admin/system/activity`, `/api/v1/admin/system/custom-fields*`.

Точный список — `php artisan route:list --path=api/v1` и [docs/architecture/api.md](../architecture/api.md).

## 4. Форматы

- **ID**: ULID (`public_id`); внутри базы числовые — наружу только ULID.
- **Деньги**: `{"amount":"1999","currency":"EUR","formatted":"19,99 €"}`; `amount` — строка целых минимальных единиц.
- **Переводы**: `{"ru":"...","en":"..."}` + `Accept-Language` + `Content-Language`.
- **Ошибки**: RFC 9457 `application/problem+json` (`type`, `title`, `status`, `detail`, `instance`, …).
- **Пагинация**: курсорная; `filter[...]`, `sort`, `include`.
- **Идемпотентность**: заголовок `Idempotency-Key` для POST/PATCH.
- **Rate limit** по токену; `RateLimit-*`, `Retry-After`.

## 5. Права

`Authorization` + ability = `<module>.<resource>.<action>`; серверная проверка Policy; 404 вместо утечки чужих объектов. Подробнее — [10-users-and-roles.md](10-users-and-roles.md).

## Исходящие вебхуки

Если нужны события от системы — настройте webhook endpoint ([09-webhooks.md](09-webhooks.md)) и проверяйте `Webhook-Signature`.
