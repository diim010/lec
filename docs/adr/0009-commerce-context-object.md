# 0009. Единый объект контекста `CommerceContext`

- Статус: Accepted
- Дата: 2026-10-07
- Связано: 0004, 0006, 0008

## Контекст
Цена, налог, доступность, промо и контент зависят от одного и того же набора параметров: канал, локаль, валюта, группа клиента, компания (B2B), адрес. Если каждый резолвер достаёт их сам (из запроса, сессии, `auth()`), логика расходится между API, Filament, очередями и тестами.

## Решение
- `Modules\Core\Domain\Context\CommerceContext` — `final readonly` VO (название выбрано, чтобы не конфликтовать с фасадом `Illuminate\Support\Facades\Context`):
  ```php
  final readonly class CommerceContext
  {
      public function __construct(
          public int $channelId,
          public string $channelCode,
          public string $locale,           // 'ru', 'en'
          public string $currency,         // ISO 4217
          public string $baseCurrency,
          public TaxMode $taxMode,         // inclusive|exclusive (канал/прайс-лист)
          public ?int $customerId = null,
          public ?int $customerGroupId = null,
          public ?int $companyId = null,   // B2B
          public ?int $userId = null,      // актор
          public ?Address $address = null, // адрес для налога/доставки
          public ?Address $originAddress = null,
          public CarbonImmutable $at = new CarbonImmutable(), // момент расчёта (курсы, ставки, промо)
          /** @var array<string, scalar|null> */
          public array $attributes = [],   // расширения клиентских модулей
      ) {}

      public function with(string $property, mixed $value): self; // wither
      public function toArray(): array;   // для логов/снимка в корзине
  }
  ```
  Core хранит только ID/коды (Core не зависит от Localization/Customer/B2B). `Address` — VO Core (`countryCode`, `regionCode`, `postcode`, `city`, `line1`, `line2`).
- **Сборка**: `Core\Domain\Contracts\ContextResolver::resolve(ContextInput $input): CommerceContext` проходит через `Pipeline` шагов, которые регистрируют модули (тег `commerce.context.steps`): Localization (канал → дефолтные локаль/валюта/налоговый режим, валидация допустимости), Customer (группа клиента, адрес по умолчанию), B2B (компания активного сотрудника, адрес компании), клиентские модули (`attributes`).
- **Источники `ContextInput`**:
  - API: middleware `ResolveCommerceContext` (заголовки `X-Channel`, `Accept-Language`, `X-Currency`, токен → user/customer/company, корзина → адрес доставки);
  - Filament: из формы документа (выбранные канал/клиент/компания/валюта) — например, ручное создание заказа, предпросмотр конфигуратора;
  - очереди/консоль: восстанавливается из снимка `context jsonb` документа (`sales_carts.context`) или явно строится в Action.
- **Доступ**: `CommerceContext` биндится в контейнер как scoped-синглтон на запрос/job; Actions и резолверы принимают его **параметром** (`PriceResolver::price(..., CommerceContext $ctx)`), а не достают из контейнера — это делает их чистыми и тестируемыми.
- **Логи**: ключевые поля (`channel`, `currency`, `locale`, `customer_id`, `company_id`) дублируются в Laravel `Context` для структурированных логов и проброса в jobs.
- **Снимок**: заказ/котировка/счёт сохраняют результирующие поля контекста в собственных колонках (`channel_id`, `locale`, `currency`, `tax_mode`, `customer_group_id`, `price_list_id`, адреса) — пересчёт документа после оформления не зависит от текущего контекста.

## Последствия
+ Одна точка истины для API, панели, очередей и тестов; фабрика `CommerceContext::fake()` в тестах.
+ Клиентский модуль может добавить шаг пайплайна и `attributes` без форка.
− Сигнатуры резолверов длиннее (явный параметр) — осознанно.

## Альтернативы
- *Глобальные хелперы/сессия* — отклонено: не работает в очередях, скрытые зависимости.
- *Отдельные параметры в каждом резолвере* — отклонено: расхождения и дублирование.
