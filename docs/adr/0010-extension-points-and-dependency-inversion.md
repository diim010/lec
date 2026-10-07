# 0010. Точки расширения и инверсия зависимостей между модулями

- Статус: Accepted
- Дата: 2026-10-07
- Связано: 0001, 0007, 0009

## Контекст
Sales должен учитывать согласования B2B, кредитный лимит Finance и промо Marketing при оформлении заказа, но эти модули зависят от Sales (а не наоборот) и могут быть выключены. Клиентские доработки не должны требовать форка ядра.

## Решение
1. **Extension-контракт объявляет нижележащий модуль**, реализует вышележащий и регистрирует через тег контейнера в своём ServiceProvider. Отключённый модуль — нет реализации — точка расширения просто пуста.
   | Контракт (владелец) | Тег | Реализации |
   |---|---|---|
   | `Sales\Domain\Contracts\OrderPlacementGuard` | `sales.order.placement_guards` | `B2B\…\ApprovalGuard`, `Finance\…\CreditLimitGuard` |
   | `Sales\Domain\Contracts\CartAdjuster` | `sales.cart.adjusters` | `Marketing\…\PromotionAdjuster`, `Marketing\…\LoyaltyRedemptionAdjuster` |
   | `Sales\Domain\Contracts\ShippingRateProvider` | `sales.shipping.providers` | `Sales\…\TableRateProvider` (встроенный), клиентские |
   | `Sales\Domain\Contracts\PaymentGateway` | `sales.payment.gateways` | `ManualGateway` (MVP), клиентские (токены провайдера, PCI — данные карт не хранятся) |
   | `Catalog\Domain\Contracts\ConfigurationPricer` | binding (опц.) | `Pricing\…\PricingConfigurationPricer` |
   | `Catalog\Domain\Contracts\ConfigurationAvailability` | binding (опц.) | `Inventory\…\InventoryConfigurationAvailability` |
   | `Pricing\Domain\Contracts\PriceCalculationStage` | `pricing.calculation.stages` | встроенные стадии + `B2B\…\ContractPriceStage`, клиентские |
   | `Core\Domain\Contracts\ContextStep` | `commerce.context.steps` | Localization, Customer, B2B |
   | `Tax\Domain\Contracts\TaxCalculator` | binding | `BuiltInTaxCalculator`, адаптеры Avalara/TaxJar |
   | `Tax\Domain\Contracts\FiscalReceiptProvider` | binding (опц.) | клиентские |
   | `Localization\Domain\Contracts\ExchangeRateProvider` | `localization.rate_providers` | ЦБ РФ, ECB, Manual |
2. **Порядок** — свойство `priority(): int` у реализации; ядро сортирует по возрастанию.
3. **Решение guard'ов** — `GuardDecision::allow()`, `::requireApproval(string $reason, array $meta)`, `::hold(string $reason)`, `::deny(ProblemDetails)`. Итог: любой `deny` → заказ не создаётся (409); иначе `requireApproval` → статус `awaiting_approval`; `hold` → `hold_reason`.
4. **Pipeline** (`Illuminate\Pipeline`) для многошаговых расчётов: `PriceCalculationPipeline`, `ContextResolver`. Стадия получает мутабельный `PriceCalculation` DTO и `Closure $next`.
5. **CustomFields**: `core_custom_field_definitions` + JSONB `extra` в агрегатах; Filament-форма и API-ресурс подхватывают поля автоматически (`HasCustomFields`), валидация по определению.
6. **Обратные реакции** (Inventory на заказ и т.п.) — через интеграционные события по имени (0007), не через extension-контракты.

## Последствия
+ Граф модулей ацикличен, модули выключаемы, клиентские шаги вставляются без форка.
− Поведение распределено по реализациям — команда `module:extensions` выводит список зарегистрированных реализаций по тегам (для отладки).

## Альтернативы
- *Прямые вызовы B2B из Sales* — отклонено: цикл зависимостей, невозможность выключить B2B.
- *Только события (синхронные слушатели)* — отклонено: нет типизированного результата (allow/deny).
