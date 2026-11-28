# Публичные контракты модулей и доменные события

Публичный API модуля = `Domain/Contracts/*` + DTO в `Application/Data/*` (laravel-data, `final`, только скаляры/VO Core; так требуют код, deptrac и [03-module-system.md](../development/03-module-system.md)) + схемы интеграционных событий (ADR 0001, 0007, 0010). Всё остальное — internal и недоступно другим модулям (deptrac).

Общие правила сигнатур:
- Идентификаторы между модулями — `int` (внутренний id). ULID — только для API/webhooks.
- Методы чтения возвращают DTO или `null`; методы-команды возвращают DTO-результат и бросают доменные исключения, реализующие `ProvidesProblemDetails`.
- Всё, что зависит от канала/валюты/клиента, принимает `CommerceContext $ctx` (ADR 0009).
- Коллекции — `Illuminate\Support\Collection<int, Dto>` или `list<Dto>` в PHPDoc.

---

## Core (Shared Kernel)

```php
namespace Modules\Core\Domain\Contracts;

interface ModuleContract
{
    public function name(): string;                       // 'catalog'
    public function routes(): void;                       // регистрирует store/admin группы
    public function filamentPlugin(string $panelId): ?\Filament\Contracts\Plugin; // 'admin' | 'portal'
    /** @return list<string> 'catalog.products.read', ... */
    public function permissions(): array;
    /** @return list<\Filament\Navigation\NavigationGroup> */
    public function navigationGroups(): array;
    /** @return list<class-string<\Spatie\LaravelSettings\Settings>> */
    public function settings(): array;
}

interface ContextResolver
{
    public function resolve(\Modules\Core\Domain\Context\ContextInput $input): \Modules\Core\Domain\Context\CommerceContext;
}

interface ContextStep   // тег commerce.context.steps
{
    public function priority(): int;
    public function handle(\Modules\Core\Domain\Context\ContextBuilder $builder, \Closure $next): \Modules\Core\Domain\Context\ContextBuilder;
}

interface SequenceGenerator
{
    /** Вызывать внутри транзакции документа. */
    public function next(string $sequence): string;      // 'sales.order' → 'SO-2026-000123'
}

interface SlugRegistry
{
    /** @param array<string,string> $slugs locale => slug; бросает SlugTaken */
    public function sync(string $entityType, int $entityId, array $slugs): void;
    public function resolve(string $entityType, string $locale, string $slug): ?int;
}

interface OutboxPublisher
{
    /** Записывает событие в core_outbox_messages в текущей транзакции. */
    public function publish(\Modules\Core\Domain\Events\IntegrationEvent $event): void;
}

interface CustomFieldRegistry
{
    /** @return list<\Modules\Core\Application\DTO\CustomFieldDefinitionData> */
    public function for(string $entity): array;
    /** @param array<string,mixed> $values @return array<string,mixed> validated */
    public function validate(string $entity, array $values): array;
}
```

```php
namespace Modules\Core\Domain\Events;

interface IntegrationEvent
{
    public static function name(): string;              // 'sales.order.placed'
    public static function version(): int;               // 1
    public static function webhookAlias(): ?string;      // 'order.placed' | null (не публикуется наружу)
    public function aggregateType(): string;             // 'sales.order'
    public function aggregateId(): int;
    public function aggregateUlid(): ?string;
    public function aggregateVersion(): ?int;
    /** @return array<string,mixed> схема data */
    public function payload(): array;
}

#[\Attribute(\Attribute::TARGET_CLASS)]
final class ConsumesEvent
{
    public function __construct(public string $name, public int $version = 1, public string $queue = 'events') {}
}

interface EventConsumer
{
    /** Вызывается внутри транзакции; запись в core_inbox делает инфраструктура. */
    public function handle(\Modules\Core\Application\DTO\EventEnvelope $envelope): void;
}
```

Value Objects Core: `Money`, `Quantity` (`numeric` строкой + `uomCode`), `Sku`, `Address`, `TaxMode` (enum `inclusive|exclusive`), `Percentage`, `ExchangeRateSnapshot` (`from`, `to`, `rate` string, `source`, `at`), `ProblemDetails`.

---

## Identity

```php
namespace Modules\Identity\Domain\Contracts;

interface UserDirectory
{
    public function find(int $userId): ?\Modules\Identity\Application\DTO\UserData; // id, ulid, type, name, email, locale, timezone, isActive
    public function findByEmail(string $email): ?\Modules\Identity\Application\DTO\UserData;
    /** Создание учётки покупателя/сотрудника компании (вызывают Customer, B2B). */
    public function createCustomerUser(string $name, string $email, ?string $password, ?string $locale): \Modules\Identity\Application\DTO\UserData;
    public function can(int $userId, string $permission): bool;
}

interface TokenIssuer
{
    /** @param list<string> $abilities ⊆ права пользователя */
    public function issue(int $userId, string $name, array $abilities, ?\DateTimeInterface $expiresAt): \Modules\Identity\Application\DTO\IssuedTokenData; // plainText показывается один раз
    public function revoke(int $tokenId): void;
}
```

---

## Localization

```php
namespace Modules\Localization\Domain\Contracts;

use Modules\Core\Domain\ValueObjects\Money;

interface CurrencyDirectory
{
    public function get(string $code): \Modules\Localization\Application\DTO\CurrencyData; // code, decimals, roundingMode, cashRoundingStep, symbol, isActive
    public function base(): string;
    /** @return list<CurrencyData> */
    public function active(): array;
}

interface ExchangeRateRepository
{
    /** @throws \Modules\Localization\Domain\Exceptions\ExchangeRateNotFound */
    public function rateAt(string $from, string $to, ?\DateTimeInterface $at = null): \Modules\Core\Domain\ValueObjects\ExchangeRateSnapshot;
}

interface CurrencyConverter
{
    public function convert(Money $money, string $to, ?\DateTimeInterface $at = null): \Modules\Localization\Application\DTO\ConversionResult; // money, snapshot
    /** Конвертация с фиксированным снимком (повторяемость документа). */
    public function convertWith(Money $money, \Modules\Core\Domain\ValueObjects\ExchangeRateSnapshot $rate): Money;
    public function round(Money $money, bool $cash = false): Money;
}

interface ExchangeRateProvider  // тег localization.rate_providers
{
    public function source(): string;                    // 'cbr' | 'ecb' | 'manual'
    /** @param list<string> $quotes @return list<\Modules\Localization\Application\DTO\FetchedRateData> */
    public function fetch(string $base, array $quotes, \DateTimeInterface $date): array;
}

interface LocaleDirectory
{
    public function default(): string;
    /** @return list<string> */
    public function active(): array;
    /** @return list<string> цепочка fallback: ['de-AT','de','en'] */
    public function fallbackChain(string $locale): array;
}

interface ChannelDirectory
{
    public function find(int $channelId): ?\Modules\Localization\Application\DTO\ChannelData; // id, code, type, defaultLocale, locales, defaultCurrency, currencies, taxMode, taxAddressBasis, countryCodes, originAddress
    public function findByCode(string $code): ?\Modules\Localization\Application\DTO\ChannelData;
    public function findByHostname(string $host): ?\Modules\Localization\Application\DTO\ChannelData;
    public function default(): \Modules\Localization\Application\DTO\ChannelData;
}

interface CountryDirectory
{
    public function get(string $code): \Modules\Localization\Application\DTO\CountryData; // code, name, isEu, addressFormat
    public function validateAddress(\Modules\Core\Domain\ValueObjects\Address $address): \Modules\Core\Application\DTO\ValidationResult;
}

interface UnitConverter
{
    public function convert(\Modules\Core\Domain\ValueObjects\Quantity $qty, string $toUom): \Modules\Core\Domain\ValueObjects\Quantity;
}
```

---

## Tax

```php
namespace Modules\Tax\Domain\Contracts;

interface TaxCalculator   // binding: BuiltInTaxCalculator | AvalaraTaxCalculator | ...
{
    public function calculate(\Modules\Tax\Application\DTO\TaxableDocument $doc, \Modules\Core\Domain\Context\CommerceContext $ctx): \Modules\Tax\Application\DTO\TaxResult;
}

interface TaxZoneResolver
{
    /** @return list<\Modules\Tax\Application\DTO\TaxZoneData> по убыванию специфичности */
    public function resolve(\Modules\Core\Domain\ValueObjects\Address $address): array;
}

interface TaxClassDirectory
{
    public function find(int $id): ?\Modules\Tax\Application\DTO\TaxClassData;
    public function findByCode(string $code): ?\Modules\Tax\Application\DTO\TaxClassData;
    public function default(): \Modules\Tax\Application\DTO\TaxClassData;
}

interface TaxIdValidator
{
    public function validate(string $countryCode, string $taxId): \Modules\Tax\Application\DTO\TaxIdValidationResult; // status valid|invalid|unavailable, name, address, raw
}

interface FiscalReceiptProvider   // опционально, клиентская реализация
{
    public function register(\Modules\Tax\Application\DTO\FiscalReceiptData $receipt): \Modules\Tax\Application\DTO\FiscalReceiptResult;
}
```

DTO:
- `TaxableDocument`: `TaxMode $priceMode`, `string $currency`, `list<TaxableLine> $lines`, `?TaxableLine $shipping`, `TaxCustomerData $customer` (`type person|business`, `?taxId`, `taxIdStatus`, `customerGroupId`, `?companyId`, `?customerId`), `Address $destination`, `?Address $origin`, `CarbonImmutable $date`.
- `TaxableLine`: `string $key` (line id/ulid), `string $taxClassCode`, `Money $amount` (net или gross по `priceMode`, уже после скидки строки), `Money $discount` (распределённая скидка документа), `string $quantity`.
- `TaxResult`: `Money $taxTotal`, `Money $netTotal`, `Money $grossTotal`, `array<string, LineTaxResult> $lines` (net, tax, gross, `list<AppliedTax>`), `list<TaxSummaryRow> $summary`, `list<array<string,string>> $legalNotes`, `bool $reverseCharge`.
- `AppliedTax`: `rateId`, `code`, `name` (array), `rate` (string), `compound`, `base` (Money), `amount` (Money), `?ruleId`, `reverseCharge` — сериализуется в `tax_snapshot`.

---

## Customer

```php
namespace Modules\Customer\Domain\Contracts;

interface CustomerDirectory
{
    public function find(int $customerId): ?\Modules\Customer\Application\DTO\CustomerData; // id, ulid, userId, groupId, type, email, firstName, lastName, phone, locale, currency, taxId, acceptsMarketing, isActive
    public function findByUserId(int $userId): ?\Modules\Customer\Application\DTO\CustomerData;
    public function findByEmail(string $email): ?\Modules\Customer\Application\DTO\CustomerData;
    /** @return list<\Modules\Customer\Application\DTO\AddressData> */
    public function addresses(int $customerId): array;
    public function defaultAddress(int $customerId, string $type /* billing|shipping */): ?\Modules\Customer\Application\DTO\AddressData;
}

interface CustomerGroupDirectory
{
    public function find(int $groupId): ?\Modules\Customer\Application\DTO\CustomerGroupData;
    public function default(): \Modules\Customer\Application\DTO\CustomerGroupData;
}

interface CustomerRegistrar
{
    /** Найти или создать клиента (гостевой checkout, B2B-сотрудник). Идемпотентно по email. */
    public function ensure(\Modules\Customer\Application\DTO\EnsureCustomerData $data): \Modules\Customer\Application\DTO\CustomerData;
    public function changeGroup(int $customerId, int $groupId): void;
}
```

---

## Catalog

```php
namespace Modules\Catalog\Domain\Contracts;

interface ProductCatalog
{
    public function findVariant(int $variantId): ?\Modules\Catalog\Application\DTO\VariantData; // id, ulid, productId, productUlid, sku, name(array), productType, taxClassId, uomCode, weightGrams, isActive, isSellable, optionValueIds
    /** @param list<int> $variantIds @return array<int, VariantData> */
    public function findVariants(array $variantIds): array;
    public function findVariantBySku(string $sku): ?\Modules\Catalog\Application\DTO\VariantData;
    public function findProduct(int $productId): ?\Modules\Catalog\Application\DTO\ProductSummaryData; // id, ulid, type, status, sku, name, brandId, categoryIds, taxClassId
    /** Для правил цен/промо: категории товара вместе с предками. @return list<int> */
    public function categoryIdsWithAncestors(int $productId): array;
    /** @return list<int> */
    public function descendantCategoryIds(int $categoryId): array;
}

interface ConfigurationResolver
{
    /**
     * Валидирует выбор опций по OptionRule, находит вариант, считает цену через Pricing,
     * вес, доступность (Inventory). Не бросает на ошибках выбора — возвращает их в результате.
     */
    public function resolve(int $productId, \Modules\Catalog\Application\DTO\ConfigurationInput $input, \Modules\Core\Domain\Context\CommerceContext $ctx): \Modules\Catalog\Application\DTO\ResolvedConfiguration;
}
```
- `ConfigurationInput`: `array<string, scalar|list<scalar>|UploadedFileRef> $selections` (ключ — `option.code`), `string $quantity`.
- `ResolvedConfiguration`: `bool $isValid`, `?int $variantId`, `?string $sku`, `list<SelectedOption> $options` (code, label, value, valueLabel, `?Money $priceModifier`), `list<OptionError> $errors` (option, code, message), `array<string, OptionState> $optionStates` (visible/required/allowedValues — для UI), `?Money $unitPrice`, `?Money $compareAtPrice`, `int $weightGrams`, `?AvailabilityData $availability`, `string $configurationHash`.

> Зависимость: Catalog не зависит от Pricing/Inventory. `ConfigurationResolver` объявлен в Catalog, а цену и доступность получает через собственные extension-контракты `Catalog\Domain\Contracts\ConfigurationPricer` и `ConfigurationAvailability` (реализуют Pricing и Inventory; при выключенных модулях — `null`). Это сохраняет граф ацикличным (ADR 0010).

```php
interface ConfigurationPricer        // реализует Pricing
{
    public function price(int $variantId, string $quantity, array $optionModifiers, \Modules\Core\Domain\Context\CommerceContext $ctx): \Modules\Catalog\Application\DTO\ConfigurationPrice; // unit, compareAt
}
interface ConfigurationAvailability  // реализует Inventory
{
    public function availability(int $variantId, string $quantity, \Modules\Core\Domain\Context\CommerceContext $ctx): \Modules\Catalog\Application\DTO\AvailabilityData; // available qty, inStock, backorderable
}
```

---

## Pricing

```php
namespace Modules\Pricing\Domain\Contracts;

interface PriceResolver
{
    public function price(\Modules\Pricing\Application\DTO\PriceRequest $request, \Modules\Core\Domain\Context\CommerceContext $ctx): \Modules\Pricing\Application\DTO\PriceResult;
    /** @param list<PriceRequest> $requests @return array<string, PriceResult> по PriceRequest::$key */
    public function priceMany(array $requests, \Modules\Core\Domain\Context\CommerceContext $ctx): array;
}

interface PriceListResolver
{
    public function resolve(\Modules\Core\Domain\Context\CommerceContext $ctx): \Modules\Pricing\Application\DTO\PriceListData; // id, code, type, currency, taxMode
}

interface PriceCalculationStage   // тег pricing.calculation.stages
{
    public function priority(): int;
    public function handle(\Modules\Pricing\Application\DTO\PriceCalculation $calculation, \Closure $next): \Modules\Pricing\Application\DTO\PriceCalculation;
}

interface PriceListAdmin
{
    /** Назначение прайс-листа компании (используется B2B при активации контракта). */
    public function assign(int $priceListId, \Modules\Pricing\Application\DTO\AssignmentScope $scope, int $priority = 0): void;
    public function unassign(int $priceListId, \Modules\Pricing\Application\DTO\AssignmentScope $scope): void;
}
```
- `PriceRequest`: `string $key`, `int $variantId`, `string $quantity`, `list<OptionModifier> $modifiers` (`fixed` с `array<string,string>` суммами по валютам или `percent`).
- `PriceResult`: `Money $unitPrice`, `Money $originalUnitPrice`, `?Money $compareAtPrice`, `TaxMode $taxMode`, `int $priceListId`, `list<AppliedPriceRule> $appliedRules`, `bool $converted` (авто-конвертация), `?ExchangeRateSnapshot $rate`.
- Встроенные стадии pipeline: `BasePriceStage` (10) → `TierPriceStage` (20) → `OptionModifiersStage` (30) → `PriceRulesStage` (40) → `CurrencyFallbackStage` (50) → `RoundingStage` (90).

---

## Inventory

```php
namespace Modules\Inventory\Domain\Contracts;

interface StockAvailability
{
    public function forVariant(int $variantId, \Modules\Core\Domain\Context\CommerceContext $ctx): \Modules\Inventory\Application\DTO\AvailabilityData; // available, onHand, reserved, backorderable, perWarehouse
    /** @param list<int> $variantIds @return array<int, AvailabilityData> */
    public function forVariants(array $variantIds, \Modules\Core\Domain\Context\CommerceContext $ctx): array;
    /** Синхронная проверка перед размещением заказа. @param array<int,string> $quantities variantId => qty */
    public function canFulfil(array $quantities, \Modules\Core\Domain\Context\CommerceContext $ctx): \Modules\Inventory\Application\DTO\FulfilmentCheck; // ok, shortages
}

interface StockLedger
{
    public function receive(\Modules\Inventory\Application\DTO\StockReceiptData $data): \Modules\Inventory\Application\DTO\MovementData;  // warehouseId, variantId, qty, unitCost, referenceType, referenceId
    public function ship(\Modules\Inventory\Application\DTO\StockIssueData $data): \Modules\Inventory\Application\DTO\MovementData;        // потребляет резерв
    public function adjust(\Modules\Inventory\Application\DTO\StockAdjustmentData $data): \Modules\Inventory\Application\DTO\MovementData;
    public function transfer(int $fromWarehouseId, int $toWarehouseId, int $variantId, string $qty, ?string $reason): array;   // [out, in]
}

interface ReservationService
{
    /** Идемпотентно по (sourceType, sourceLineId). Частичный резерв запрещён: всё или ничего на документ. */
    public function reserve(\Modules\Inventory\Application\DTO\ReservationRequest $request): \Modules\Inventory\Application\DTO\ReservationResult; // ok, reservations, shortages
    public function release(string $sourceType, int $sourceId, ?string $reason = null): void;
    public function consume(string $sourceType, int $sourceLineId, string $qty): void;
}

interface WarehouseDirectory
{
    public function find(int $warehouseId): ?\Modules\Inventory\Application\DTO\WarehouseData;
    /** @return list<WarehouseData> по приоритету канала */
    public function forChannel(int $channelId): array;
}
```

---

## Sales

```php
namespace Modules\Sales\Domain\Contracts;

interface OrderReader
{
    public function find(int $orderId): ?\Modules\Sales\Application\DTO\OrderData;     // шапка + lines + суммы (Money) + снимки
    public function findByUlid(string $ulid): ?\Modules\Sales\Application\DTO\OrderData;
    public function status(int $orderId): ?\Modules\Sales\Domain\Enums\OrderStatus;
    /** Неоплаченные подтверждённые заказы компании (кредитная экспозиция). */
    public function openAmountForCompany(int $companyId, string $currency): \Modules\Core\Domain\ValueObjects\Money;
}

interface OrderLifecycle
{
    public function approve(int $orderId, int $actorUserId, ?string $comment = null): void;      // awaiting_approval → pending/confirmed
    public function reject(int $orderId, int $actorUserId, string $reason): void;                // → cancelled
    public function hold(int $orderId, string $holdReason): void;
    public function releaseHold(int $orderId): void;
    public function cancel(int $orderId, string $reason, ?int $actorUserId = null): void;
}

interface OrderFactory
{
    /** Конвертация котировки B2B; цены берутся из котировки, налог пересчитывается только при изменении адреса. */
    public function fromQuote(\Modules\Sales\Application\DTO\QuoteToOrderData $data, \Modules\Core\Domain\Context\CommerceContext $ctx): \Modules\Sales\Application\DTO\OrderData;
}

// --- extension points (ADR 0010) ---

interface OrderPlacementGuard          // тег sales.order.placement_guards
{
    public function priority(): int;
    public function check(\Modules\Sales\Application\DTO\OrderDraft $draft, \Modules\Core\Domain\Context\CommerceContext $ctx): \Modules\Sales\Application\DTO\GuardDecision;
}

interface CartAdjuster                 // тег sales.cart.adjusters
{
    public function priority(): int;
    /** @return list<\Modules\Sales\Application\DTO\Adjustment> скидки строк/заказа/доставки, с источником (promotion_id, coupon) */
    public function adjust(\Modules\Sales\Application\DTO\CartSnapshot $cart, \Modules\Core\Domain\Context\CommerceContext $ctx): array;
}

interface ShippingRateProvider         // тег sales.shipping.providers
{
    /** @return list<\Modules\Sales\Application\DTO\ShippingRateData> */
    public function rates(\Modules\Sales\Application\DTO\CartSnapshot $cart, \Modules\Core\Domain\Context\CommerceContext $ctx): array;
}

interface PaymentGateway               // тег sales.payment.gateways
{
    public function code(): string;
    public function initiate(\Modules\Sales\Application\DTO\PaymentIntentData $intent): \Modules\Sales\Application\DTO\PaymentInitResult; // redirect URL / client token
    public function capture(int $paymentId, \Modules\Core\Domain\ValueObjects\Money $amount): \Modules\Sales\Application\DTO\GatewayResult;
    public function refund(int $paymentId, \Modules\Core\Domain\ValueObjects\Money $amount, string $reason): \Modules\Sales\Application\DTO\GatewayResult;
    public function handleWebhook(\Illuminate\Http\Request $request): \Modules\Sales\Application\DTO\GatewayResult;
}
```
- `OrderDraft`: `channelId`, `?customerId`, `?companyId`, `?userId`, `currency`, `Money $total`, `list<DraftLine>` (variantId, qty, unitPrice, total), адреса.
- `GuardDecision`: `allow()`, `requireApproval(string $reason, array $meta)`, `hold(string $reason)`, `deny(ProblemDetails $problem)`.

---

## Finance

```php
namespace Modules\Finance\Domain\Contracts;

interface InvoiceService
{
    /** Идемпотентно: повторный вызов для заказа возвращает существующий счёт. */
    public function issueForOrder(int $orderId): \Modules\Finance\Application\DTO\InvoiceData;
    public function creditNoteForOrder(int $orderId, ?string $reason = null): ?\Modules\Finance\Application\DTO\InvoiceData;
    public function voidForOrder(int $orderId, string $reason): void;
    public function find(int $invoiceId): ?\Modules\Finance\Application\DTO\InvoiceData;
}

interface CreditService
{
    public function limit(int $companyId): ?\Modules\Finance\Application\DTO\CreditLimitData;   // limit Money, onExceed, isBlocked
    public function exposure(int $companyId): \Modules\Finance\Application\DTO\CreditExposureData; // used, available, openInvoices, holds
    public function check(int $companyId, \Modules\Core\Domain\ValueObjects\Money $amount): \Modules\Finance\Application\DTO\CreditDecision; // ok | exceeds(onExceed)
    public function setLimit(int $companyId, \Modules\Core\Domain\ValueObjects\Money $limit, string $onExceed, int $actorUserId): void;
}

interface PaymentRecorder
{
    public function recordFromSalesPayment(int $salesPaymentId): \Modules\Finance\Application\DTO\FinancePaymentData; // + авто-аллокация на счёт заказа
}
```
Finance регистрирует `CreditLimitGuard implements Sales\…\OrderPlacementGuard` (priority 20).

---

## B2B

```php
namespace Modules\B2B\Domain\Contracts;

interface CompanyDirectory
{
    public function find(int $companyId): ?\Modules\B2B\Application\DTO\CompanyData; // id, ulid, name, legalName, taxId, taxIdStatus, countryCode, customerGroupId, currency, paymentTermsDays, status
    /** @return list<\Modules\B2B\Application\DTO\CompanyMembershipData> companyId, role, spendingLimit */
    public function membershipsOf(int $userId): array;
    public function activeContract(int $companyId): ?\Modules\B2B\Application\DTO\ContractData;
    public function defaultAddress(int $companyId, string $type): ?\Modules\Core\Domain\ValueObjects\Address;
}

interface ApprovalService
{
    public function evaluate(string $subjectType, int $companyId, \Modules\Core\Domain\ValueObjects\Money $amount, int $requestedByUserId): \Modules\B2B\Application\DTO\ApprovalEvaluation; // required, ruleIds
    public function decide(int $requestId, int $approverUserId, bool $approve, ?string $comment): \Modules\B2B\Application\DTO\ApprovalRequestData;
}

interface QuoteService
{
    public function convertToOrder(int $quoteId, int $actorUserId): int; // orderId, через Sales\OrderFactory
}
```
B2B регистрирует `ApprovalGuard implements Sales\…\OrderPlacementGuard` (priority 10), `CompanyContextStep implements Core\…\ContextStep`.

---

## Procurement

```php
namespace Modules\Procurement\Domain\Contracts;

interface SupplierDirectory
{
    public function find(int $supplierId): ?\Modules\Procurement\Application\DTO\SupplierData;
    public function preferredFor(int $variantId): ?\Modules\Procurement\Application\DTO\SupplierProductData;
}

interface ReplenishmentPlanner
{
    /** Черновики PO по низким остаткам (вызывается по событию inventory.stock.low или вручную). @return list<int> purchaseOrderIds */
    public function draftForLowStock(int $warehouseId, array $variantIds): array;
}
```
Проведение приёмки (`PostGoodsReceipt` Action) вызывает `Inventory\StockLedger::receive()` **в той же транзакции** (Procurement зависит от Inventory).

---

## Marketing

> **Статус (2026-11-28):** ниже — целевые контракты. Фактически реализован только `SegmentMembership` (`EloquentSegmentMembership`); `CouponValidator`, `LoyaltyService` и `PromotionAdjuster` пока не реализованы (модуля Sales нет). Канонический расчёт сейчас — `Application\Actions\EvaluatePromotions`; подробности — [../development/09-marketing-module.md](../development/09-marketing-module.md).

```php
namespace Modules\Marketing\Domain\Contracts;

interface CouponValidator
{
    public function validate(string $code, \Modules\Core\Domain\Context\CommerceContext $ctx, ?int $customerId): \Modules\Marketing\Application\DTO\CouponValidationResult; // valid, promotionId, reason
}

interface LoyaltyService
{
    public function account(int $customerId): ?\Modules\Marketing\Application\DTO\LoyaltyAccountData; // balance, pending, tier, pointValue Money
    /** Конвертация баллов в скидку для корзины (используется LoyaltyRedemptionAdjuster). */
    public function quoteRedemption(int $customerId, int $points, string $currency): \Modules\Core\Domain\ValueObjects\Money;
}

interface SegmentMembership
{
    /** @return list<int> segmentIds */
    public function segmentsOf(int $customerId): array;
}
```
Marketing регистрирует `PromotionAdjuster` и `LoyaltyRedemptionAdjuster implements Sales\…\CartAdjuster`.

---

## Интеграционные события

Envelope — ADR 0007. В таблице — только `data`. Все суммы — объект Money `{"amount":"…","currency":"…"}`. `*_id` — внутренние (удаляются из webhook-payload), `*_ulid` — публичные.

| Событие (v1) | Webhook alias | Публикует при | data |
|---|---|---|---|
| `localization.exchange_rate.updated` | — | загрузка курсов | `base`, `quote`, `rate`, `source`, `valid_from` |
| `customer.customer.registered` | `customer.created` | регистрация / ensure | `customer_id`, `customer_ulid`, `user_id`, `group_id`, `email`, `type` |
| `customer.customer.group_changed` | — | смена группы | `customer_id`, `from_group_id`, `to_group_id` |
| `customer.customer.anonymized` | — | 152-ФЗ/GDPR | `customer_id`, `customer_ulid` |
| `catalog.product.published` | `product.published` | статус → active | `product_id`, `product_ulid`, `sku`, `variant_ids` |
| `catalog.product.archived` | `product.archived` | статус → archived | `product_id`, `product_ulid` |
| `catalog.variants.generated` | — | VariantGenerator | `product_id`, `created_variant_ids`, `deactivated_variant_ids` |
| `catalog.variant.deleted` | — | soft delete | `variant_id`, `product_id`, `sku` |
| `pricing.price.changed` | `price.changed` | изменение цены | `price_list_id`, `variant_id`, `sku`, `old`, `new`, `min_quantity` |
| `inventory.stock.changed` | `stock.changed` | любое движение | `warehouse_id`, `variant_id`, `sku`, `on_hand`, `reserved`, `available`, `movement_id`, `movement_type` |
| `inventory.stock.low` | `stock.low` | available ≤ threshold (переход через порог) | `warehouse_id`, `variant_id`, `sku`, `available`, `threshold` |
| `inventory.reservation.created` | — | резерв по документу | `source_type`, `source_id`, `reservations: [{line_id, warehouse_id, variant_id, quantity}]` |
| `inventory.reservation.failed` | — | нехватка | `source_type`, `source_id`, `shortages: [{line_id, variant_id, requested, available}]` |
| `inventory.reservation.released` | — | отмена/истечение | `source_type`, `source_id`, `reason` |
| `sales.order.placed` | `order.placed` | PlaceOrder | см. ниже |
| `sales.order.awaiting_approval` | `order.awaiting_approval` | guard requireApproval | `order_id`, `order_ulid`, `company_id`, `placed_by_user_id`, `total`, `reasons`, `rule_ids` |
| `sales.order.confirmed` | `order.confirmed` | переход → confirmed | `order_id`, `order_ulid`, `number`, `company_id`, `customer_id`, `total` |
| `sales.order.cancelled` | `order.cancelled` | → cancelled | `order_id`, `order_ulid`, `number`, `reason`, `previous_status` |
| `sales.order.fulfilled` | `order.fulfilled` | все строки отгружены | `order_id`, `order_ulid`, `shipment_ids` |
| `sales.order.completed` | `order.completed` | → completed | `order_id`, `order_ulid`, `customer_id`, `total`, `base_total` |
| `sales.payment.captured` | `payment.captured` | capture | `payment_id`, `payment_ulid`, `order_id`, `amount`, `base_amount`, `method`, `gateway` |
| `sales.payment.refunded` | `payment.refunded` | refund | `payment_id`, `order_id`, `refund_id`, `amount` |
| `sales.shipment.shipped` | `shipment.shipped` | отгрузка | `shipment_id`, `shipment_ulid`, `order_id`, `warehouse_id`, `lines: [{order_line_id, variant_id, quantity}]`, `tracking_number` |
| `sales.cart.abandoned` | — | планировщик (нет активности N ч) | `cart_id`, `customer_id`, `total`, `channel_id` |
| `finance.invoice.issued` | `invoice.issued` | выставление | `invoice_id`, `invoice_ulid`, `number`, `order_id`, `company_id`, `customer_id`, `total`, `due_date` |
| `finance.invoice.paid` | `invoice.paid` | balance = 0 | `invoice_id`, `invoice_ulid`, `order_id`, `paid_at` |
| `finance.invoice.overdue` | `invoice.overdue` | планировщик | `invoice_id`, `company_id`, `balance`, `due_date` |
| `finance.credit.limit_exceeded` | — | check() > limit | `company_id`, `limit`, `exposure`, `order_id` |
| `b2b.company.tax_id_verified` | — | результат VIES/ИНН | `company_id`, `tax_id`, `status` |
| `b2b.approval.requested` | `approval.requested` | создание запроса | `request_id`, `company_id`, `subject_type`, `subject_id`, `amount`, `approver_user_ids` |
| `b2b.approval.approved` | `approval.approved` | достигнут кворум | `request_id`, `subject_type`, `subject_id` |
| `b2b.approval.rejected` | `approval.rejected` | отказ | `request_id`, `subject_type`, `subject_id`, `comment` |
| `b2b.quote.sent` | `quote.sent` | отправка клиенту | `quote_id`, `quote_ulid`, `company_id`, `total`, `valid_until` |
| `b2b.quote.accepted` | `quote.accepted` | клиент принял | `quote_id`, `quote_ulid`, `company_id`, `total` |
| `b2b.quote.converted` | — | → заказ | `quote_id`, `order_id` |
| `procurement.purchase_order.submitted` | `purchase_order.submitted` | отправка | `purchase_order_id`, `supplier_id`, `total` |
| `procurement.goods_receipt.posted` | — | проведение | `goods_receipt_id`, `purchase_order_id`, `warehouse_id`, `lines: [{variant_id, quantity}]` |
| `marketing.promotion.redeemed` | — | фиксация промо | `promotion_id`, `coupon_id`, `order_id`, `discount` |
| `marketing.loyalty.points_earned` | `loyalty.points_earned` | начисление | `account_id`, `customer_id`, `points`, `status`, `source_type`, `source_id` |
| `marketing.loyalty.points_redeemed` | — | списание | `account_id`, `customer_id`, `points`, `order_id` |

### `sales.order.placed` v1 — data
```jsonc
{
  "order_id": 123, "order_ulid": "01J9Z…", "number": "SO-2026-000123",
  "status": "pending",                       // или "awaiting_approval"
  "hold_reason": null,
  "channel_id": 1, "customer_id": 55, "company_id": 7, "customer_group_id": 2, "placed_by_user_id": 91,
  "locale": "en", "currency": "EUR", "base_currency": "RUB", "exchange_rate": "98.12345678",
  "tax_mode": "exclusive", "reverse_charge": true,
  "subtotal": {"amount": "120000", "currency": "EUR"},
  "discount": {"amount": "12000",  "currency": "EUR"},
  "shipping": {"amount": "1500",   "currency": "EUR"},
  "tax":      {"amount": "0",      "currency": "EUR"},
  "total":    {"amount": "109500", "currency": "EUR"},
  "base_total": {"amount": "10744518", "currency": "RUB"},
  "coupon_codes": ["B2B10"],
  "applied_promotions": [{"promotion_id": 3, "coupon_id": 8, "discount": {"amount": "12000", "currency": "EUR"}}],
  "loyalty_points_redeemed": 0,
  "lines": [
    {"line_id": 901, "line_ulid": "01J9Z…", "variant_id": 3301, "product_id": 410, "sku": "MUG-RED-L",
     "quantity": "10.0000", "uom": "pcs",
     "unit_price": {"amount": "12000", "currency": "EUR"},
     "total": {"amount": "108000", "currency": "EUR"}}
  ],
  "shipping_address": {"country_code": "DE", "region_code": "BE", "postcode": "10115", "city": "Berlin"},
  "placed_at": "2026-10-07T10:00:00.000000Z"
}
```

### Подписчики (`#[ConsumesEvent]`)

| Событие | Потребитель (модуль → consumer) | Действие |
|---|---|---|
| `sales.order.placed` | Inventory → `inventory.reserve_for_order` | `ReservationService::reserve()` (Inventory не зависит от Sales и статус не перечитывает — см. «Сбои») |
| `sales.order.placed` | Finance → `finance.on_order_placed` | при `company_id` — `fin_credit_holds` (active); если `FinanceSettings::$invoiceOn = placed` и статус ≠ awaiting_approval — `issueForOrder()` |
| `sales.order.placed` | Marketing → `marketing.on_order_placed` | `mkt_promotion_redemptions` + `times_used++`; loyalty `earn` со статусом `pending` |
| `sales.order.confirmed` | Finance → `finance.on_order_confirmed` | `issueForOrder()` при `invoiceOn = confirmed` (дефолт) |
| `sales.order.cancelled` | Finance | release hold; void счёта (если не оплачен) или credit note |
| `sales.order.cancelled` | Marketing | redemption → reverted, `times_used--`; loyalty `revert` |
| `sales.order.completed` | Marketing | pending → available баллы (с учётом `available_at`) |
| `sales.shipment.shipped` | Inventory | `StockLedger::ship()` (consume резерва) |
| `sales.payment.captured` | Finance | `PaymentRecorder::recordFromSalesPayment()` + аллокация |
| `inventory.reservation.created` | Sales → `sales.on_reserved` | если статус `pending` и нет hold → `confirmed` (при `SalesSettings::$autoConfirm`) |
| `inventory.reservation.failed` | Sales | `hold('insufficient_stock')` + уведомление в панели |
| `inventory.stock.low` | Procurement | `ReplenishmentPlanner::draftForLowStock()` (если включено в настройках) |
| `sales.order.awaiting_approval` | B2B → `b2b.create_approval_requests` | `b2b_approval_requests` по `rule_ids`, уведомления approver'ам |
| `b2b.approval.approved` | B2B (внутри) → `OrderLifecycle::approve()` | синхронный вызов контракта Sales |
| `b2b.approval.rejected` | B2B (внутри) → `OrderLifecycle::reject()` | |
| `finance.invoice.paid` | Sales | `payment_status = paid` (для оплат вне Sales — банковский перевод) |
| `catalog.variant.deleted` | Pricing, Inventory | удаление цен; блок поступлений + уведомление |
| `customer.customer.anonymized` | Marketing, B2B | удаление из сегментов, деактивация membership |

---

## Поток `OrderPlaced`

```mermaid
sequenceDiagram
  autonumber
  participant API as API / Filament
  participant S as Sales PlaceOrder
  participant G as Guards (B2B, Finance)
  participant DB as PostgreSQL (tx)
  participant R as Outbox relay
  participant I as Inventory
  participant F as Finance
  participant M as Marketing
  participant W as Webhooks

  API->>S: POST /store/checkout (Idempotency-Key)
  S->>S: пересчёт корзины: PriceResolver, CartAdjusters, TaxCalculator
  S->>I: StockAvailability::canFulfil() (sync, без резерва)
  S->>G: OrderPlacementGuard::check() по priority
  G-->>S: allow | requireApproval | hold | deny(409)
  S->>DB: BEGIN; INSERT sales_orders/lines, number, outbox(sales.order.placed[, awaiting_approval]); COMMIT
  S-->>API: 201 Order (status pending|awaiting_approval)
  R->>DB: SELECT unpublished FOR UPDATE SKIP LOCKED
  par
    R->>I: inventory.reserve_for_order
    I->>DB: tx: inbox + inv_reservations + reserved += qty + outbox(reservation.created|failed)
  and
    R->>F: finance.on_order_placed
    F->>DB: tx: inbox + fin_credit_holds (+ invoice если invoiceOn=placed)
  and
    R->>M: marketing.on_order_placed
    M->>DB: tx: inbox + redemptions + loyalty earn(pending)
  and
    R->>W: order.placed (HMAC)
  end
  R->>S: inventory.reservation.created
  S->>DB: pending → confirmed; outbox(sales.order.confirmed)
  R->>F: sales.order.confirmed → issueForOrder → finance.invoice.issued
```

**B2B-ветка с согласованием**: guard `ApprovalGuard` (через `ApprovalService::evaluate`, без побочных эффектов — заказа ещё нет) → статус `awaiting_approval`, `meta.rule_ids` сохраняются в событии `sales.order.awaiting_approval` → B2B-потребитель создаёт `b2b_approval_requests` (идемпотентно по `(subject_type, subject_id, rule_id)`) → `b2b.approval.requested` (уведомление approver'ам в `/portal`). Резерв создаётся сразу (товар удерживается на время согласования, TTL `expires_at` = 72 ч, настраивается). Счёт не выставляется до `confirmed`. `b2b.approval.approved` → `OrderLifecycle::approve()` → `pending` → (резерв уже есть) → `confirmed` → счёт. `rejected` → `cancelled` → release резерва, холда, промо.

**Кредитный лимит**: `CreditLimitGuard` вызывает `CreditService::check()`; при превышении поведение по `fin_credit_limits.on_exceed`: `deny` → 409 `credit-limit-exceeded`, `hold` → `hold_reason = credit_review`, `require_approval` → `awaiting_approval`.

**Нехватка остатка** (открытый вопрос 4 из backlog): дефолт — `backorder_policy = deny` на складе, заказ не отклоняется автоматически, а получает `hold_reason = insufficient_stock` и попадает в виджет «требует внимания»; с `allow` резерв создаётся с отрицательной доступностью.

**Момент выставления счёта** (открытый вопрос 3): `FinanceSettings::$invoiceOn` = `placed | confirmed | fulfilled`, дефолт **`confirmed`**.

**Сбои и порядок**: каждый потребитель идемпотентен (`core_inbox` + уникальные ключи); ретраи/DLQ — ADR 0007. Освобождение резерва при отмене Sales делает **синхронно** (`ReservationService::release()` в транзакции `CancelOrder`, Sales зависит от Inventory). Если `placed` обработан Inventory уже после отмены, Sales получает `inventory.reservation.created` для отменённого заказа и повторно вызывает `release()` — гонка закрывается без зависимости Inventory → Sales. Finance и Marketing (зависят от Sales) перед эффектом перечитывают статус через `OrderReader::status()`.
