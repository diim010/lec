# 0004. Мультивалютность и снимки курса в документах

- Статус: Accepted
- Дата: 2026-10-07
- Связано: 0003, 0009

## Контекст
Каналы продают в разных валютах (RU/RUB, EU/EUR). ERP-отчёты нужны в базовой валюте инсталляции без пересчёта задним числом. Оплата может прийти в другой день/по другому курсу → курсовые разницы.

## Решение
1. **Справочники (Localization)**: `loc_currencies` (ISO 4217, `decimals`, правило округления, ровно одна `is_base = true` — partial unique index), `loc_exchange_rates` (`base_currency`, `quote_currency`, `rate numeric(18,8)`, `source`, `valid_from`). Курс хранится как «1 base = rate quote». Обратный курс вычисляется `1/rate` с точностью 8 знаков; кросс-курс — через базовую валюту.
2. **Провайдеры** — контракт `ExchangeRateProvider` (реализации: `CbrProvider`, `EcbProvider`, `ManualProvider`), плановая задача `localization:rates:fetch` (Horizon, ежедневно + ручной запуск), запись новых строк (история не перезаписывается). Активный источник — `LocalizationSettings::$rateSource`.
3. **Выбор курса**: `ExchangeRateRepository::rateAt(from, to, at)` — последняя строка с `valid_from <= at` для активного источника; ручной курс (`source = manual`) имеет приоритет на ту же дату. Отсутствие курса → `ExchangeRateNotFound` (422 в API), без «тихого» 1:1.
4. **Конвертация** только явно: `CurrencyConverter::convert(Money, string $to, ?DateTimeInterface $at): ConversionResult` (результат содержит `Money` и `ExchangeRateSnapshot`). Арифметика между разными валютами в `Money` запрещена.
5. **Снимок в документе**: `sales_orders`, `sales_payments`, `fin_invoices`, `fin_payments`, `proc_purchase_orders`, `b2b_quotes` содержат:
   `currency char(3)` (валюта документа), `base_currency char(3)`, `exchange_rate numeric(18,8)` (1 doc = rate base), `exchange_rate_source varchar(32)`, `exchange_rate_at timestamptz`, и `base_total_amount bigint` (итог в базовой валюте, посчитан один раз). Пересчёт документа после создания не делается.
6. **Цены**: `pricing_price_lists.currency` — у каждого прайс-листа одна валюта. Если для валюты контекста нет явной цены и `auto_convert = true`, цена конвертируется из базового прайс-листа по текущему курсу + наценка + «психологическое» округление (`conversion` JSONB: `{"markup_percent": "2.5", "rounding": {"strategy": "ending", "ending": 99}}`).
7. **Курсовые разницы**: при аллокации оплаты к счёту Finance вычисляет `fx_difference_base_amount = payment.base_amount_allocated − invoice.base_amount_allocated` и создаёт проводку `fx_gain`/`fx_loss` в `fin_ledger_entries`.
8. **API**: валюта запроса — `?currency=EUR` > `X-Currency` > валюта клиента > дефолт канала; должна входить в `channel.currencies`, иначе 422 `unsupported-currency`.

## Последствия
+ Отчёты в базовой валюте стабильны; аудит видит, по какому курсу и источнику создан документ.
+ Новый источник курсов — один класс-провайдер.
− Смена базовой валюты после запуска фактически невозможна (нужна миграция данных) — фиксируется на этапе установки.

## Альтернативы
- *Хранить только валюту документа и конвертировать в отчётах* — отклонено (отчёты «плывут»).
- *Хранить суммы во всех валютах* — избыточно.
