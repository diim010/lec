# 0006. Налоговый движок: inclusive/exclusive, reverse charge, контракт `TaxCalculator`

- Статус: Accepted
- Дата: 2026-10-07
- Связано: 0003, 0009, 0010

## Контекст
Два обязательных сценария E2E: RU/RUB B2C с ценами *включая* НДС и EU/EUR B2B с ценами *без* НДС и reverse charge. Клиенты в США — sales tax по адресу через внешние сервисы (Avalara/TaxJar). Налог должен быть воспроизводим (снимок в строке документа).

## Решение
1. **Модель (модуль Tax)**: `TaxZone` (+ `tax_zone_members`: страна / регион / шаблон индекса), `TaxClass` (standard, reduced, zero, exempt, shipping), `TaxRate` (zone × class, `rate numeric(7,4)` в процентах, `is_compound`, `priority`, `valid_from/valid_to`; пересечения периодов запрещены exclusion-constraint), `TaxRule` (исключения: reverse_charge, exemption, rate_override, export_zero), `TaxExemptionCertificate`.
2. **Контракт** `Modules\Tax\Domain\Contracts\TaxCalculator::calculate(TaxableDocument $doc, CommerceContext $ctx): TaxResult`. Встроенная реализация `BuiltInTaxCalculator`; внешние — адаптеры, выбираются `TaxSettings::$calculator` (binding в контейнере). Ядро и Sales знают только контракт.
3. **Режим цен** (`tax_mode`: `inclusive` | `exclusive`) задаётся прайс-листом (fallback — канал) и попадает в `TaxableDocument::$priceMode`:
   - exclusive: `tax = round(net × rate)`, `gross = net + tax`;
   - inclusive: `net = round(gross / (1 + Σrate))`, `tax = gross − net` (сумма налога — остаток, гарантирует `net + tax = gross`).
   Compound-ставки применяются по возрастанию `priority` к базе, включающей предыдущие налоги.
4. **Порядок расчёта**: цены строк → скидки строк → распределение скидок на заказ по строкам (`Money::allocate`) → доставка как отдельная строка с `tax_class = shipping` (или класс, пропорциональный строкам — настройка) → определение зоны → правила → ставки → округление.
5. **Зона**: `TaxZoneResolver` по адресу из контекста; база адреса (`shipping` | `billing` | `origin`) — настройка канала `loc_channels.tax_address_basis`. Зона = самое специфичное совпадение (индекс > регион > страна), затем `priority`.
6. **Правила (`TaxRule`)** вычисляются до ставок, условия — JSONB:
   `{"customer_type": "business", "tax_id_status": "valid", "seller_country_ne_buyer": true, "both_in": "EU"}` → `action: {"type": "reverse_charge"}` ⇒ ставка 0, `reverse_charge = true`, в документ — `legal_note` («Reverse charge — Art. 196 Directive 2006/112/EC»). Освобождение по сертификату: активный `TaxExemptionCertificate` для customer/company и зоны.
7. **Округление**: `TaxSettings::$rounding` = `per_line` (по умолчанию) | `per_document` (налог по группам ставок с распределением на строки).
8. **Снимок**: каждая строка заказа/счёта/котировки хранит `tax_snapshot jsonb`:
   `[{"rate_id": 12, "code": "RU_VAT_20", "name": {"ru":"НДС 20%"}, "rate": "20.0000", "compound": false, "base_amount": "83333", "tax_amount": "16667", "rule_id": null, "reverse_charge": false}]`, а документ — `tax_summary jsonb` (группировка по ставкам) и `tax_mode`.
9. **Проверка налоговых ID**: контракт `TaxIdValidator` (VIES для EU VAT, ИНН — контрольная сумма + опционально ФНС), вызывается асинхронно из B2B; результат (`tax_id_status`) хранится в `b2b_companies` и подаётся в `TaxableDocument::$customer`.
10. **Фискализация**: контракт `FiscalReceiptProvider` (54-ФЗ и т.п.) — реализации только клиентские; ядро вызывает его на `sales.payment.captured`, если binding существует.

## Последствия
+ Смена налоговой логики/провайдера — без изменений Sales/Finance.
+ Матрица тестов (inclusive/exclusive × B2C/B2B × reverse charge × скидка) — на чистом домене без БД (`TaxableDocument` → `TaxResult`).
− Ставки должны быть заведены администратором; сидеры содержат RU (20/10/0) и EU-демо (DE 19/7, FR 20/5.5).

## Альтернативы
- *Налог как модификатор PriceCalculationPipeline* — отклонено: налог зависит от всего документа (доставка, распределение скидок, reverse charge).
- *Только внешний сервис* — отклонено: нужна офлайн-работа и РФ-сценарий без зарубежных API.
