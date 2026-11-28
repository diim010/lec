# Разработка REST API

Конвенции — [ADR-0008](../adr/0008-api-conventions.md); **каталог эндпоинтов — [../architecture/api.md](../architecture/api.md)**; контекст — [ADR-0009](../adr/0009-commerce-context-object.md). Здесь — как добавлять свои эндпоинты в модуле.

## Где живёт

`modules/<Name>/routes/api.php`, автоподключается `ModuleServiceProvider` с `prefix('api/v1')`, `middleware('api')`, `name('api.v1.*')`. Контроллеры `src/Http/Api/V1/Controllers`, запросы `Requests`, ресурсы `Resources`.

```php
// modules/MyModule/routes/api.php
Route::prefix('admin')->middleware('auth:sanctum')->group(function (): void {
    Route::apiResource('widgets', WidgetController::class);
});
```

- Префиксы: `admin/` (сотрудники, права) и `store/` (витрина; часть публичная).
- Base `/api/v1`; health `GET /up`.

## Конвенции

- **Аутентификация:** Sanctum Bearer; `POST /api/v1/auth/token` выдаёт токен; `GET /api/v1/auth/me`.
- **Права:** `<module>.<resource>.<action>`; `auth:sanctum` + **`ability:`** middleware + **Policy**; токен не шире владельца; `permissions()` модуля + `permissions:sync`. 404 вместо утечки.
- **ID:** ULID `public_id`; внутри bigint.
- **Деньги:** `{"amount":"1999","currency":"EUR","formatted":"19,99 €"}`.
- **Ошибки:** RFC 9457 `application/problem+json` (`type`,`title`,`status`,`detail`,`instance`,…); 422 валидация; 401/403; 404; 428 при необходимости `If-Match`.
- **Идемпотентность:** `Idempotency-Key` для POST/PATCH.
- **Пагинация:** курсорная; `filter[]`, `sort`, `include` (spatie/laravel-query-builder); `filter[...]`.
- **Rate limiting** по токену; `RateLimit-*`, `Retry-After`.
- **Версионирование:** `v1` в пути; breaking changes — новая версия.
- **Resources** — `JsonResource`, версионируемые.
- **Контекст:** `X-Channel`, `Accept-Language`/`Content-Language`, `X-Currency`/`?currency`, `X-Cart-Token`, `X-Request-Id`.
- **API Resource + Request + Policy** для каждого действия; тонкий контроллер → `Application\Actions`.

## Действия

Мутации вызывают тот же `Application\Action`, что и админка; события → outbox. Не писать доменную логику в контроллере.

## Тесты

Контрактные/фича-тесты; сверка со схемой; `Idempotency-Key`; права. [06-testing.md](06-testing.md). См. `modules/*/tests/Feature`.

## OpenAPI

Документ `docs/architecture/api.md` ведётся вручную и сверяется с кодом; фактический список — `php artisan route:list --path=api/v1`. Генерация OpenAPI через Scribe упоминается как целевая, но в проекте не установлена.
