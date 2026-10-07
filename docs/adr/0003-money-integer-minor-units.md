# 0003. Деньги — целые minor units + валюта (brick/money)

- Статус: Accepted
- Дата: 2026-10-07
- Связано: 0004, 0006

## Контекст
Float даёт ошибки округления; `decimal` в PHP приходит строкой и требует bcmath везде. Нужны мультивалютность, разная точность валют (JPY — 0, KWD — 3), cash rounding (CHF 0.05), детерминированное распределение скидок по строкам.

## Решение
- **Хранение**: каждая денежная величина — `<name>_amount bigint NOT NULL` (minor units) + валюта: либо собственная колонка `<name>_currency char(3)`, либо общая `currency char(3)` документа (все суммы документа в одной валюте). `CHECK (<name>_amount >= 0)` там, где отрицательные невозможны. `numeric` для денег не используется; исключения — ставки и курсы (`numeric(7,4)` для %, `numeric(18,8)` для курсов).
- **Домен**: `Modules\Core\Domain\ValueObjects\Money` — `final readonly` обёртка над `Brick\Money\Money` с `DefaultContext`/`CustomContext` по точности валюты из `loc_currencies.decimals`. API VO:
  `Money::ofMinor(int|string $minor, string $currency)`, `plus/minus(Money)` (только одна валюта, иначе `CurrencyMismatch`), `multipliedBy(string|int $factor, RoundingMode $mode = HALF_UP)`, `allocate(int ...$ratios): Money[]` (метод наибольшего остатка, без потери копеек), `percentage(string $percent, RoundingMode)`, `isZero/isNegative`, `compareTo`, `toMinor(): string`, `currency(): string`, `jsonSerialize()`.
- **Eloquent cast**: `MoneyCast::using('subtotal_amount', 'currency')` — читает/пишет пару колонок.
- **Округление**: правило на валюту (`loc_currencies.rounding_mode`, `cash_rounding_step`), применяется в одном месте — `CurrencyConverter`/`RoundingPolicy`; промежуточные расчёты (налог, процентная скидка) ведутся в `BigDecimal` и округляются один раз на строку (или на документ — настройка Tax, 0006).
- **Распределение**: скидки на заказ и доставка распределяются по строкам через `Money::allocate()` пропорционально net-сумме строк; сумма частей строго равна целому.
- **API**: `{"amount": "1999", "currency": "EUR", "formatted": "19,99 €"}` — `amount` строкой в minor units; `formatted` через intl `NumberFormatter` в локали запроса. На вход API принимает тот же объект (`formatted` игнорируется) либо `amount` + валюту из контекста.
- **Filament**: `MoneyInput` редактирует major units, конвертирует в minor на dehydrate; `MoneyColumn` отображает в валюте документа + tooltip в базовой.

## Последствия
+ Точная арифметика, детерминированные итоги, совместимость с JS (строка вместо number > 2^53).
+ bigint вмещает 9.2·10^18 minor units — достаточно для любой валюты.
− Для отчётов в major units — деление на `10^decimals` в SQL (хелпер-функция `core_minor_to_major(bigint, smallint)` не вводим, делаем в PHP/вьюхах).

## Альтернативы
- *`numeric(19,4)`* — отклонено: неоднозначность точности на валюту, строковые значения в PHP.
- *moneyphp/moneyphp* — равнозначно, выбран brick/money (уже в composer, иммутабельность, контексты).

## Addendum 2026-10-07 (Phase 2 implementation)
- VO lives at `Modules\Core\Domain\Money\Money`; `ofMinor(int, currency, ?scale)`, `of(decimal-string, currency)`, `allocate(list<int>)` (largest remainder). Arithmetic rejects currency **and scale** mismatches.
- Decimals per currency come from the `CurrencyProvider` contract (Core default = ISO 4217; Localization rebinds to `loc_currencies`). `MoneyCast` and Filament `MoneyColumn/MoneyEntry/MoneyInput` all use it.
