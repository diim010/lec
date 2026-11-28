# Каталог REST API v1

Конвенции — ADR 0008 (формат, Problem Details, Idempotency-Key, курсоры, ETag), контекст — ADR 0009. OpenAPI 3.1 генерируется Scribe (`/docs`), контрактные тесты сверяют ответы со схемой.

## Обозначения
- **Ability** — Sanctum-ability токена; для admin совпадает с правом spatie (`module.resource.action`), проверяется middleware `ability:` и Policy. `—` = публичный эндпоинт (гость), но с rate limit и контекстом канала.
- Стандартные admin-действия: `read` (index/show), `create`, `update`, `delete`; командные действия — отдельные abilities.
- **IK** — обязателен `Idempotency-Key`. **IM** — обязателен `If-Match` (иначе 428).
- `{id}` везде — ULID. Списки: курсорная пагинация, `filter[]`, `sort`, `include` (перечислены в примечаниях).
- Store-abilities покупателя: `store.account` (профиль, адреса), `store.orders` (свои заказы), `store.checkout`; сотрудник B2B-компании дополнительно: `store.company` (данные компании), `store.quotes`, `store.approvals` (только роль approver/admin). Объектный доступ — Policy (только свои / своей компании; иначе 404).

## Общие заголовки
| Заголовок | Направление | Назначение |
|---|---|---|
| `Authorization: Bearer <token>` | req | Sanctum |
| `X-Channel` | req | код канала (иначе по Host / дефолт) |
| `Accept-Language` | req | локаль контента; ответ `Content-Language` |
| `X-Currency` / `?currency=` | req | валюта цен (∈ channel.currencies) |
| `X-Cart-Token` | req/resp | гостевая корзина |
| `Idempotency-Key` | req | ADR 0008 |
| `If-Match` / `ETag` | req/resp | `W/"<ulid>-<version>"` |
| `X-Request-Id` | req/resp | корреляция |
| `RateLimit-*`, `Retry-After` | resp | лимиты |

---

## Core / System (admin)

| Метод | Путь | Ability | Примечания |
|---|---|---|---|
| GET | /api/v1/admin/system/modules | system.modules.read | список модулей, версии, enabled |
| GET | /api/v1/admin/system/webhooks | system.webhooks.read | |
| POST | /api/v1/admin/system/webhooks | system.webhooks.create | `secret` возвращается один раз |
| GET | /api/v1/admin/system/webhooks/{id} | system.webhooks.read | |
| PATCH | /api/v1/admin/system/webhooks/{id} | system.webhooks.update | |
| DELETE | /api/v1/admin/system/webhooks/{id} | system.webhooks.delete | |
| POST | /api/v1/admin/system/webhooks/{id}/rotate-secret | system.webhooks.update | |
| GET | /api/v1/admin/system/webhooks/{id}/deliveries | system.webhooks.read | `filter[status]`, `filter[event]` |
| POST | /api/v1/admin/system/webhook-deliveries/{id}/retry | system.webhooks.update | |
| GET | /api/v1/admin/system/events | system.events.read | список имён событий и webhook-алиасов со схемами |
| GET | /api/v1/admin/system/custom-fields | system.custom_fields.read | `filter[entity]` |
| POST/PATCH/DELETE | /api/v1/admin/system/custom-fields[/{id}] | system.custom_fields.manage | |
| GET | /api/v1/admin/system/activity | system.activity.read | `filter[subject_type]`, `filter[causer]`, курсор |
| GET | /up | — | health-check (Laravel), без версии |

## Identity

| Метод | Путь | Ability | Примечания |
|---|---|---|---|
| POST | /api/v1/admin/auth/tokens | — | логин сотрудника (email, password, token_name, abilities ⊆ права, expires_in); rate limit 10/min; 2FA-код при включённом |
| DELETE | /api/v1/admin/auth/tokens/current | любой | logout |
| GET | /api/v1/admin/auth/me | любой | пользователь, роли, abilities токена |
| GET | /api/v1/admin/users | identity.users.read | `filter[type]`, `filter[role]`, `filter[search]` |
| POST | /api/v1/admin/users | identity.users.create | |
| GET/PATCH | /api/v1/admin/users/{id} | identity.users.read / update | IM на PATCH |
| POST | /api/v1/admin/users/{id}/deactivate | identity.users.update | отзывает токены |
| GET | /api/v1/admin/roles | identity.roles.read | с правами |
| POST/PATCH/DELETE | /api/v1/admin/roles[/{id}] | identity.roles.manage | |
| GET | /api/v1/admin/permissions | identity.roles.read | только включённых модулей |
| GET | /api/v1/admin/users/{id}/tokens | identity.tokens.read | |
| POST | /api/v1/admin/users/{id}/tokens | identity.tokens.create | интеграционный токен; plainText один раз |
| DELETE | /api/v1/admin/tokens/{tokenId} | identity.tokens.delete | |
| POST | /api/v1/store/auth/register | — | создаёт user (type customer) + cust_customer; IK |
| POST | /api/v1/store/auth/login | — | → токен с `store.*`; гостевая корзина сливается с корзиной клиента |
| POST | /api/v1/store/auth/logout | store.account | |
| POST | /api/v1/store/auth/password/forgot, /reset | — | rate limit |

## Localization

| Метод | Путь | Ability | Примечания |
|---|---|---|---|
| GET | /api/v1/store/context | — | текущий канал, локаль, валюта, доступные локали/валюты/страны |
| GET | /api/v1/store/countries | — | активные страны, `include=regions`, формат адреса |
| GET | /api/v1/store/currencies | — | валюты канала |
| GET | /api/v1/admin/locales | localization.locales.read | offset-пагинация |
| POST/PATCH | /api/v1/admin/locales[/{id}] | localization.locales.manage | |
| GET | /api/v1/admin/currencies | localization.currencies.read | |
| POST/PATCH | /api/v1/admin/currencies[/{id}] | localization.currencies.manage | `is_base` неизменяем после первого документа |
| GET | /api/v1/admin/exchange-rates | localization.rates.read | `filter[base]`, `filter[quote]`, `filter[source]`, `filter[valid_from][gte]` |
| POST | /api/v1/admin/exchange-rates | localization.rates.create | ручной курс (source=manual) |
| POST | /api/v1/admin/exchange-rates/fetch | localization.rates.create | запустить провайдер (202 + job id) |
| GET | /api/v1/admin/exchange-rates/convert | localization.rates.read | `?amount=&from=&to=&at=` |
| GET/POST/PATCH | /api/v1/admin/channels[/{id}] | localization.channels.read / manage | |
| GET/POST/PATCH | /api/v1/admin/countries[/{code}] | localization.countries.read / manage | |
| GET/POST/PATCH | /api/v1/admin/units[/{id}] | localization.units.read / manage | |

## Tax

| Метод | Путь | Ability | Примечания |
|---|---|---|---|
| GET/POST/PATCH/DELETE | /api/v1/admin/tax/zones[/{id}] | tax.zones.read / manage | `include=members` |
| GET/POST/PATCH | /api/v1/admin/tax/classes[/{id}] | tax.classes.read / manage | удаление — только деактивация |
| GET | /api/v1/admin/tax/rates | tax.rates.read | `filter[zone]`, `filter[class]`, `filter[active_at]` |
| POST/PATCH/DELETE | /api/v1/admin/tax/rates[/{id}] | tax.rates.manage | 409 при пересечении периодов |
| GET | /api/v1/admin/tax/matrix | tax.rates.read | zone × class на дату `?at=` |
| GET/POST/PATCH/DELETE | /api/v1/admin/tax/rules[/{id}] | tax.rules.read / manage | |
| GET/POST/PATCH | /api/v1/admin/tax/exemptions[/{id}] | tax.exemptions.read / manage | |
| POST | /api/v1/admin/tax/exemptions/{id}/approve, /reject | tax.exemptions.manage | |
| POST | /api/v1/admin/tax/calculate | tax.rates.read | «песочница»: `TaxableDocument` → `TaxResult` (для отладки/интеграций) |
| POST | /api/v1/admin/tax/validate-tax-id | tax.rates.read | `{country, tax_id}` → статус (VIES/ИНН) |

## Customer

| Метод | Путь | Ability | Примечания |
|---|---|---|---|
| GET/PATCH | /api/v1/store/account | store.account | профиль; IM на PATCH |
| GET/POST | /api/v1/store/account/addresses | store.account | |
| PATCH/DELETE | /api/v1/store/account/addresses/{id} | store.account | |
| POST | /api/v1/store/account/export | store.account | экспорт ПДн (202, ссылка письмом) |
| POST | /api/v1/store/account/delete-request | store.account | запрос на обезличивание |
| GET | /api/v1/admin/customers | customer.customers.read | `filter[search]`, `filter[group]`, `filter[type]`, `filter[created_at]`, `sort=-created_at` |
| POST | /api/v1/admin/customers | customer.customers.create | |
| GET/PATCH | /api/v1/admin/customers/{id} | customer.customers.read / update | `include=addresses,group`; IM |
| DELETE | /api/v1/admin/customers/{id} | customer.customers.delete | soft delete |
| POST | /api/v1/admin/customers/{id}/anonymize | customer.customers.anonymize | необратимо, требует подтверждения `confirm=true` |
| GET | /api/v1/admin/customers/{id}/export | customer.customers.export | JSON ПДн |
| GET/POST/PATCH/DELETE | /api/v1/admin/customers/{id}/addresses[/{addressId}] | customer.customers.update | |
| GET/POST/PATCH | /api/v1/admin/customer-groups[/{id}] | customer.groups.read / manage | |

## Catalog

| Метод | Путь | Ability | Примечания |
|---|---|---|---|
| GET | /api/v1/store/products | — | только active+visible; `filter[category]`, `filter[brand]`, `filter[attributes][color]=red`, `filter[price][gte]`, `filter[search]`, `filter[in_stock]`; `sort=price,-published_at,name`; цены и доступность в контексте |
| GET | /api/v1/store/products/{idOrSlug} | — | `include=variants,options,rules,media,attributes` |
| POST | /api/v1/store/products/{id}/configure | — | `ConfigurationInput` → `ResolvedConfiguration` (вариант, цена, вес, ошибки, состояния опций); p95 < 200 мс |
| GET | /api/v1/store/categories | — | дерево, `filter[parent]`, `depth` |
| GET | /api/v1/store/categories/{idOrSlug} | — | |
| GET | /api/v1/store/brands | — | |
| GET | /api/v1/store/attributes/filterable | — | фасеты для категории `?category=` |
| GET | /api/v1/admin/products | catalog.products.read | `filter[status]`, `filter[type]`, `filter[sku]`, `filter[search]`, `filter[category]`, `filter[untranslated]=en`; `include=variants,categories`; `?locales=all` |
| POST | /api/v1/admin/products | catalog.products.create | для simple создаёт default-вариант |
| GET/PATCH | /api/v1/admin/products/{id} | catalog.products.read / update | IM |
| DELETE | /api/v1/admin/products/{id} | catalog.products.delete | soft delete |
| POST | /api/v1/admin/products/{id}/publish, /archive | catalog.products.publish | |
| GET/PUT | /api/v1/admin/products/{id}/options | catalog.products.update | набор опций товара и допустимых значений (PUT — полная замена) |
| GET/POST/PATCH/DELETE | /api/v1/admin/products/{id}/rules[/{ruleId}] | catalog.products.update | OptionRule |
| POST | /api/v1/admin/products/{id}/variants/generate | catalog.variants.generate | `?dry_run=true` — предпросмотр; идемпотентно по combination_hash; IK |
| GET | /api/v1/admin/products/{id}/variants | catalog.products.read | |
| POST/PATCH/DELETE | /api/v1/admin/variants[/{id}] | catalog.variants.manage | |
| PATCH | /api/v1/admin/variants/bulk | catalog.variants.manage | массово: `[{id, sku, barcode, is_active, weight_grams}]` до 500 |
| POST | /api/v1/admin/products/{id}/configure | catalog.products.read | предпросмотр с явным контекстом (`channel`, `currency`, `customer`) |
| GET/POST/PATCH/DELETE | /api/v1/admin/categories[/{id}] | catalog.categories.read / manage | |
| POST | /api/v1/admin/categories/{id}/move | catalog.categories.manage | `{parent_id, position}` |
| GET/POST/PATCH/DELETE | /api/v1/admin/brands[/{id}] | catalog.brands.read / manage | |
| GET/POST/PATCH/DELETE | /api/v1/admin/options[/{id}] | catalog.options.read / manage | `include=values` |
| GET/POST/PATCH/DELETE | /api/v1/admin/options/{id}/values[/{valueId}] | catalog.options.manage | |
| GET/POST/PATCH/DELETE | /api/v1/admin/attributes[/{id}] | catalog.attributes.read / manage | `include=options` |
| GET/POST/PATCH/DELETE | /api/v1/admin/attribute-sets[/{id}] | catalog.attributes.manage | |
| POST | /api/v1/admin/products/{id}/media | catalog.products.update | multipart, коллекции `gallery`, `swatch` |

## Pricing

| Метод | Путь | Ability | Примечания |
|---|---|---|---|
| POST | /api/v1/store/prices/quote | — | `[{variant_id, quantity, configuration}]` → цены в контексте (для списков/корзин внешних фронтов) |
| GET | /api/v1/admin/price-lists | pricing.price_lists.read | |
| POST/PATCH/DELETE | /api/v1/admin/price-lists[/{id}] | pricing.price_lists.manage | IM |
| GET | /api/v1/admin/price-lists/{id}/prices | pricing.prices.read | `filter[sku]`, `filter[variant]`, курсор |
| PUT | /api/v1/admin/price-lists/{id}/prices | pricing.prices.manage | bulk upsert до 1000 строк `{variant_id, min_quantity, amount, compare_at_amount}`; IK |
| DELETE | /api/v1/admin/price-lists/{id}/prices/{priceId} | pricing.prices.manage | |
| GET/POST/PATCH/DELETE | /api/v1/admin/price-lists/{id}/assignments[/{aid}] | pricing.price_lists.manage | канал/группа/клиент/компания |
| GET/POST/PATCH/DELETE | /api/v1/admin/price-rules[/{id}] | pricing.rules.read / manage | |
| POST | /api/v1/admin/pricing/simulate | pricing.prices.read | `PriceRequest[]` + контекст → `PriceResult[]` с трассой стадий pipeline |

## Inventory

| Метод | Путь | Ability | Примечания |
|---|---|---|---|
| GET | /api/v1/store/availability | — | `?variants=ulid1,ulid2` → in_stock / qty (округлённо, без раскрытия точных остатков — настройка) |
| GET/POST/PATCH | /api/v1/admin/warehouses[/{id}] | inventory.warehouses.read / manage | |
| PUT | /api/v1/admin/channels/{channelId}/warehouses | inventory.warehouses.manage | приоритеты складов канала |
| GET | /api/v1/admin/stock | inventory.stock.read | `filter[warehouse]`, `filter[sku]`, `filter[low]=true`, `sort=available` |
| GET | /api/v1/admin/stock/{id} | inventory.stock.read | `include=movements,reservations` |
| PATCH | /api/v1/admin/stock/{id} | inventory.stock.update | threshold, backorder_policy (не количество); IM |
| POST | /api/v1/admin/stock/adjustments | inventory.stock.adjust | `{warehouse_id, variant_id, quantity (±), reason}`; IK |
| POST | /api/v1/admin/stock/counts | inventory.stock.adjust | инвентаризация: фактические количества → движения `count`; IK |
| POST | /api/v1/admin/stock/transfers | inventory.stock.transfer | IK |
| GET | /api/v1/admin/stock-movements | inventory.movements.read | `filter[warehouse]`, `filter[variant]`, `filter[type]`, `filter[reference]`, `filter[occurred_at]`, курсор |
| GET | /api/v1/admin/reservations | inventory.reservations.read | `filter[status]`, `filter[source]` |
| POST | /api/v1/admin/reservations/{id}/release | inventory.reservations.manage | |

## Sales

| Метод | Путь | Ability | Примечания |
|---|---|---|---|
| POST | /api/v1/store/carts | — / store.checkout | создаёт корзину; гостю возвращает `X-Cart-Token` |
| GET | /api/v1/store/carts/current | — / store.checkout | по токену/клиенту; пересчитанные totals, adjustments, налоги |
| POST | /api/v1/store/carts/current/lines | — / store.checkout | `{product_id, quantity, configuration}` → через ConfigurationResolver; 422 `invalid-configuration` |
| PATCH/DELETE | /api/v1/store/carts/current/lines/{lineId} | — / store.checkout | |
| POST/DELETE | /api/v1/store/carts/current/coupons[/{code}] | — / store.checkout | валидация через Marketing |
| PUT | /api/v1/store/carts/current/addresses | — / store.checkout | shipping/billing; влияет на налог |
| GET | /api/v1/store/carts/current/shipping-methods | — / store.checkout | ставки ShippingRateProvider |
| PUT | /api/v1/store/carts/current/shipping-method | — / store.checkout | |
| POST | /api/v1/store/carts/current/loyalty | store.checkout | списание баллов `{points}` |
| POST | /api/v1/store/checkout | — / store.checkout | **IK**; email обязателен для гостя; guards; 201 Order (`pending`/`awaiting_approval`); 409 `out-of-stock`, `credit-limit-exceeded` |
| POST | /api/v1/store/orders/{id}/payments | store.orders | **IK**; инициирует платёж через PaymentGateway (redirect/client token) |
| POST | /api/v1/store/payments/{gateway}/webhook | — (подпись провайдера) | callback платёжного провайдера |
| GET | /api/v1/store/orders | store.orders | свои (или компании для B2B buyer/admin), курсор |
| GET | /api/v1/store/orders/{id} | store.orders | `include=lines,shipments,payments` |
| POST | /api/v1/store/orders/{id}/cancel | store.orders | только `pending`/`awaiting_approval` |
| POST | /api/v1/store/orders/{id}/reorder | store.checkout | строки → в текущую корзину |
| GET | /api/v1/admin/orders | sales.orders.read | `filter[status]`, `filter[payment_status]`, `filter[channel]`, `filter[customer]`, `filter[company]`, `filter[placed_at]`, `filter[search]` (номер/email), `filter[hold]`; `sort=-placed_at,total`; `include=lines,payments,shipments,transitions` |
| POST | /api/v1/admin/orders | sales.orders.create | ручной заказ с явным контекстом; **IK** |
| GET | /api/v1/admin/orders/{id} | sales.orders.read | ETag |
| PATCH | /api/v1/admin/orders/{id} | sales.orders.update | адреса/заметки в статусах до `fulfilled`; **IM** |
| POST | /api/v1/admin/orders/{id}/confirm | sales.orders.confirm | **IM**; 409 `invalid-state-transition` |
| POST | /api/v1/admin/orders/{id}/cancel | sales.orders.cancel | **IM**, `{reason}` |
| POST | /api/v1/admin/orders/{id}/complete | sales.orders.complete | **IM** |
| POST | /api/v1/admin/orders/{id}/hold, /release-hold | sales.orders.update | **IM** |
| GET | /api/v1/admin/orders/{id}/transitions | sales.orders.read | история статусов |
| GET | /api/v1/admin/payments | sales.payments.read | `filter[status]`, `filter[gateway]`, `filter[order]` |
| POST | /api/v1/admin/orders/{id}/payments | sales.payments.create | ручная оплата (manual gateway); **IK** |
| POST | /api/v1/admin/payments/{id}/capture | sales.payments.capture | **IK** |
| POST | /api/v1/admin/payments/{id}/refunds | sales.payments.refund | `{amount, reason}`; **IK** |
| GET | /api/v1/admin/shipments | sales.shipments.read | `filter[status]`, `filter[warehouse]` |
| POST | /api/v1/admin/orders/{id}/shipments | sales.shipments.create | `{warehouse_id, lines:[{order_line_id, quantity}]}`; **IK** |
| PATCH | /api/v1/admin/shipments/{id} | sales.shipments.update | трекинг |
| POST | /api/v1/admin/shipments/{id}/ship, /deliver, /cancel | sales.shipments.update | |
| GET | /api/v1/admin/carts | sales.carts.read | `filter[status]=abandoned`, `filter[updated_at]` |
| GET/POST/PATCH/DELETE | /api/v1/admin/shipping-methods[/{id}] | sales.shipping_methods.read / manage | |

## Finance

| Метод | Путь | Ability | Примечания |
|---|---|---|---|
| GET | /api/v1/store/invoices | store.orders | свои / компании |
| GET | /api/v1/store/invoices/{id} | store.orders | |
| GET | /api/v1/store/invoices/{id}/pdf | store.orders | `application/pdf` |
| GET | /api/v1/admin/invoices | finance.invoices.read | `filter[status]`, `filter[type]`, `filter[company]`, `filter[customer]`, `filter[due_date]`, `filter[overdue]=true`; `sort=due_date` |
| GET | /api/v1/admin/invoices/{id} | finance.invoices.read | `include=lines,allocations` |
| POST | /api/v1/admin/orders/{orderId}/invoice | finance.invoices.create | выставить вручную (идемпотентно); **IK** |
| POST | /api/v1/admin/invoices/{id}/issue | finance.invoices.issue | draft → issued; **IM** |
| POST | /api/v1/admin/invoices/{id}/void | finance.invoices.void | **IM** |
| POST | /api/v1/admin/invoices/{id}/credit-notes | finance.invoices.credit | **IK** |
| GET | /api/v1/admin/invoices/{id}/pdf | finance.invoices.read | |
| GET | /api/v1/admin/finance/payments | finance.payments.read | |
| POST | /api/v1/admin/finance/payments | finance.payments.create | входящий платёж (банк) с аллокациями `[{invoice_id, amount}]`; **IK** |
| POST | /api/v1/admin/finance/payments/{id}/allocations | finance.payments.allocate | **IK**; рассчитывает курсовую разницу |
| POST | /api/v1/admin/finance/payments/{id}/reverse | finance.payments.reverse | |
| GET | /api/v1/admin/finance/ledger | finance.ledger.read | `filter[account]`, `filter[entry_date]` |
| GET | /api/v1/admin/finance/credit/{companyId} | finance.credit.read | лимит + экспозиция |
| PUT | /api/v1/admin/finance/credit/{companyId} | finance.credit.manage | `{limit, on_exceed, is_blocked}`; **IM** |

## B2B

| Метод | Путь | Ability | Примечания |
|---|---|---|---|
| GET | /api/v1/store/company | store.company | компания текущего пользователя, контракт, кредит (available) |
| GET | /api/v1/store/company/users | store.company | только admin компании |
| POST/PATCH/DELETE | /api/v1/store/company/users[/{id}] | store.company | admin компании; приглашение по email |
| GET/POST/PATCH/DELETE | /api/v1/store/company/addresses[/{id}] | store.company | |
| GET | /api/v1/store/quotes | store.quotes | |
| POST | /api/v1/store/quotes | store.quotes | RFQ из корзины или строк `{lines:[{product_id, quantity, configuration}], note}`; **IK** |
| GET | /api/v1/store/quotes/{id} | store.quotes | |
| POST | /api/v1/store/quotes/{id}/accept | store.quotes | `sent` → `accepted`; **IK** |
| POST | /api/v1/store/quotes/{id}/reject | store.quotes | |
| POST | /api/v1/store/quotes/{id}/convert | store.quotes | `accepted` → Order; **IK** |
| GET | /api/v1/store/approvals | store.approvals | ожидающие решения текущего approver |
| POST | /api/v1/store/approvals/{id}/approve, /reject | store.approvals | `{comment}`; **IK** |
| GET | /api/v1/admin/companies | b2b.companies.read | `filter[status]`, `filter[search]`, `filter[tax_id_status]` |
| POST | /api/v1/admin/companies | b2b.companies.create | запускает проверку tax_id (async) |
| GET/PATCH | /api/v1/admin/companies/{id} | b2b.companies.read / update | `include=users,addresses,contracts`; **IM** |
| POST | /api/v1/admin/companies/{id}/verify-tax-id | b2b.companies.update | 202 |
| POST | /api/v1/admin/companies/{id}/block, /unblock | b2b.companies.update | |
| GET/POST/PATCH/DELETE | /api/v1/admin/companies/{id}/users[/{uid}] | b2b.company_users.manage | роль, лимит трат |
| GET/POST/PATCH/DELETE | /api/v1/admin/companies/{id}/addresses[/{aid}] | b2b.companies.update | |
| GET/POST/PATCH | /api/v1/admin/contracts[/{id}] | b2b.contracts.read / manage | |
| POST | /api/v1/admin/contracts/{id}/activate, /terminate | b2b.contracts.manage | активация назначает прайс-лист компании |
| GET | /api/v1/admin/quotes | b2b.quotes.read | `filter[status]`, `filter[company]`, `filter[assigned_to]` |
| POST | /api/v1/admin/quotes | b2b.quotes.create | **IK** |
| GET/PATCH | /api/v1/admin/quotes/{id} | b2b.quotes.read / update | правка строк/цен в `draft`/`requested`; **IM** |
| POST | /api/v1/admin/quotes/{id}/send | b2b.quotes.send | **IM** |
| POST | /api/v1/admin/quotes/{id}/convert | b2b.quotes.convert | **IK** |
| GET/POST/PATCH/DELETE | /api/v1/admin/companies/{id}/approval-rules[/{rid}] | b2b.approval_rules.manage | |
| GET | /api/v1/admin/approvals | b2b.approvals.read | `filter[status]`, `filter[company]` |
| POST | /api/v1/admin/approvals/{id}/approve, /reject | b2b.approvals.decide | решение от имени сотрудника (аудит) |

## Procurement

| Метод | Путь | Ability | Примечания |
|---|---|---|---|
| GET/POST/PATCH/DELETE | /api/v1/admin/suppliers[/{id}] | procurement.suppliers.read / manage | |
| GET/PUT | /api/v1/admin/suppliers/{id}/products | procurement.suppliers.manage | прайс поставщика (bulk upsert) |
| GET | /api/v1/admin/purchase-orders | procurement.purchase_orders.read | `filter[status]`, `filter[supplier]`, `filter[warehouse]`, `filter[expected_on]` |
| POST | /api/v1/admin/purchase-orders | procurement.purchase_orders.create | **IK** |
| GET/PATCH | /api/v1/admin/purchase-orders/{id} | procurement.purchase_orders.read / update | только `draft`; **IM** |
| POST | /api/v1/admin/purchase-orders/{id}/submit, /confirm, /cancel, /close | procurement.purchase_orders.manage | **IM** |
| POST | /api/v1/admin/purchase-orders/suggest | procurement.purchase_orders.create | черновики по низким остаткам |
| GET | /api/v1/admin/goods-receipts | procurement.receipts.read | |
| POST | /api/v1/admin/purchase-orders/{id}/receipts | procurement.receipts.create | черновик приёмки; **IK** |
| POST | /api/v1/admin/goods-receipts/{id}/post | procurement.receipts.post | проводит → движения склада (в одной транзакции); **IK** |
| POST | /api/v1/admin/goods-receipts/{id}/cancel | procurement.receipts.post | только draft |

## Marketing

> **Статус (2026-11-28): целевой каталог.** Фактически `modules/Marketing/routes/api.php` пуст — REST-эндпоинтов нет; работа идёт через Filament `/admin/marketing`. Реализован только движок расчёта промо ([../development/09-marketing-module.md](../development/09-marketing-module.md)); купоны, лояльность и события погашения пока не построены.

| Метод | Путь | Ability | Примечания |
|---|---|---|---|
| GET | /api/v1/store/promotions | — | публичные активные промо канала (баннеры) |
| POST | /api/v1/store/coupons/validate | — | `{code}` → валиден/причина (rate limit 20/min — защита от перебора) |
| GET | /api/v1/store/account/loyalty | store.account | баланс, pending, история |
| GET | /api/v1/admin/promotions | marketing.promotions.read | `filter[status]`, `filter[active_at]` |
| POST/PATCH/DELETE | /api/v1/admin/promotions[/{id}] | marketing.promotions.manage | **IM** на PATCH |
| POST | /api/v1/admin/promotions/{id}/activate, /pause | marketing.promotions.manage | |
| POST | /api/v1/admin/promotions/simulate | marketing.promotions.read | корзина + контекст → применённые adjustments |
| GET | /api/v1/admin/promotions/{id}/coupons | marketing.coupons.read | |
| POST | /api/v1/admin/promotions/{id}/coupons | marketing.coupons.manage | одиночный код |
| POST | /api/v1/admin/promotions/{id}/coupons/generate | marketing.coupons.manage | `{count ≤ 10000, prefix, length}` → 202 batch; **IK** |
| PATCH/DELETE | /api/v1/admin/coupons/{id} | marketing.coupons.manage | |
| GET | /api/v1/admin/promotions/{id}/redemptions | marketing.promotions.read | |
| GET/POST/PATCH/DELETE | /api/v1/admin/segments[/{id}] | marketing.segments.read / manage | |
| POST | /api/v1/admin/segments/{id}/refresh | marketing.segments.manage | 202 |
| GET | /api/v1/admin/segments/{id}/members | marketing.segments.read | курсор |
| GET/POST/PATCH/DELETE | /api/v1/admin/campaigns[/{id}] | marketing.campaigns.read / manage | |
| POST | /api/v1/admin/campaigns/{id}/schedule, /cancel | marketing.campaigns.manage | |
| GET/POST/PATCH | /api/v1/admin/loyalty/programs[/{id}] | marketing.loyalty.read / manage | |
| GET | /api/v1/admin/loyalty/accounts | marketing.loyalty.read | `filter[customer]`, `filter[tier]` |
| POST | /api/v1/admin/loyalty/accounts/{id}/adjust | marketing.loyalty.adjust | `{points (±), note}`; **IK** |

---

## Rate limits (по умолчанию, `config/api.php`)

| Группа | Лимит | Ключ |
|---|---|---|
| store гость | 60/min | IP |
| store токен | 120/min | token |
| store `checkout`, `coupons/validate` | 20/min | token или IP |
| `auth/*` | 10/min | IP + email |
| admin | 600/min | token |
| admin bulk (`PUT …/prices`, `variants/bulk`, `coupons/generate`) | 30/min | token |
