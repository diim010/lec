# Admin IA — информационная архитектура панели `/admin` и портала `/portal`

> Фаза 1 (Architecture, UX). Автор: UX Architect. Дата: 2026-10-07.
> Источники: план `create-foundation-framework-for-polymorphic-chipmunk.md` (§1a, §5), `docs/spec/backlog.md`.
> Версия Filament: **5.10.0** (`vendor/composer/installed.json`). Все классы/методы ниже сверены с исходниками в `vendor/filament/*` — см. раздел 11 «Верифицированные API».
> Документ — контракт для Senior Developer / Frontend Developer: что строить и какими компонентами. Код не меняет.

---

## 0. Принципы

1. **Частота → близость.** Продажи (ежедневная работа менеджера) — прямые пункты сайдбара без кластера; редкие справочники (локали, налоги) — глубже, в кластере Settings.
2. **Один домен — одно место.** Ни один ресурс не дублируется в навигации. Кросс-модульные связи — через ссылки (`url()` на колонках/entries) и header actions, а не через копии ресурсов.
3. **Навигация = включённые модули.** Каждый модуль отдаёт свой `FilamentPlugin`; если модуль выключен — нет его кластеров, табов-расширений, виджетов и badge. Пустая группа навигации не рендерится (Filament скрывает группы без items).
4. **Policy везде.** Видимость ресурса/кластера/действия — только через Policy (`Resource::can*`, `Action::authorize()`); никаких `->visible(fn () => auth()->user()->hasRole(...))` в UI-коде, кроме дашборда (виджеты по ролям через `Widget::canView()`, который тоже делегирует в Gate).
5. **Читать — Infolist, менять — Action.** Документы с жизненным циклом (Order, Quote, Invoice, PurchaseOrder, GoodsReceipt) открываются на `ViewRecord` с infolist; переходы состояний — header actions, а не редактирование поля `status`. `EditRecord` для них доступен только в статусе draft.
6. **Тонкий UI.** Любая мутация в action вызывает Application `Action`-класс модуля (тот же, что использует API). В `->action()` — одна строка вызова + уведомление.

---

## 1. Panel-level конфигурация

### 1.1 `AdminPanelProvider` (`/admin`)

```php
$panel
    ->id('admin')->path('admin')->default()
    ->login()->passwordReset()->profile(isSimple: false)
    ->multiFactorAuthentication([...])                 // S: App MFA для ролей finance/system
    ->colors(fn (BrandSettings $b) => [...])           // см. 1.3, white-label из настроек
    ->font(fn (BrandSettings $b) => $b->font ?? 'Inter')  // Panel::font($family, $url, $provider, $preload)
    ->brandName(fn (BrandSettings $b) => $b->name)
    ->brandLogo(...)->darkModeBrandLogo(...)->brandLogoHeight('2rem')->favicon(...)
    ->darkMode(true)->defaultThemeMode(ThemeMode::System)
    ->spa(hasPrefetching: true)                        // Panel::spa($condition, $hasPrefetching)
    ->spaUrlExceptions(['*/exports/*', '*/docs*', '*/horizon*'])
    ->unsavedChangesAlerts()
    ->databaseNotifications(isLazy: true)              // + DatabaseNotificationsPosition::Topbar (по умолчанию)
    ->databaseNotificationsPolling(null)               // polling выключен — доставка через broadcast
    ->broadcasting()                                   // Echo/Reverb; Notification::broadcast()
    ->globalSearch(position: GlobalSearchPosition::Topbar)
    ->globalSearchKeyBindings(['mod+k'])
    ->globalSearchDebounce('300ms')
    ->sidebarCollapsibleOnDesktop()                    // иконки остаются при сворачивании
    ->collapsibleNavigationGroups(true)
    ->subNavigationPosition(SubNavigationPosition::Start)  // кластеры: подменю слева от контента
    ->maxContentWidth(Width::Full)                     // таблицы ERP широкие; формы ограничивают сами
    ->simplePageMaxContentWidth(Width::Medium)
    ->breadcrumbs(true)
    ->databaseTransactions()                           // actions в транзакции по умолчанию
    ->errorNotifications(true)
    ->strictAuthorization()                            // ресурс без Policy = ошибка, а не «всё разрешено»
    ->readOnlyRelationManagersOnResourceViewPagesByDefault(true)
    ->resourceEditPageRedirect('view')                 // после сохранения → просмотр
    ->navigationGroups(NavigationGroup::cases())       // порядок групп из enum, см. 2.1
    ->userMenuItems([...])                             // см. 1.4
    ->renderHook(PanelsRenderHook::TOPBAR_START, ...)  // см. 1.5
    ->plugins(app(ModuleRegistry::class)->filamentPlugins('admin'))
    ->viteTheme('resources/css/filament/admin/theme.css');
```

Правила:
- `topNavigation()` **не используется**: 4 группы + 5 кластеров + ~15 пунктов не помещаются в горизонтальное меню; сайдбар со сворачиванием лучше для ERP. Флаг остаётся точкой white-label (клиент с 1–2 модулями может включить через `BrandSettings::$topNavigation`).
  > Расхождение зафиксировано 2026-11-28 (X-008): в актуальном `AdminPanelProvider` включён `->topNavigation()`, а не сайдбар. Это не меняет контракт для новых модулей: они добавляют ресурсы в существующие кластеры и группы; выбор оболочки — ответственность владельца панели. Перед добавлением 5-й группы навигации нужно решить, возвращаемся ли мы к сайдбару.
- `sidebarFullyCollapsibleOnDesktop()` — не используем (теряется ориентир).
- `spa()` — обязательно; все ссылки на скачивание (экспорт, PDF счёта) — в `spaUrlExceptions` или `->openUrlInNewTab()`.

### 1.2 Локаль UI
- ru (default) / en. Переключатель языка интерфейса — пункт user menu (Action с `->schema([Select locale])`), сохраняет `users.locale`; middleware `SetPanelLocale` в `->middleware([...])`.
- Язык **контента** в формах — отдельно, через locale-табы (см. 6.3). Не смешивать: UI может быть en, а редактируется ru-описание.

### 1.3 Цвета (семантика фиксирована, бренд — только `primary`)

| Ключ | Значение по умолчанию | Назначение |
|---|---|---|
| `primary` | `Color::Indigo` (из `BrandSettings`, допускается hex → `Color::hex()`) | основные кнопки, активный пункт меню |
| `gray` | `Color::Slate` | нейтраль, черновики, неактивное |
| `info` | `Color::Sky` | «в процессе», отправлено, ожидание внешней стороны |
| `success` | `Color::Emerald` | завершено, оплачено, активно |
| `warning` | `Color::Amber` | **требует действия пользователя** |
| `danger` | `Color::Rose` | отменено, просрочено, ошибка, деструктив |

Палитры, существующие в `Filament\Support\Colors\Color` (проверено): Slate, Gray, Zinc, Neutral, Stone, Mauve, Olive, Mist, Taupe, Red, Orange, Amber, Yellow, Lime, Green, Emerald, Teal, Cyan, Sky, Blue, Indigo, Violet, Purple, Fuchsia, Pink, Rose.

Правило: бренд-настройки клиента меняют **только** `primary` и шрифт/лого. Семантические `warning/danger/success/info` не переопределяются — иначе ломается смысл статусов.

### 1.4 User menu (`Panel::userMenuItems()` принимает `Action | MenuItem | Closure`)
1. Профиль (встроенный `->profile()`).
2. «Язык интерфейса» — Action, модалка с `ToggleButtons` ru/en.
3. «Мои API-токены» — url на страницу `System → API tokens` с фильтром по себе (если есть право).
4. «Документация API» — url `/docs`, `->openUrlInNewTab()`.
5. Разделитель (вторая группа массива) → «Выход».

### 1.5 Render hooks (`Filament\View\PanelsRenderHook`)
| Hook | Что рендерим |
|---|---|
| `TOPBAR_START` | Контекст-бейдж окружения (`APP_ENV != production` → жёлтая плашка «STAGING») |
| `GLOBAL_SEARCH_AFTER` | Переключатель «Канал/валюта отображения» (Livewire-компонент `DisplayContextSwitcher`; влияет на конвертацию в tooltip денег, не на данные) |
| `SIDEBAR_FOOTER` | Версия сборки + список включённых модулей (tooltip) |
| `PAGE_HEADER_ACTIONS_BEFORE` (scope: `ViewOrder`, `ViewQuote`) | Индикатор «редактирует другой пользователь» (S) |
| `RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE` (scope: `ListStockItems`) | `Callout::warning` при наличии рассинхрона проекции остатков |

### 1.6 Панель `/portal` — см. раздел 9.

---

## 2. Карта навигации `/admin`

### 2.1 Группы навигации — enum `Modules\Core\Filament\Navigation\NavigationGroup` (`UnitEnum` + `HasLabel`)

Filament принимает `string | UnitEnum` в `Resource::$navigationGroup` / `Panel::navigationGroups()`. Порядок cases = порядок групп. **Группы без иконок** (иконки у пунктов; иконка и у группы, и у пунктов визуально дублируется).

| Sort | Case | Label (ru / en) | Свернута по умолчанию | Содержимое |
|---|---|---|---|---|
| — | (без группы) | — | — | Dashboard |
| 1 | `Sales` | Продажи / Sales | нет | Orders, Quotes, Shipments, Payments, Carts |
| 2 | `Commerce` | Коммерция / Commerce | нет | кластеры Catalog, Customers & B2B, Marketing |
| 3 | `Erp` | Учёт / Operations | нет | кластер Warehouse & Procurement, Invoices, Invoice payments |
| 4 | `System` | Система / System | **да** (`NavigationGroup::make()->collapsed()`) | кластер Settings, Users, Roles, API tokens, Webhooks, Activity log |

Решения (отклонение от буквы §5 с обоснованием):
- **Tax** перенесён из группы Finance в кластер **Settings → Налоги** (как в §1a «кластер Settings → Localization»): ставки редактируются раз в квартал, а Finance — ежедневная работа со счетами. Из счёта есть ссылка на применённую ставку.
- **Approvals и Credit** — в кластере Customers & B2B (как в §5), но badge «ждут согласования» поднят на уровень кластера и продублирован виджетом дашборда.
- **Payments** в Sales = оплаты заказов (`Sales\Payment`); в Учёте = «Платежи по счетам» (`Finance\InvoicePayment`). Разные лейблы обязательны, слово «Платежи» без уточнения не используется.

### 2.2 Полное дерево

Иконки — enum `Filament\Support\Icons\Heroicon` (все case `Outlined*` ниже проверены в `support/src/Icons/Heroicon.php`). Активная иконка (`$activeNavigationIcon`) — соответствующий `Heroicon::{Name}` (solid).

```
Dashboard                                     Heroicon::OutlinedHome                 sort 0

ПРОДАЖИ (Sales)
├─ Заказы            OrderResource            OutlinedShoppingBag      sort 1  badge: new (pending) · warning
├─ Котировки         QuoteResource            OutlinedDocumentText     sort 2  badge: RFQ от портала без ответа · info
├─ Отгрузки          ShipmentResource         OutlinedTruck            sort 3  badge: готовы к отгрузке · info
├─ Оплаты заказов    PaymentResource          OutlinedCreditCard       sort 4
└─ Корзины           CartResource             OutlinedShoppingCart     sort 5  (по умолчанию вкладка Abandoned)

КОММЕРЦИЯ (Commerce)
├─ Каталог           CatalogCluster           OutlinedSquares2x2       sort 1
│    sub-nav (Start):
│    ├─ Товары              ProductResource          OutlinedCube                sort 1
│    ├─ Категории           CategoryResource         OutlinedFolderOpen          sort 2
│    ├─ Библиотека опций    OptionResource           OutlinedAdjustmentsHorizontal sort 3
│    ├─ Атрибуты            AttributeResource        OutlinedListBullet          sort 4   [subgroup «Характеристики»]
│    ├─ Наборы атрибутов    AttributeSetResource     OutlinedRectangleStack      sort 5   [subgroup «Характеристики»]
│    ├─ Бренды              BrandResource            OutlinedTag                 sort 6
│    ├─ Прайс-листы         PriceListResource        OutlinedCurrencyDollar      sort 7   [subgroup «Цены»] (модуль Pricing)
│    └─ Ценовые правила     PriceRuleResource        OutlinedReceiptPercent      sort 8   [subgroup «Цены»]
├─ Клиенты и B2B     CustomersCluster         OutlinedUserGroup        sort 2  badge: approvals pending · warning
│    sub-nav:
│    ├─ Клиенты             CustomerResource         OutlinedUsers               sort 1
│    ├─ Группы клиентов     CustomerGroupResource    OutlinedUserCircle          sort 2
│    ├─ Компании            CompanyResource          OutlinedBuildingOffice2     sort 3   [subgroup «B2B»]
│    ├─ Контракты           ContractResource         OutlinedDocumentCheck       sort 4   [subgroup «B2B»]
│    ├─ Согласования        ApprovalResource         OutlinedCheckBadge          sort 5   [subgroup «B2B»] badge pending · warning
│    ├─ Правила согласования ApprovalRuleResource     OutlinedScale               sort 6   [subgroup «B2B»]
│    └─ Кредитные лимиты    CreditLimitResource      OutlinedWallet              sort 7   [subgroup «B2B»]
└─ Маркетинг         MarketingCluster         OutlinedMegaphone        sort 3
     sub-nav:
     ├─ Промо-акции         PromotionResource        OutlinedSparkles            sort 1   badge: active · success
     ├─ Купоны              CouponResource           OutlinedTicket              sort 2
     ├─ Кампании            CampaignResource         OutlinedPresentationChartLine sort 3
     ├─ Сегменты            SegmentResource          OutlinedFunnel              sort 4
     └─ Лояльность          LoyaltyAccountResource   OutlinedGift                sort 5

УЧЁТ (Erp)
├─ Склад и закупки   WarehouseCluster         OutlinedArchiveBox       sort 1  badge: low stock · danger
│    sub-nav:
│    ├─ Остатки             StockItemResource        OutlinedSquare3Stack3d      sort 1   badge low stock · danger
│    ├─ Движения            StockMovementResource    OutlinedArrowsRightLeft     sort 2
│    ├─ Склады              WarehouseResource        OutlinedBuildingStorefront  sort 3
│    ├─ Поставщики          SupplierResource         OutlinedBriefcase           sort 4   [subgroup «Закупки»]
│    ├─ Заказы поставщикам  PurchaseOrderResource    OutlinedClipboardDocumentList sort 5 [subgroup «Закупки»] badge: sent, ждут приёмки · info
│    └─ Приёмки             GoodsReceiptResource     OutlinedInboxArrowDown      sort 6   [subgroup «Закупки»]
├─ Счета             InvoiceResource          OutlinedDocumentCurrencyDollar sort 2 badge: overdue · danger
└─ Платежи по счетам InvoicePaymentResource   OutlinedBanknotes        sort 3

СИСТЕМА (System, collapsed)
├─ Настройки         SettingsCluster          OutlinedCog6Tooth        sort 1
│    sub-nav:
│    ├─ [Локализация] Языки         LocaleResource        OutlinedLanguage           sort 1
│    ├─ [Локализация] Валюты        CurrencyResource      OutlinedCurrencyDollar     sort 2
│    ├─ [Локализация] Курсы валют   ExchangeRateResource  OutlinedArrowTrendingUp    sort 3
│    ├─ [Локализация] Страны        CountryResource       OutlinedGlobeEuropeAfrica  sort 4
│    ├─ [Локализация] Единицы изм.  UnitOfMeasureResource OutlinedBeaker             sort 5
│    ├─ [Каналы]      Каналы        ChannelResource       OutlinedGlobeAlt           sort 6
│    ├─ [Налоги]      Налоговые зоны TaxZoneResource      OutlinedMap                sort 7
│    ├─ [Налоги]      Классы налогов TaxClassResource     OutlinedTag                sort 8
│    ├─ [Налоги]      Ставки (матрица) ManageTaxRates (Page) OutlinedTableCells      sort 9
│    ├─ [Налоги]      Правила/исключения TaxRuleResource  OutlinedShieldCheck        sort 10
│    ├─ [Модули]      Бренд и тема  ManageBrandSettings   OutlinedSwatch             sort 20
│    └─ [Модули]      <Module> settings — по одной SettingsPage на модуль (Settings framework) OutlinedPuzzlePiece sort 21+
├─ Пользователи      UserResource             OutlinedUsers            sort 2
├─ Роли и права      RoleResource             OutlinedShieldCheck      sort 3
├─ API-токены        ApiTokenResource         OutlinedKey              sort 4
├─ Вебхуки           WebhookEndpointResource  OutlinedLink             sort 5  badge: failing deliveries · danger
└─ Журнал действий   ActivityLogResource      OutlinedClock            sort 6
```

Подгруппы внутри sub-navigation — через `$navigationGroup` у ресурса, принадлежащего кластеру (`$cluster = CatalogCluster::class`). Группы sub-nav задаются строками из lang модуля.

### 2.3 Кластеры: общие правила
- Класс `Filament\Clusters\Cluster` (extends Page): задаём `$navigationIcon`, `$navigationGroup`, `$navigationSort`, `$clusterBreadcrumb`, `$subNavigationPosition = SubNavigationPosition::Start`.
- `SubNavigationPosition` имеет cases `Start | End | Top`. Кластеры — `Start`; **record sub-navigation** (страницы одной записи, `Resource::getRecordSubNavigation()`) — `Top` (у ресурса `$subNavigationPosition = SubNavigationPosition::Top`), чтобы не было двух вертикальных меню рядом.
- Вложенных кластеров Filament не поддерживает — третий уровень делаем подгруппами sub-nav, не кластерами.
- Cluster page (mount) редиректит на первый доступный ресурс — Filament делает это сам (`Cluster::mount()`); видимость кластера = `canAccessClusteredComponents()` (есть хотя бы один доступный ресурс).

### 2.4 Badge-правила
- `getNavigationBadge(): ?string` + `getNavigationBadgeColor()` + `$navigationBadgeTooltip` (все проверены в `HasNavigation`).
- Badge показывает **только число, требующее действия** (не «всего записей»). `null` при 0 — badge не рендерится.
- Значение кэшируется 60 с (`Cache::remember("nav-badge:{resource}:{user}", 60, ...)`) и инвалидируется доменным событием; SPA-навигация не должна делать N COUNT-запросов на каждый переход.
- Badge кластера = сумма badge его «actionable» ресурсов того же цвета.

| Пункт | Запрос | Цвет | Tooltip |
|---|---|---|---|
| Заказы | `status = pending` | warning | «Новые, не подтверждены» |
| Котировки | RFQ из портала в `draft` без ответственного | info | «Запросы от клиентов» |
| Отгрузки | `status = ready` | info | «Готовы к отгрузке» |
| Согласования / кластер B2B | `status = pending` и текущий пользователь — approver | warning | «Ждут вашего решения» |
| Остатки / кластер Склад | `available <= reorder_point` | danger | «Ниже минимального остатка» |
| Заказы поставщикам | `status in (sent, partially_received)` | info | «Ждут приёмки» |
| Счета | `overdue` | danger | «Просрочено» |
| Промо-акции | active now | success | «Действуют сейчас» |
| Вебхуки | эндпоинты с ≥3 неудачами подряд | danger | «Ошибки доставки» |

### 2.5 Global search
Методы ресурса (проверены в `Resource\Concerns\HasGlobalSearch`): `getGloballySearchableAttributes()`, `getGlobalSearchResultTitle()`, `getGlobalSearchResultDetails()`, `getGlobalSearchResultUrl()`, `getGlobalSearchResultActions()`, `getGlobalSearchEloquentQuery()` (eager load для details), `$globalSearchSort`, `$globalSearchResultsLimit`, `$isGloballySearchable`.

| Sort | Ресурс | Поля поиска | Title | Details | Result actions |
|---|---|---|---|---|---|
| 1 | Order | `number`, `customer.email`, `company.name` | `#{number}` | Клиент, Сумма (Money), Статус (label) | «Открыть» |
| 2 | Product | `sku`, `variants.sku`, `name->{locale}` | `{name}` | SKU, Тип, Статус | «Редактировать» |
| 3 | Company | `name`, `tax_id`, `vat_id` | `{name}` | ИНН/VAT, Кредитный лимит | — |
| 4 | Customer | `email`, `phone`, `last_name` | `{full_name}` | Email, Компания | — |
| 5 | Quote | `number` | `Q-{number}` | Компания, Сумма, Статус | — |
| 6 | Invoice | `number` | `INV-{number}` | Сумма, Статус, Срок | — |
| 7 | PurchaseOrder | `number`, `supplier.name` | `PO-{number}` | Поставщик, Статус | — |
| 8 | Supplier | `name`, `tax_id` | `{name}` | ИНН | — |

Остальные ресурсы: `$isGloballySearchable = false` (справочники засоряют выдачу). Поиск по JSONB-переводам — `modifyGlobalSearchQuery()` с `name->>'{locale}' ILIKE` (индекс из CAT).

---

## 3. Сквозные конвенции UI

### 3.1 Status enums
Каждый статус — backed enum в `Domain/Enums` модуля, реализующий `Filament\Support\Contracts\HasLabel`, `HasColor`, `HasIcon`, опционально `HasDescription` (все четыре контракта существуют в `support/src/Contracts`). Модель кастит колонку в enum → `TextColumn::make('status')->badge()` и `TextEntry::make('status')->badge()` автоматически берут label/color/icon. Фильтр — `SelectFilter::make('status')->options(OrderStatus::class)`. Core-обёртка `StatusBadge` — тонкий фабричный метод поверх `TextColumn/TextEntry ->badge()`, ничего не переопределяет.

> Domain-слой не должен зависеть от Filament. Поэтому интерфейсы `HasLabel/HasColor/HasIcon` реализуются в enum Domain-слоя **только** через Core-алиасы: `Modules\Core\Domain\Contracts\Presentable*` extends Filament-контракты — deptrac-исключение одно, в Core. (Решение для Backend Architect; альтернатива — Presenter-enum в `Filament/`.)

Правило цвета: `gray` черновик/неактивно · `info` в процессе/ждём другую сторону · `warning` ждём **нас** · `success` завершено · `danger` отменено/просрочено/ошибка. `primary` для статусов не используется.

| Enum (модуль) | Case → color · icon (Heroicon::Outlined*) |
|---|---|
| `OrderStatus` (Sales) | `pending` warning · Clock; `awaiting_approval` warning · HandRaised; `confirmed` info · CheckCircle; `fulfilled` info · Truck; `completed` success · CheckBadge; `cancelled` danger · XCircle |
| `PaymentStatus` (Sales) | `pending` gray · Clock; `authorized` info · LockClosed; `captured` success · CheckCircle; `refunded` warning · ArrowUturnLeft; `failed` danger · ExclamationTriangle |
| `ShipmentStatus` (Sales) | `ready` info · ArchiveBox; `shipped` info · Truck; `delivered` success · CheckCircle; `returned` warning · ArrowUturnLeft |
| `QuoteStatus` (B2B) | `draft` gray · PencilSquare; `sent` info · PaperAirplane; `accepted` success · CheckCircle; `rejected` danger · XCircle; `expired` gray · Clock; `converted` success · ShoppingBag |
| `ApprovalStatus` (B2B) | `pending` warning · HandRaised; `approved` success · CheckCircle; `rejected` danger · XCircle |
| `InvoiceStatus` (Finance, вычисляемый) | `unpaid` info · DocumentText; `partially_paid` warning · Banknotes; `paid` success · CheckCircle; `overdue` danger · ExclamationTriangle; `void` gray · NoSymbol |
| `PurchaseOrderStatus` (Procurement) | `draft` gray · PencilSquare; `sent` info · PaperAirplane; `partially_received` warning · InboxArrowDown; `received` success · CheckCircle; `cancelled` danger · XCircle |
| `StockMovementType` (Inventory) | `receipt` success · ArrowDownTray; `issue` danger · ArrowUpTray; `transfer` info · ArrowsRightLeft; `adjustment` warning · AdjustmentsHorizontal; `reservation` gray · LockClosed |
| `ProductStatus` (Catalog) | `draft` gray; `active` success; `archived` danger |
| `ProductType` (Catalog) | `simple` gray · Cube; `configurable` info · AdjustmentsHorizontal; `bundle` info · RectangleStack; `service` gray · Wrench |
| `OptionType` (Catalog) | select · ListBullet; radio · CheckCircle; swatch · Swatch; checkbox · CheckBadge; text · PencilSquare; number · Calculator; file · ArrowUpTray; date · CalendarDays (цвет gray для всех) |
| `PromotionState` (Marketing, вычисляемый) | `scheduled` info · CalendarDays; `active` success · Bolt; `paused` warning · Clock; `expired` gray · Clock |
| `VatValidationStatus` (B2B) | `not_checked` gray; `pending` info · ArrowPath; `valid` success · CheckBadge; `invalid` danger · ExclamationTriangle |
| `TaxMode` (Tax) | `inclusive` gray «Цены с налогом»; `exclusive` gray «Цены без налога» |
| `CompanyUserRole` (B2B) | `buyer` gray · ShoppingCart; `approver` info · HandRaised; `admin` warning · ShieldCheck |

`HasDescription` используется для tooltip у badge и подсказки в `ToggleButtons`/`Radio` (например, описание режима налога).

### 3.2 Деньги
Модель хранит `amount` (bigint minor units) + `currency` (ISO). UI никогда не показывает minor units и никогда не использует float.

**`MoneyColumn`** (Core, extends `TextColumn`):
- Формат: `->money(currency: fn ($record) => $record->currency, divideBy: 10 ** $precision, locale: app()->getLocale())` — сигнатура `money(string|BackedEnum|Closure|null $currency, int|Closure $divideBy, string|BackedEnum|Closure|null $locale, int|Closure|null $decimalPlaces)` проверена; точность берётся из справочника `Currency` (JPY 0, RUB 2, KWD 3).
- `->alignEnd()`, `->sortable()` по колонке `*_amount`.
- `->tooltip()` — сумма в базовой валюте по `exchange_rate_snapshot` документа: «≈ 12 345,00 ₽ по курсу 98,1234 на 07.10.2026». Для справочников без снимка — по текущему курсу с пометкой «по текущему курсу».
- Если валюта документа = базовая — tooltip не показывается.

**Итоги (`Summarizer`)**: `Sum::make()->money(...)` допустим **только** если в выборке одна валюта. Правило:
- Таблицы документов (Orders, Invoices, PO) имеют скрытую колонку `total_base_amount` (в базовой валюте по снимку) — суммарайзер вешается на неё: «Итого (в базовой валюте)».
- Колонка в валюте документа получает `Sum` только при группировке `Group::make('currency')` (итог по группе).

**`MoneyInput`** (Core, на основе `Filament\Schemas\Components\FusedGroup`):
```
FusedGroup::make([
    TextInput::make('{field}.amount')->numeric()->inputMode('decimal')->...  // ввод «1999.90», dehydrate → minor units через Money VO
    Select::make('{field}.currency')->options(Currency::active())->native(false), // скрыт, если валюта фиксирована документом/прайс-листом
])->label(...)->columns(3)
 ->belowContent(Text::make(fn (Get $get) => '≈ … в базовой валюте'))  // live, debounce 500ms
```
- Валюта фиксирована (строка заказа, цена в прайс-листе с валютой) → Select не рендерится, валюта — `suffix()` у TextInput.
- Отрицательные суммы запрещены, кроме явных полей корректировки.

**Infolist**: `MoneyEntry` (extends `TextEntry`) — то же форматирование; в шапке документа крупно (`->size(TextSize::Large)->weight(FontWeight::Bold)`).

### 3.3 Translatable-поля (locale tabs)
Установлен только `spatie/laravel-translatable` 6.x (Filament-плагина переводов **нет** в composer.json). Делаем свой Core-компонент `TranslatableTabs`:

```php
TranslatableTabs::make('content')
    ->fields(fn (string $locale, bool $isDefault) => [
        TextInput::make("name.{$locale}")->required($isDefault)->maxLength(255),
        TextInput::make("slug.{$locale}")->required($isDefault),
        RichEditor::make("description.{$locale}"),
    ]);
// внутри: Tabs::make()->tabs(Locale::active()->map(fn ($l) =>
//     Tab::make($l->code)->label(strtoupper($l->code))
//        ->badge(fn (Get $get) => $missing ? '!' : null)->badgeColor('warning')
//        ->badgeTooltip('Не все поля переведены')
//        ->schema(...)))
//   ->persistTabInQueryString('lang')
```
- Проверено: `Tabs\Tab` использует `HasBadge`, `HasBadgeTooltip`, `HasIcon`; `Tabs::persistTabInQueryString()`, `Tabs::vertical()`, `Tabs::scrollable()` существуют.
- Заполнение/сохранение: spatie v6 кастит translatable-атрибуты в `array` (`initializeHasTranslations()` → `mergeCasts`), а `setAttribute()` с ассоциативным массивом вызывает `setTranslations()` — значит пути `name.ru` работают «из коробки». В `mutateFormDataBeforeSave` отфильтровать пустые строки (`array_filter`), иначе пустой перевод перекроет fallback.
- Первая вкладка — default-локаль канала, обязательные поля только в ней. Порядок остальных — по `Locale::sort`.
- RTL-локали: `->extraAttributes(['dir' => 'rtl'])` на вкладке.
- Таблицы: колонка `name` показывает текущую UI-локаль с fallback; `TernaryFilter::make('untranslated')` «Не переведено на {locale}» (запрос `name->>'xx' IS NULL`) — на Products, Categories, Options, Attributes, Promotions.
- Header action «Скопировать из {default}» на вкладке пустой локали (S).

### 3.4 Действия: модалка vs slide-over vs страница

| Ситуация | Паттерн | API |
|---|---|---|
| Подтверждение без ввода (отмена заказа без причины, удаление черновика) | Модалка-подтверждение | `->requiresConfirmation()->modalIcon(Heroicon::OutlinedExclamationTriangle)->modalIconColor('danger')` |
| 1–4 поля ввода, результат влияет на текущую запись (оплата, причина отмены, комментарий согласования) | Модалка | `->schema([...])->modalWidth(Width::Large)` |
| Контекстная справка/предпросмотр/вспомогательная форма, пользователю нужно видеть страницу под ней (предпросмотр конфигуратора, история цен, просмотр движения, быстрый просмотр строки) | **Slide-over** | `->slideOver()->modalWidth(Width::TwoExtraLarge)` |
| ≥ 3 логических шага (ручной заказ, котировка) | Wizard на Create-странице | `CreateRecord` + `CreateRecord\Concerns\HasWizard` |
| Многошаговая операция внутри записи (генерация вариантов: выбор опций → предпросмотр → подтверждение) | Wizard в модалке | `Action::steps([...])` (`HasWizard` в actions) |
| > 8 полей или нужен URL | Отдельная страница ресурса | Edit/Create page |

Правила для деструктивных и необратимых действий:
- Цвет `danger`, иконка `Heroicon::OutlinedTrash` / `OutlinedXCircle`, всегда `->requiresConfirmation()`.
- `modalHeading` — глагол + объект («Отменить заказ #10234?»), `modalDescription` — последствия («Резерв 12 позиций будет снят, клиенту уйдёт письмо»), `modalSubmitActionLabel` — повтор глагола («Отменить заказ»), а не «Подтвердить».
- Необратимое с финансовыми последствиями (аннулировать счёт, списать остаток, конвертировать котировку) — дополнительное поле `TextInput::make('confirmation')` с вводом номера документа + обязательная причина `Textarea`, которая уходит в activity log.
- Bulk actions: всегда `->requiresConfirmation()` + `->deselectRecordsAfterCompletion()`; `DeleteBulkAction` только для черновиков (`checkIfRecordIsSelectableUsing` на таблице).
- Документы с проводками **не удаляются**: вместо `DeleteAction` — action перехода в `cancelled`/`void`. `DeleteAction` показывается только для `draft`.
- Успех — `->successNotificationTitle()`; ошибка доменного правила (`DomainException`) → `Notification::make()->danger()->title()->body()->persistent()` + `$action->halt()`.
- Горячие клавиши: `->keyBindings(['mod+s'])` на «Сохранить», `['mod+shift+a']` на «Согласовать» на странице согласования.

### 3.5 Таблицы: стандарт
Каждая list-таблица:
- `->defaultSort('created_at', 'desc')`, `->persistFiltersInSession()`, `->persistSortInSession()`, `->persistSearchInSession()`.
- `->filtersLayout(FiltersLayout::AboveContentCollapsible)` для документов (Orders, Invoices, PO, Stock), `FiltersLayout::Dropdown` для справочников. `->deferFilters()` — да (меньше запросов).
- `->columnManager()` + все необязательные колонки `->toggleable(isToggledHiddenByDefault: true)`.
- `->recordUrl()` → View для документов, Edit для справочников. Строка кликабельна; record actions — `ActionGroup` (меню «...») с View/Edit/доменными действиями; inline только 1 основное.
- `->paginationMode(PaginationMode::Cursor)` для журналов (StockMovements, Activity log, Payments), `Default` для остальных. `->defaultPaginationPageOption(25)`.
- `->striped()` — нет (шум); `->poll('30s')` только для Orders (вкладка New) и Shipments.
- Empty state: `->emptyStateHeading()`, `->emptyStateDescription()`, `->emptyStateIcon()`, `->emptyStateActions([CreateAction])` — текст из таблиц экранов ниже.
- Экспорт: `ExportAction` в header (Filament Exporter, очередь) для Orders, Invoices, Stock, Customers; импорт `ImportAction` для Products, Stock adjustments, Customers.
- Вкладки (`ListRecords::getTabs()` → `Filament\Schemas\Components\Tabs\Tab::make()->modifyQueryUsing()->badge()->badgeColor()->icon()`), `getDefaultActiveTab()`. Badge вкладки вычисляется с `->deferBadge()` (проверено: `Tab::deferBadge()`), чтобы не тормозить первую отрисовку.
- Сложные фильтры (маркетинг, остатки) — `Filament\Tables\Filters\QueryBuilder` с constraints `TextConstraint`, `NumberConstraint`, `DateConstraint`, `SelectConstraint`, `BooleanConstraint`, `RelationshipConstraint`.

### 3.6 Формы: стандарт
- Layout create/edit: `Grid::make(['default' => 1, 'lg' => 3])`: основная колонка `->columnSpan(['lg' => 2])`, правая — `Section` «Статус и публикация» `->columnSpan(1)`. На мобиле правая колонка уходит вниз.
- Длинные формы — `Tabs` (с `->persistTabInQueryString()`), короткие — `Section` с `->description()`; второстепенные секции `->collapsible()->persistCollapsed()`; внутри модалок — `Section::compact()`.
- `Section::aside()` — для страниц настроек (label/description слева, поля справа).
- Адрес — `AddressFieldset` (Core, `Fieldset` с колонками country → маска полей по формату страны, live).
- Предупреждения в форме — `Filament\Schemas\Components\Callout` (`->warning()/->danger()/->info()`), например «Изменение валюты прайс-листа пересчитает 1 240 цен».
- Пустые подсекции — `Filament\Schemas\Components\EmptyState` (`->heading()`, `->footer([Action])`).
- `Select::relationship(...)` → `->searchable()->preload()` только для справочников < 200 записей; для товаров/клиентов — `ModalTableSelect` (выбор в модалке-таблице с фильтрами).
- `->live(onBlur: true)` по умолчанию; `->live()` без debounce только для Toggle/Select, влияющих на видимость.

### 3.7 Infolist / View-страницы
- Шапка документа: `Section` без заголовка, `Flex::make([...])->from('md')` с: номер (`TextEntry` size Large, `->copyable()`), `StatusBadge`, клиент/компания (`->url()`), итог (`MoneyEntry` Large).
- Связанные сущности — `TextEntry->url(OtherResource::getUrl('view', ...))`, через контракт модуля (URL-генератор), без импорта чужой модели.
- Строки документа — `RepeatableEntry::make('lines')->table([TableColumn::make(...)])` (проверено: `Filament\Infolists\Components\RepeatableEntry\TableColumn`) либо RelationManager, если строк > 50 или нужна пагинация.
- Timeline — `AuditTimeline` (Core, `ViewEntry` по spatie activitylog): время (`since()` + tooltip `dateTime()`), автор, событие, diff полей.
- Relation managers на View — read-only по умолчанию (`readOnlyRelationManagersOnResourceViewPagesByDefault(true)`); объединение с контентом — `hasCombinedRelationManagerTabsWithContent(): true` (табы «Детали | Строки | Оплаты | …»), badge у RM — `RelationManager::$badge`/`getBadge()`.

### 3.8 Расширение форм между модулями (без нарушения границ)
Product edit содержит вкладки Pricing и Inventory, которые принадлежат другим модулям. Импорт чужих моделей запрещён deptrac → Core-реестр `SchemaExtensions`:
```php
// Pricing/Filament/PricingPlugin::boot()
SchemaExtensions::tabs(ProductResourceContract::FORM, fn () => PricingProductTab::make());
```
`ProductResource::form()` собирает `Tabs` из своих вкладок + зарегистрированных расширений (с `sort`). Если модуль выключен — вкладки нет. Тот же механизм: вкладки `CompanyResource` (Finance: «Счета и лимит»), виджеты заголовков, колонки таблиц (`SchemaExtensions::columns(...)`).

---

## 4. Dashboard (по ролям)

`Filament\Pages\Dashboard` + `Dashboard\Concerns\HasFiltersForm` (`filtersForm(Schema)`) — общий фильтр периода (`DatePicker` from/to, пресеты 7/30/90 дней), канала и валюты отображения. Виджеты читают фильтры через `Filament\Widgets\Concerns\InteractsWithPageFilters`. `getColumns()` → `['md' => 2, 'xl' => 4]`. Видимость — `Widget::canView()` → Gate `dashboard.widget.{key}`.

Роли (персоны из Discovery): `super_admin`, `order_manager`, `catalog_manager`, `warehouse`, `purchaser`, `finance`, `marketer`, `b2b_manager`.

| Виджет (класс) | Тип | Содержимое | Роли |
|---|---|---|---|
| `SalesKpiOverview` | `StatsOverviewWidget` (`Stat::make()->description()->descriptionIcon()->chart([...])->color()`) | Выручка (база), Заказы, AOV, Конверсия корзин; sparkline 14 точек; дельта к прошлому периоду с `ArrowTrendingUp/Down` | super_admin, order_manager, finance, marketer |
| `NeedsAttentionTable` | `TableWidget`, `columnSpan: 'full'` | Объединённый список «требует внимания»: заказы на согласовании, заказы pending > 24ч, низкие остатки, просроченные счета. Колонки: Тип (badge), Документ (link), Сумма, Возраст (`since()`), Ответственный. Row actions: «Согласовать», «Подтвердить», «Создать PO», «Напомнить» — те же Action-классы, что на ресурсах. Пусто → «Всё под контролем» (`OutlinedCheckBadge`). | все (содержимое фильтруется по правам) |
| `SalesChart` | `LineChartWidget` (`getFilters()`: день/неделя/месяц) | Выручка по каналам, базовая валюта | super_admin, order_manager, finance |
| `OrdersByStatusChart` | `DoughnutChartWidget` | Распределение по `OrderStatus` (цвета enum) | order_manager |
| `TopProductsTable` | `TableWidget` | Топ-10 SKU по выручке за период | catalog_manager, marketer |
| `CatalogHealthStats` | `StatsOverviewWidget` | Товары без цены, без изображения, без перевода, конфигурируемые без вариантов (каждый Stat → `url()` на отфильтрованный список) | catalog_manager |
| `LowStockTable` | `TableWidget` | SKU, склад, доступно, точка заказа, в пути (PO); action «Заказать у поставщика» → Create PO с предзаполнением | warehouse, purchaser |
| `InboundReceiptsTable` | `TableWidget` | PO в статусе sent/partially_received с ожидаемой датой ≤ 7 дней | warehouse, purchaser |
| `ReceivablesStats` | `StatsOverviewWidget` | Дебиторка, просрочено, оплачено за период, курсовые разницы | finance |
| `OverdueInvoicesTable` | `TableWidget` | Счёт, контрагент, сумма, дней просрочки (`danger` > 30) | finance, b2b_manager |
| `PromotionPerformanceTable` | `TableWidget` | Активные промо: использований, скидка всего (база), выручка с промо | marketer |
| `B2BPipelineStats` | `StatsOverviewWidget` | Открытые RFQ, котировки sent, конверсия quote→order, компании у кредитного лимита (> 90%) | b2b_manager |

Порядок: KPI → «Требует внимания» (на всю ширину, сразу видно) → графики → ролевые таблицы. Ленивые виджеты (`$isLazy` по умолчанию) — да, кроме KPI.

---

## 5. Ключевые экраны

Обозначения: **L** — list, **C** — create, **E** — edit, **V** — view.

### 5.1 Product edit (`ProductResource`, кластер Catalog)

Страницы: `ListProducts`, `CreateProduct` (короткая: тип, название, SKU → затем E), `EditProduct`. Record sub-navigation **не** используется — вместо неё объединённые табы формы и RM (`hasCombinedRelationManagerTabsWithContent()`).

**E — layout**
```
Header: заголовок = name, подзаголовок = SKU · ProductType badge
Header actions: [Предпросмотр конфигуратора] (slideOver, только configurable)
                [ActionGroup: Дублировать (ReplicateAction) · Архивировать (danger, confirm) · Открыть на витрине (url, new tab)]
Grid (lg: 3)
├─ (span 2) Tabs ->persistTabInQueryString('tab')
│   ├─ Tab «Основное»       icon InformationCircle?→ OutlinedPencilSquare
│   │    TranslatableTabs(name, short_description, description(RichEditor))
│   │    Grid 2: TextInput sku (unique, Sku VO-валидация), Select brand (relationship, searchable, createOptionForm)
│   │    Select attribute_set → динамические поля атрибутов (live) в Section «Характеристики»
│   ├─ Tab «Цены»            [расширение Pricing]
│   │    MoneyInput base_price (валюта базовая, фиксирована)
│   │    Select tax_class (Tax-контракт)
│   │    Repeater prices ->table([TableColumn price_list, currency, amount, valid_from]) ->compact
│   │    Callout::info «Цены в других валютах без явного значения считаются автоконвертацией: …»
│   ├─ Tab «Опции»           (только configurable/bundle; иначе hidden)
│   │    Repeater product_options ->relationship() ->orderColumn('sort') ->reorderableWithButtons()
│   │        ->itemLabel(fn => option.name) ->collapsible ->cloneable(false)
│   │        Schema: Select option (из библиотеки, ModalTableSelect), Toggle required, Toggle affects_variant,
│   │                CheckboxList allowed_values (подмножество значений опции), Text-hint «Порождает варианты: N»
│   │        headerAction: «Создать опцию в библиотеке» (slideOver, форма OptionResource)
│   │    Section «Правила опций» -> Builder rules ->blocks([
│   │        Block requires(if: option=value → then: option ∈ values),
│   │        Block excludes(option=value ⟂ option=value),
│   │        Block shows_if(target option, conditions[] AND/OR)])
│   │        ->blockPickerColumns(3) ->addActionLabel('Добавить правило') ->collapsible
│   │    Callout::warning (live) «Правило X делает значение Y недостижимым» — валидация через ConfigurationResolver (dry-run)
│   ├─ Tab «Склад»           [расширение Inventory] read-only сводка остатков по складам (RepeatableEntry->table) + Toggle track_stock, TextInput reorder_point; ссылка «Открыть остатки»
│   ├─ Tab «SEO»             TranslatableTabs(meta_title, meta_description, slug) + предпросмотр сниппета (View)
│   └─ Tab «Медиа»           FileUpload/SpatieMediaLibrary (multiple, reorderable, image editor), alt — translatable
└─ (span 1) Section «Публикация»
     ToggleButtons status (ProductStatus, inline, grouped)
     Select type (disabled после создания; смена типа — отдельный action с подтверждением)
     Select categories (relationship, multiple, tree-path label «Одежда › Мужское › Куртки»)
     CheckboxList channels (видимость по каналам)
     DateTimePicker available_from
   Section «Сводка» (compact): Text «Вариантов: 24 / активных 22», «Обновлён 5 мин назад, Иван»
Relation manager tabs (после «Основное…»): «Варианты» (badge count), «Activity»
```

**L — таблица товаров**
- Колонки: `ImageColumn` thumb (circular=false, 40px) · `name` (searchable, description = SKU) · `type` badge · `status` badge · `categories.name` (`TagsColumn`→ `TextColumn::badge()->limitList(2)->expandableLimitedList()`) · `MoneyColumn base_price` · `variants_count` (numeric, `counts('variants')`) · `stock_available` (расширение Inventory, toggleable) · `updated_at` since (toggleable).
- Tabs: Все · Активные · Черновики · Без цены · Без перевода (badge deferred) · Архив.
- Фильтры: `SelectFilter type`, `SelectFilter categories` (relationship, multiple), `SelectFilter brand`, `TernaryFilter has_variants`, `TernaryFilter untranslated`, `QueryBuilder` (атрибуты).
- Bulk: Сменить статус (модалка ToggleButtons), Назначить категории, Экспорт, Архивировать (danger, confirm).
- Header: `CreateAction`, `ImportAction` (CSV), `ExportAction`.
- Empty state: «Каталог пуст» / «Создайте первый товар или импортируйте CSV» / icon `OutlinedCube` / actions [Создать, Импорт].
- Global search: см. 2.5.

### 5.2 Option library (`OptionResource`, кластер Catalog)
**L**: `name` (translatable, searchable) · `code` (copyable, monospace) · `type` badge(OptionType) · `values_count` · `products_count` («используется в N товарах») · `updated_at`. Фильтры: type, `TernaryFilter in_use`. Tabs: нет. Reorder нет. Delete — только если `products_count = 0` (иначе action disabled + tooltip «Используется в 12 товарах»).
Empty: «Библиотека опций пуста» / «Опции (Цвет, Размер, Гравировка) переиспользуются во всех товарах» / `OutlinedAdjustmentsHorizontal` / [Создать опцию].

**E** (Grid 3):
- Основное (span 2): TranslatableTabs(name, help_text), `TextInput code` (slug, unique, immutable после использования), `ToggleButtons type` (OptionType, иконки, `->grouped()`), условные поля по типу: text → max_length; number → min/max/step; file → `TagsInput` расширений + max size; date → min/max offset.
- Section «Значения» (только select/radio/swatch/checkbox): `Repeater values ->relationship() ->table([TableColumn: label, code, swatch, price_modifier, weight_modifier, sku_suffix]) ->orderColumn('sort') ->reorderable()`. В строке: `TextInput label` (default-локаль; переводы — action «Переводы» slideOver на строке), `ColorPicker swatch` (только swatch), `FusedGroup price_modifier` = [Select fixed|percent, TextInput value], `TextInput weight_modifier` (suffix «г»), `TextInput sku_suffix` (uppercase, `-RED`).
- Правая колонка: Section «Использование» — список товаров (первые 10, ссылки) + Callout::warning, если удаление значения затронет существующие варианты: «Значение RED используется в 37 вариантах — они будут деактивированы».

### 5.3 Variants (RelationManager `VariantsRelationManager` на Product)
- `$badge` = количество; `$icon = Heroicon::OutlinedSquares2x2`.
- **Таблица — массовое редактирование inline**: `TextColumn sku` (copyable) · `TextColumn combination` (badge list: «Красный · XL») · `TextInputColumn price_override` (numeric, rules, пусто = цена товара; отображение пустого — placeholder с унаследованной ценой) · `TextInputColumn weight` · `TextColumn stock_available` (расширение Inventory; url → Stock) · `ToggleColumn is_active` · `TextColumn combination_hash` (hidden, toggleable).
  `TextInputColumn` сохраняет по blur; ошибки валидации показываются в ячейке.
- Группировка: `Group::make('option_values.color')` — динамически по первой variant-опции (`->groups([...])->groupingSettingsInDropdownOnDesktop()`), сворачиваемые группы `Group::collapsible()`.
- Header actions:
  1. **«Сгенерировать варианты»** — `Action::steps([...])`, `->modalWidth(Width::FiveExtraLarge)`:
     Шаг 1 «Опции»: CheckboxList variant-опций и значений (предзаполнено из товара).
     Шаг 2 «Предпросмотр»: `Text` «Будет создано 18, исключено правилами 6, уже существует 12» + таблица-превью (`RepeatableEntry`-подобный `ViewField`) с цветовой меткой new / exists / excluded(причина: правило).
     Шаг 3 «Параметры»: шаблон SKU (`{SKU}-{color}-{size}`), начальная цена (наследовать / задать), активировать сразу (Toggle).
     Submit «Создать 18 вариантов». Идемпотентно (хэш комбинации), повторный запуск создаёт только недостающие.
  2. «Массово изменить цену» (bulk, модалка: режим set / +% / +fixed, MoneyInput).
  3. «Предпросмотр конфигуратора» (slideOver).
- Bulk: Активировать, Деактивировать, Изменить цену, Удалить (только без заказов; иначе деактивация — confirm с объяснением).
- Empty state (configurable): «Вариантов нет» / «Отметьте опции как "порождает вариант" и сгенерируйте комбинации» / `OutlinedSquares2x2` / [Сгенерировать варианты]. Для simple — RM скрыт (`canViewForRecord()`).

**Предпросмотр конфигуратора** (slideOver, `Width::TwoExtraLarge`): Livewire-компонент `ConfiguratorPreview` через `->modalContent(view(...))` или `Livewire::make()`. Слева — динамическая форма опций (тип опции → компонент: swatch → `ToggleButtons` с цветами, select → `Select`, radio → `Radio`, checkbox → `CheckboxList`, text/number/date/file → соответствующие поля) с учётом `shows_if`; справа — результат `ResolvedConfiguration`: SKU, итоговая цена (разбивка: база + модификаторы + правила прайс-листа, `Section::compact`), вес, наличие, ошибки (`Callout::danger`). Селекторы контекста сверху: Канал, Валюта, Группа клиента, Компания. Нет `modalSubmitAction` — только «Закрыть».

### 5.4 Order view (`OrderResource`, группа Sales)
Страницы: `ListOrders`, `CreateOrder` (wizard), `ViewOrder`. `EditOrder` — нет; изменения строк в `pending` — action «Изменить позиции» (slideOver).

**L**
- Tabs (`getTabs()`): Все · Новые (pending, badge warning) · На согласовании (awaiting_approval, badge warning) · В работе (confirmed) · Отгружены (fulfilled) · Завершены · Отменённые · Просроченная оплата (связь с Finance через контракт, badge danger). Default — «Новые», если не пусто, иначе «Все».
- Колонки: `number` (searchable, copyable, weight semibold) · `created_at` (dateTime, description = since) · `customer/company` (description = email) · `channel` badge (toggleable) · `status` badge · `payment_status` badge · `shipment_status` badge (toggleable) · `MoneyColumn grand_total` · `total_base_amount` (hidden, Sum summarizer «Итого, базовая валюта») · `lines_count` (toggleable) · `assignee` (toggleable).
- Фильтры: status (multiple), payment_status, channel, currency, company (relationship searchable), `DateConstraint` created_at, `NumberConstraint` total, `TernaryFilter has_coupon`.
- Groups: по дню (`Group::make('created_at')->date()`), по статусу, по каналу, по валюте (с Sum в валюте).
- Record actions (ActionGroup): Просмотр, Подтвердить, Печать (PDF, new tab).
- Bulk: Подтвердить выбранные (confirm), Экспорт, Назначить ответственного.
- `->poll('30s')` только на вкладке «Новые».
- Empty: «Заказов пока нет» / «Заказы появятся из витрины, портала или созданные вручную» / `OutlinedShoppingBag` / [Создать заказ].

**V — layout**
```
Header: «Заказ #10234» + status badge; subheading: канал · дата · «создал: API / портал / Иван»
Header actions (видны по разрешённым переходам state machine + Policy):
   pending          → [Подтвердить (success)] [Отменить (danger, confirm + причина)]
   awaiting_approval→ [Согласовать] [Отклонить] (только approver; иначе Text «Ждёт согласования: Пётр»)
   confirmed        → [Создать отгрузку (slideOver)] [Зарегистрировать оплату (modal)] [Отменить]
   fulfilled        → [Завершить] [Оформить возврат]
   все              → ActionGroup: [Печать PDF] [Счёт → url Invoice] [Дублировать в новый заказ] [Отправить письмо клиенту]
Header widgets: нет.

Section (шапка, без заголовка) Flex(from md):
   [номер copyable · status · payment_status · shipment_status] [клиент (url) · компания (url) · email] [MoneyEntry grand_total Large + tooltip базовая валюта]
Grid (lg:3)
├─ (span 2) Tabs (combined с RM):
│   ├─ «Позиции» RepeatableEntry lines ->table:
│   │     товар (name + url) · SKU · конфигурация (TextEntry badge list из snapshot «Цвет: Красный · Гравировка: "Ivan"») ·
│   │     кол-во · цена · скидка · налог (ставка % + сумма, tooltip «правило: EU reverse-charge») · сумма
│   │   Под таблицей Section compact «Итоги» (inlineLabel): подытог, скидки (с кодом купона), доставка, налог (разбивка по ставкам), итого; курс снимка «1 EUR = 98,1234 RUB на 07.10.2026».
│   ├─ «Оплаты» (RM PaymentsRelationManager, read-only + header action «Зарегистрировать оплату»)
│   ├─ «Отгрузки» (RM ShipmentsRelationManager)
│   └─ «История» AuditTimeline (activity log + переходы статусов + письма)
└─ (span 1)
    Section «Клиент» (адрес доставки/биллинга — AddressEntry, copyable), 
    Section «Согласование» (если B2B: правило, порог, approver, решение, комментарий)
    Section «Резерв» (Inventory-расширение: статус резерва по строкам, склад)
    Section «Внутренние заметки» (Textarea через action «Добавить заметку»)
```

**C — Wizard ручного заказа** (`CreateOrder` + `HasWizard`, `getSteps()`; `Wizard::persistStepInQueryString()`; `->skippable(false)`):
1. «Клиент» (`OutlinedUser`→`OutlinedUsers`): `ToggleButtons` Клиент / Компания; `ModalTableSelect` клиента или компании; канал (определяет валюту, прайс-лист, налоговый режим — показаны `Text` под полем); `Select` пользователь компании (если B2B). Создать клиента — `createOptionForm` в slideOver.
2. «Позиции» (`OutlinedShoppingCart`): `Repeater lines ->table()`: товар (`ModalTableSelect`), кнопка «Настроить» (slideOver с конфигуратором, возвращает snapshot), количество, цена (из Pricing pipeline, read-only; override только с правом `sales.orders.override_price`), сумма. `->live()` + `afterValidation` проверяет доступность через ConfigurationResolver. Итог снизу (live).
3. «Доставка и оплата» (`OutlinedTruck`): адреса (`AddressFieldset` ×2, «совпадает с доставкой»), способ доставки, `MoneyInput shipping` (фиксированная в MVP), способ оплаты, купон (`TextInput` + hint-action «Проверить»).
4. «Проверка» (`OutlinedCheckBadge`): Infolist-сводка (как V), `Callout::warning` если превышен порог согласования («Заказ уйдёт на согласование Петру, порог 500 000 ₽») или кредитный лимит («Превышение лимита на 120 000 ₽ — заказ будет заблокирован»). Submit «Создать заказ».

### 5.5 Quote wizard (`QuoteResource`, группа Sales)
Состояния: draft → sent → accepted/rejected/expired → converted.
**L**: Tabs: Все · Запросы (RFQ из портала, badge info) · Черновики · Отправлены · Приняты · Истекают (≤ 3 дней, warning) · Архив. Колонки: number, company, contact, status, `MoneyColumn total`, valid_until (danger, если ≤ 3 дн), owner, created_at. Empty: «Котировок нет» / «Создайте предложение или дождитесь запроса из портала» / `OutlinedDocumentText`.

**C — Wizard** (4 шага, как §5): 
1. «Клиент»: компания (ModalTableSelect), контакт (CompanyUser), канал/валюта (из контракта компании — `Text` «Контракт C-2026-14, прайс-лист B2B-EUR, налог exclusive, reverse-charge»), срок действия (`DatePicker`, default +14 дн).
2. «Позиции»: Repeater table как в заказе + колонка «Целевая цена клиента» (из RFQ) и «Наша цена» с подсветкой маржи (`Text` color danger при марже < порога настройки); кнопка конфигуратора slideOver.
3. «Условия»: условия оплаты (`Select` net 15/30/60), доставка, скидка на документ (`FusedGroup` % | fixed), `RichEditor` комментарий для клиента, `FileUpload` вложения.
4. «Отправка»: предпросмотр PDF (View), получатели (`TagsInput` email, default — контакт), `Toggle` «Отправить сейчас» (иначе сохранить черновик). Submit label динамический: «Отправить клиенту» / «Сохранить черновик».

**V**: шапка как у Order; header actions: draft → [Редактировать] [Отправить]; sent → [Отозвать] [Продлить срок]; accepted → **[Конвертировать в заказ]** (confirm с вводом номера котировки, создаёт Order, redirect на него); любой → [Дублировать как новую версию]. Tabs: Позиции · Переписка/комментарии (RepeatableEntry + action «Ответить») · История.

**Согласование** (ApprovalResource, кластер B2B; также action на Order V): `Action::make('approve')->color('success')->requiresConfirmation()->schema([Textarea comment])->modalHeading('Согласовать заказ #10234 на 640 000 ₽?')`, `reject` — `danger`, комментарий **обязателен**. Таблица Approvals: Tabs «Ждут меня» (default, badge) · «Все ожидающие» · «Решённые»; колонки: документ (url), компания, сумма, правило, инициатор, ожидает (`since`), bulk «Согласовать» запрещён (каждое решение — осознанно).

### 5.6 Company (`CompanyResource`, кластер Customers & B2B)
**L**: name (searchable, description = ИНН/VAT) · `vat_status` badge (VatValidationStatus) · country (flag + code) · users_count · `MoneyColumn credit_limit` · `credit_used_pct` (TextColumn с цветом: < 70 success, < 90 warning, ≥ 90 danger, формат «64%») · active contract (badge, url) · created_at. Фильтры: country, vat_status, `TernaryFilter has_contract`, `NumberConstraint credit_used_pct`. Tabs: Все · Ждут проверки VAT · У лимита (≥ 90%) · Неактивные. Empty: «Компаний нет» / «B2B-компании создаются вручную или при регистрации в портале» / `OutlinedBuildingOffice2`.

**V/E** — record sub-navigation (`getRecordSubNavigation()`, позиция Top): **Обзор (V)** · Редактирование (E) · Пользователи (`ManageCompanyUsers` — ManageRelatedRecords) · Адреса · Контракты · Котировки и заказы · Финансы (расширение Finance: лимит, счета, история изменений лимита).
- Обзор: шапка Flex [name, VAT badge + header action «Проверить VAT» (queue, notification по завершении)] [менеджер] [Stat-подобные `TextEntry`: оборот 12 мес, открытые заказы, задолженность, лимит (progress-подпись «640 000 из 1 000 000 ₽»)].
- Edit (Grid 3): Section «Реквизиты» (legal_name, `TextInput tax_id` с маской по стране, vat_id, kpp, ogrn — поля по стране через live country), Section «Контакты», правая колонка: status, менеджер (Select User), канал, валюта расчётов, таймзона, `ToggleButtons tax_exempt` + `FileUpload` сертификата exemption.
- Пользователи: таблица (name, email, role badge CompanyUserRole, last_login since, active toggle); header «Пригласить» (модалка: email, role → письмо-инвайт в портал); record action «Сменить роль» (модалка), «Деактивировать» (confirm).
- Кредитный лимит: изменение только через action «Изменить лимит» (модалка: MoneyInput, причина обязательна, → activity log), не через форму.

### 5.7 Stock (`StockItemResource` + `StockMovementResource`, кластер Склад и закупки)
**Остатки L** (основной экран кладовщика):
- Колонки: SKU (searchable, copyable, description = название товара) · warehouse (badge) · `on_hand` · `reserved` · `available` (bold; color: danger ≤ 0, warning ≤ reorder_point) · `reorder_point` (toggleable) · `incoming` (из открытых PO, toggleable) · `last_movement_at` since · UoM suffix.
  Числа — `->numeric(decimalPlaces: 0)` или по UoM (кг — 3 знака), `->alignEnd()`.
- Tabs: Все · Ниже минимума (badge danger) · Нет в наличии · Отрицательный (ошибки, danger) · Зарезервировано.
- Фильтры: warehouse (multiple), category (через Catalog-контракт), `NumberConstraint available`.
- Groups: по складу (default; `Sum` по on_hand/available — единицы одного UoM внутри группы SKU-агностичны → суммаризатор показываем только в группе по SKU), по SKU (все склады одного товара).
- Record actions: «Корректировка» (модалка: `ToggleButtons` +/−, количество, причина Select + комментарий; создаёт `StockMovement adjustment`, не меняет остаток напрямую), «Перемещение» (модалка: склад-получатель, количество), «Движения» (slideOver: таблица движений этого SKU/склада — `EmbeddedTable` или Livewire), «Заказать» (url → Create PO с предзаполнением).
- Header: `ImportAction` «Инвентаризация (CSV)» → предпросмотр расхождений → подтверждение создаёт корректировки; `ExportAction`.
- Нет Create/Edit/Delete: остаток — проекция журнала (INV-002). Это явно в empty state.
- Empty: «Остатков нет» / «Остатки появятся после первой приёмки или инвентаризации» / `OutlinedSquare3Stack3d` / [Создать заказ поставщику] [Импорт инвентаризации].

**Движения L** (журнал, immutable): created_at · type badge (StockMovementType) · SKU · warehouse · `quantity` (со знаком, color success/danger) · balance_after · document (url: Order/Shipment/GoodsReceipt/Adjustment через полиморфный URL-резолвер) · author. `->paginationMode(PaginationMode::Cursor)`, без record actions кроме «Сторнировать» (только adjustment, confirm + причина → обратное движение). Фильтры: type, warehouse, `DateConstraint`, документ.

### 5.8 Purchase order (`PurchaseOrderResource`)
**L**: Tabs: Все · Черновики · Отправлены (badge info) · Частично получены (warning) · Получены · Отменены · Просрочены (expected_at < today и не received, danger). Колонки: number · supplier · status · expected_at (color danger при просрочке) · `MoneyColumn total` (валюта поставщика, tooltip база) · `received_pct` («7 / 10 строк», progress-текст) · warehouse · owner. Groups: по поставщику. Summaries: Sum по `total_base_amount`.

**C/E** (draft): Grid 3 — основная колонка: Select supplier (`->live()` → подставляет валюту, условия оплаты, lead time), Select warehouse, DatePicker expected_at, `Repeater lines ->table([product/variant ModalTableSelect, qty, UoM, unit_cost (MoneyInput валюта поставщика, fixed), tax, total])` с `->addActionLabel('Добавить позицию')` и header-action «Добавить из «Ниже минимума»» (модалка CheckboxList SKU с рекомендуемым количеством). Правая колонка: статус (read-only badge), итоги (live), заметки.

**V** (sent+): header actions: draft → [Отправить поставщику (confirm, email PDF)] [Удалить черновик (danger)]; sent/partially_received → **[Принять товар]** → переход на `CreateGoodsReceipt` с предзаполнением ожидаемых количеств; [Отменить остаток (danger, confirm + причина)]. Tabs: Позиции (заказано / принято / осталось, color) · Приёмки (RM, ссылки) · История.

**Приёмка (GoodsReceipt C)**: таблица строк PO с `TextInput received_qty` (default = остаток), `Select` причина расхождения при отклонении, `TextInput` партия/срок годности (если товар трекается). Submit «Провести приёмку» — confirm «Будет создано 7 движений прихода на склад Москва-1». Проведённая приёмка read-only.

### 5.9 Promotion builder (`PromotionResource`, кластер Marketing)
**L**: name · `state` badge (PromotionState) · period (`starts_at – ends_at`) · channels (badges) · priority · `stackable` icon · usages · `MoneyColumn discount_total_base` · coupon_count. Tabs: Действуют · Запланированы · Приостановлены · Завершены · Все. Record action «Приостановить/Возобновить» (toggle-action, confirm только при паузе действующей). Empty: «Промо-акций нет» / «Создайте акцию: условия + действия, например "−10% на категорию при сумме от 5 000 ₽"» / `OutlinedSparkles`.

**C/E** (Grid 3):
- Основная (span 2) — Tabs:
  - «Основное»: TranslatableTabs(name, public_description), internal code, priority (`TextInput numeric` + hint «чем больше — тем раньше»), `Toggle stackable`, `Toggle stop_further_rules`.
  - **«Условия»**: `ToggleButtons match` (all / any) + `Builder conditions ->blocks([`
      `cart_subtotal` (оператор ≥/≤, MoneyInput с валютой канала),
      `product_in` (ModalTableSelect товаров, мин. кол-во),
      `category_in` (Select tree multiple),
      `customer_group_in`, `segment_in` (Select Segment), `company_in`,
      `channel_in`, `first_order` (Toggle), `coupon_required` (Toggle; если включён — подсказка «Создайте купоны во вкладке Купоны»),
      `date_window` (дни недели CheckboxList + время)
    `])->blockPickerColumns(3)->collapsible()->cloneable()`; вложенная группа условий — Block `group` с внутренним Builder (один уровень вложенности, не больше).
  - **«Действия»**: `Builder actions ->blocks([percent_off (%, target: cart|lines matching), fixed_off (MoneyInput), fixed_price, free_shipping, buy_x_get_y (X, Y, товар/категория), add_gift (товар), points_multiplier (Loyalty)])->minItems(1)`.
  - «Купоны»: RM Coupons (генерация пачки: header action модалка — префикс, количество, длина, лимит на код / на клиента; экспорт CSV).
  - «Эффективность» (только E): Stats + таблица использований.
- Правая колонка: Section «Период и каналы» (DateTimePicker starts/ends в таймзоне канала с hint таймзоны, CheckboxList channels), Section **«Проверка»** — live-`Text` с человекочитаемым резюме правила («Если сумма корзины ≥ 5 000 ₽ И товар из категории "Обувь" → −10% на товары категории "Обувь"»), header-action «Протестировать на корзине» (slideOver: выбрать клиента + товары → результат движка правил: применилось/нет и почему), `Callout::warning` при конфликте с другими активными нестекируемыми акциями того же приоритета.

### 5.10 Tax rate matrix (`ManageTaxRates`, custom Page в кластере Settings)
Отдельная Page (не List), т.к. основная задача — сетка zone × class.
- Header: `Select` дата действия (`DatePicker` «Ставки на дату», default today) + `Select` страна/группа зон (фильтр строк) + actions [Добавить зону (url)] [Добавить класс (url)] [История изменений (slideOver)].
- Тело: таблица-матрица (Livewire, `Filament\Tables` не подходит для pivot): строки — TaxZone (name, country flag, pattern), колонки — TaxClass (стандарт, сниженная, нулевая, освобождено…). Ячейка: «20 %» (+ маленькие метки `compound`, `priority`), пустая ячейка — «—» серым. Клик по ячейке → **slideOver** с формой `TaxRate`: rate (`TextInput numeric suffix %`, 4 знака), `valid_from`/`valid_to`, `Toggle compound`, `priority`, история ставок этой ячейки (RepeatableEntry table). Изменение ставки = новая запись с `valid_from` (не перезапись) — `Callout::info` об этом в форме.
- Ячейки, у которых ставка меняется в будущем — иконка `OutlinedCalendarDays` + tooltip «С 01.01.2027: 22 %».
- Fallback для mobile (< md): список зон `Section::collapsible()` → внутри `RepeatableEntry` классов.
- Альтернативный табличный вид для экспорта/фильтрации — `TaxRateResource` (List) без пункта навигации (`$shouldRegisterNavigation = false`), ссылка «Вид списком» в header.
- Empty: «Налоговые зоны не настроены» / «Создайте зону (страна/регион) и класс налога, затем задайте ставки» / `OutlinedTableCells` / [Создать зону] [Создать класс].
- TaxRule (исключения): отдельный ресурс; форма — `Builder conditions` (customer has valid VAT ID, company country ≠ seller country, exemption certificate) → `Select effect` (reverse_charge / exempt / override_rate); тестовый калькулятор (slideOver: адрес, тип клиента, класс, сумма, режим inclusive/exclusive → разбивка налога).

### 5.11 Currencies & rates (`CurrencyResource`, `ExchangeRateResource`, кластер Settings)
**Currencies L**: code (bold) · name (translatable) · symbol · precision · rounding (`half_up` / `cash 0.05`) · `is_base` (IconColumn star, только одна) · `ToggleColumn is_active` · latest rate к базовой (+ since) · source. Header actions: «Обновить курсы сейчас» (dispatch job, notification по завершении). Смена базовой валюты — **не** через форму: отдельный action на `is_base` с `danger`, вводом кода валюты для подтверждения и Callout «Исторические документы не пересчитываются; отчёты после смены — в новой базе».
**Currency E/V**: Grid 3; основная — поля формата (decimal/thousands separator, symbol position — live-превью `Text` «1 234 567,89 ₽»); header widget **график курса** (`LineChartWidget`, `getFilters()` 30д/90д/1г, `$maxHeight = '240px'`) через `Resource::getWidgets()` + `getHeaderWidgets()` на View.
**Exchange rates L**: pair (`EUR → RUB`) · rate (`numeric(decimalPlaces: 8)`, monospace) · Δ к предыдущему (% с цветом) · source badge (cbr / ecb / manual) · valid_from (dateTime) · author (для manual). `PaginationMode::Cursor`. Tabs: Актуальные (последний на пару) · История · Ручные. Фильтры: base, quote, source, `DateConstraint`. Header: «Добавить курс вручную» (модалка: пара, курс, valid_from, причина). Курсы не редактируются и не удаляются (снимок используется документами) — только новая запись.
Empty: «Курсов нет» / «Настройте провайдер курсов в Настройки › Модули › Локализация или добавьте курс вручную».

### 5.12 Прочие экраны (кратко)
- **Categories**: дерево. В Filament 5 нет встроенного tree-компонента → List с `->reorderable('sort')` внутри родителя + колонка `path` («Одежда › Мужское»), фильтр по родителю, tab «Корневые»; drag-n-drop дерево — S (сторонний плагин после проверки совместимости с v5).
- **Carts**: read-only; tab Abandoned (> N часов, N из настроек) default; action «Создать заказ из корзины».
- **Invoices**: Tabs Неоплачены · Частично · Просрочены (badge danger) · Оплачены · Аннулированы; V — шапка + строки со снимком налога + RM платежей + action «Зарегистрировать оплату» (модалка, MoneyInput в валюте счёта, дата, курс на дату — если валюта ≠ базовой, показывается курсовая разница live) + «Аннулировать» (danger, номер для подтверждения).
- **Users / Roles**: Roles — матрица прав: по модулю `Section::collapsible()` → `CheckboxList` прав `->columns(4)->bulkToggleable()`.
- **Activity log**: read-only, cursor pagination, фильтры subject type / causer / event / дата; V — diff old/new (`KeyValueEntry` ×2 в `Grid 2`).
- **Webhooks**: endpoint V — RM deliveries (status, http code, attempts, next retry), action «Повторить» и «Отправить тестовое событие».
- **Module settings**: каждая SettingsPage — `Section::aside()` блоки; изменения критичных настроек (момент создания счёта, политика backorder) — `Callout::warning` о влиянии.

---

## 6. Адаптивность и доступность

- Брейкпоинты Filament/Tailwind: `sm 640 · md 768 · lg 1024 · xl 1280 · 2xl 1536`. Grid форм — `['default' => 1, 'lg' => 3]`; `Flex::from('md')` для шапок; `Tabs::scrollable()` на мобиле.
- Таблицы на мобиле: обязательные колонки ≤ 4 (номер/название, статус, сумма, дата), остальные `->visibleFrom('md')` / toggleable.
- Ничего не передаётся только цветом: каждый статус-badge имеет текст + иконку; остатки/просрочки — числа + цвет.
- Все icon-only actions — `->tooltip()` и `->label()` (для screen reader, `->hiddenLabel()` визуально).
- Фокус после закрытия модалки возвращается на триггер (поведение Filament по умолчанию — не ломать кастомным JS).
- Таймзона: даты в таблицах в таймзоне пользователя; на документах склада/компании — tooltip с их локальным временем.

---

## 7. Права и видимость (связка с Policy)

Формат прав: `{module}.{resource}.{ability}` (как abilities API, §4). Отдельные доменные права для действий:

| Право | Где |
|---|---|
| `sales.orders.confirm` / `.cancel` / `.override_price` | header actions Order, wizard шаг 2 |
| `b2b.approvals.decide` | Approve/Reject; badge согласований считается только для approver |
| `b2b.credit_limits.update` | action «Изменить лимит» |
| `inventory.stock.adjust` / `.transfer` | record actions Stock |
| `procurement.receipts.post` | «Провести приёмку» |
| `finance.invoices.void` | «Аннулировать» |
| `localization.currencies.change_base` | смена базовой валюты |
| `tax.rates.manage` | матрица (иначе read-only, клик открывает slideOver без submit) |
| `marketing.promotions.activate` | статус акции |

Action без права — **скрыт** (`->authorize()`), а не disabled; исключение — когда пользователю важно знать, почему нельзя (удаление опции в использовании) → disabled + tooltip.

---

## 8. Уведомления

- Database + broadcast (`Notification::make()->...->sendToDatabase($user)->broadcast($user)`); в UI — колокольчик topbar, lazy.
- События → кому:
  | Событие | Получатели | Статус | Action в уведомлении |
  |---|---|---|---|
  | Заказ требует согласования | approver компании (портал) + b2b_manager | warning | «Открыть» |
  | RFQ из портала | owner компании / b2b_manager | info | «Создать котировку» |
  | Котировка принята клиентом | owner | success | «Конвертировать» |
  | `stock.low` | purchaser, warehouse | danger | «Создать PO» |
  | Счёт просрочен | finance, менеджер компании | danger | «Открыть счёт» |
  | Экспорт/импорт/пересчёт завершён | инициатор | success / danger | «Скачать» / «Ошибки» |
  | VAT-проверка завершена | инициатор | success / warning | «Открыть компанию» |
  | Вебхук отключён после N ошибок | system admins | danger | «Открыть» |
- Toast-уведомления после actions: success 4 с, danger — `->persistent()`.

---

## 9. B2B-портал `/portal`

### 9.1 Panel config (`PortalPanelProvider`)
```php
$panel->id('portal')->path('portal')
    ->login()->passwordReset()->profile()
    ->tenant(Company::class, slugAttribute: 'ulid', ownershipRelationship: 'company')  // Panel::tenant($model, $slugAttribute, $ownershipRelationship)
    ->tenantSwitcher(fn () => auth()->user()->companies()->count() > 1)   // пользователь в нескольких компаниях
    ->tenantMenuItems([...])            // «Профиль компании», «Пользователи» (admin)
    ->topNavigation()                   // ≤ 6 пунктов, клиентам привычнее горизонтальное меню
    ->maxContentWidth(Width::SevenExtraLarge)
    ->colors([...])->brandLogo(...)     // white-label клиента, тот же BrandSettings
    ->spa()->unsavedChangesAlerts()->databaseNotifications()
    ->globalSearch(false)               // поиск только внутри списков
    ->breadcrumbs(false)
    ->strictAuthorization();
```
- Tenancy Filament автоматически скоупит ресурсы по компании (`$isScopedToTenant`), что закрывает BOLA (B2B-002) на уровне панели; Policies всё равно проверяют `company_id` (двойная защита, тест обязательный).
- Пользователь портала — `CompanyUser` (через `HasTenants`, `FilamentUser::canAccessPanel()` — только активные пользователи активных компаний). Админы `/admin` в портал не входят (и наоборот) — разные guards или проверка в `canAccessPanel`.
- Только модули Sales, B2B, Finance (если включены) регистрируют portal-ресурсы: `ModuleContract::filamentPlugin('portal')`.

### 9.2 Навигация портала (top navigation, без групп)

| Sort | Пункт | Ресурс/страница | Icon | Badge | Роли |
|---|---|---|---|---|---|
| 0 | Главная | `PortalDashboard` | OutlinedHome | — | все |
| 1 | Каталог и заказ | `PortalCatalog` (Page: поиск + конфигуратор + «в корзину») | OutlinedSquares2x2 | — | buyer, admin |
| 2 | Заказы | `PortalOrderResource` | OutlinedShoppingBag | в пути · info | все |
| 3 | Котировки | `PortalQuoteResource` | OutlinedDocumentText | ответ получен · success | buyer, admin |
| 4 | Согласования | `PortalApprovalResource` | OutlinedCheckBadge | ждут меня · warning | approver, admin |
| 5 | Счета | `PortalInvoiceResource` | OutlinedDocumentCurrencyDollar | просрочено · danger | admin, buyer (read) |
| — | Корзина | render hook `TOPBAR_END`: иконка `OutlinedShoppingCart` + счётчик → slideOver корзины | | | buyer, admin |
| tenant menu | Компания · Пользователи · Адреса | `EditCompanyProfile` (tenantProfile), `PortalCompanyUserResource` | | | admin |

### 9.3 Экраны портала
- **Главная**: Stats (открытые заказы, ждут согласования, кредит: использовано / лимит с цветом, ближайший платёж), таблица «Последние заказы» (5), блок «Быстрый повтор заказа» (action «Повторить» на последних заказах), контакт менеджера (Section с аватаром).
- **Каталог и заказ**: поиск/фильтры по категориям, цены — **контрактные** (Pricing по Context: компания → контракт → прайс-лист), режим налога из канала (обычно exclusive, подпись «Цены без НДС»). Конфигурируемый товар → slideOver конфигуратора (тот же `ConfiguratorPreview`, без админских селекторов контекста). Quick order: `Repeater` SKU + qty (вставка из Excel — S). Кнопка «Запросить котировку» вместо «Оформить», если сумма > порога или в корзине позиции «по запросу».
- **Оформление (Wizard)**: Адрес (адреса компании) → Доставка → Проверка (Callout: «Заказ превышает 500 000 ₽ и будет отправлен на согласование Анне») → Подтвердить. PO-номер клиента — обязательное поле, если включено в настройках компании.
- **Заказы**: Tabs: Все · Ждут согласования · В работе · Отгружены · Завершены. Колонки: номер, PO клиента, дата, автор (CompanyUser), статус, сумма. V: infolist как в админке, но без внутренних заметок, маржи и логов; actions: «Повторить заказ», «Скачать счёт», «Отменить» (только pending, confirm).
- **Котировки**: Tabs: Запросы · Получены (ответ менеджера) · Принятые · Истёкшие. V: позиции, срок действия (countdown), actions «Принять» (confirm, → заказ или согласование), «Отклонить» (причина), «Комментарий». Create = **RFQ** (упрощённый wizard: позиции + желаемые цены/сроки + комментарий + вложения).
- **Согласования** (approver): Tabs «Ждут меня» (default) · История. Карточка: заказ, автор, сумма, правило; actions «Согласовать» / «Отклонить» (комментарий обязателен при отклонении). Без bulk.
- **Пользователи компании** (admin): name, email, role (CompanyUserRole badge), лимит заказа на пользователя (S), last login; «Пригласить» (email + роль), «Сменить роль», «Деактивировать» (confirm; нельзя деактивировать последнего admin — action disabled + tooltip).
- **Счета**: unpaid / overdue / paid; скачивание PDF (open in new tab, исключение SPA).

Empty states портала дружелюбнее и всегда с CTA: «У вас пока нет заказов — [Перейти в каталог]», «Нет запросов на согласование — всё согласовано».

---

## 10. Порядок реализации UI (handoff)

1. **Core/Filament**: `NavigationGroup` enum, `BasePanelConfigurator` (общие флаги 1.1 для обеих панелей), `MoneyColumn`, `MoneyEntry`, `MoneyInput`, `StatusBadge`, `TranslatableTabs`, `AddressFieldset`, `AuditTimeline`, `SchemaExtensions`-реестр, базовые `BaseListRecords` (persist*, filtersLayout, columnManager) и `BaseResource` (cache-badge хелпер).
2. Settings-кластер: Locales, Currencies, Exchange rates, Channels → Tax (матрица).
3. Catalog-кластер (эталон): Options library → Product edit → Variants RM + генератор → конфигуратор slideOver.
4. Sales: Orders (L/V/Wizard), Payments, Shipments.
5. Inventory/Procurement, Finance, B2B (+ портал), Marketing.
6. Dashboard-виджеты по мере появления данных модулей.

Каждый экран сдаётся со скриншотами (light + dark, desktop + 390px) для Evidence Collector.

---

## 11. Верифицированные API Filament 5.10 (по `vendor/filament`)

**Panel** (`filament/src/Panel/Concerns/*`): `spa($condition, $hasPrefetching)`, `spaUrlExceptions()`, `databaseNotifications($condition, $livewireComponent, $isLazy, DatabaseNotificationsPosition $position)`, `databaseNotificationsPolling()`, `lazyLoadedDatabaseNotifications()`, `broadcasting()`, `unsavedChangesAlerts()`, `sidebarCollapsibleOnDesktop()`, `sidebarFullyCollapsibleOnDesktop()`, `sidebarWidth()`, `collapsedSidebarWidth()`, `collapsibleNavigationGroups()`, `maxContentWidth(Width|string)`, `simplePageMaxContentWidth()`, `topNavigation()`, `topbar()`, `subNavigationPosition(SubNavigationPosition)`, `userMenu($condition, UserMenuPosition)`, `userMenuItems(array<Action|MenuItem|Closure>)`, `colors()`, `font($family, $url, $provider, $preload)`, `brandName()`, `brandLogo()`, `darkModeBrandLogo()`, `brandLogoHeight()`, `favicon()`, `darkMode()`, `defaultThemeMode(ThemeMode)`, `viteTheme()`, `globalSearch($provider, GlobalSearchPosition)`, `globalSearchKeyBindings()`, `globalSearchDebounce()`, `globalSearchFieldKeyBindingSuffix()`, `navigationGroups()`, `navigationItems()`, `renderHook()`, `breadcrumbs()`, `databaseTransactions()`, `errorNotifications()`, `strictAuthorization()`, `readOnlyRelationManagersOnResourceViewPagesByDefault()`, `resourceCreatePageRedirect()`, `resourceEditPageRedirect()`, `discoverClusters()`, `discoverResources()`, `plugins()`, `login()`, `passwordReset()`, `profile($page, $isSimple)`, `multiFactorAuthentication()`, `emailVerification()`, `tenant($model, $slugAttribute, $ownershipRelationship)`, `tenantSwitcher()`, `tenantMenu()`, `tenantMenuItems()`, `tenantProfile()`, `tenantRegistration()`, `tenantRoutePrefix()`, `tenantDomain()`, `homeUrl()`.

**Enums**: `Filament\Pages\Enums\SubNavigationPosition` {Start, End, Top}; `Filament\Support\Enums\Width` {ThreeExtraSmall…SevenExtraLarge, Full, Screen*, Prose, Container…}; `Filament\Enums\ThemeMode` {System, Light, Dark}; `Filament\Enums\GlobalSearchPosition` {Topbar, Sidebar}; `Filament\Enums\DatabaseNotificationsPosition` {Topbar, Sidebar}; `Filament\Enums\UserMenuPosition` {Topbar, Sidebar}; `Filament\Tables\Enums\FiltersLayout` {AboveContent, AboveContentCollapsible, BelowContent, BeforeContent, AfterContent, BeforeContentCollapsible, AfterContentCollapsible, Dropdown, Modal, Hidden}; `Filament\Tables\Enums\PaginationMode` {Default, Simple, Cursor}; `Filament\Support\Icons\Heroicon` (все `Outlined*`, использованные в документе, проверены; **нет** `OutlinedReceipt`, `OutlinedGlobe`, `OutlinedIdentificationCard` — используйте `OutlinedReceiptPercent`, `OutlinedGlobeAlt`/`OutlinedGlobeEuropeAfrica`, `OutlinedIdentification`); `Filament\Support\Colors\Color` (26 палитр, см. 1.3).

**Contracts**: `Filament\Support\Contracts\HasLabel`, `HasColor`, `HasIcon`, `HasDescription`.

**Navigation**: `Filament\Navigation\NavigationGroup` (`label`, `icon`, `collapsible`, `collapsed`, `items`), `NavigationItem` (`badge($badge, $color)`, `group`, `parentItem`, `icon`, `activeIcon`, `isActiveWhen`, `sort`, `url`, `childItems`, `visible`), `MenuItem`. Resource/Page static: `$navigationGroup (string|UnitEnum)`, `$navigationIcon`, `$activeNavigationIcon`, `$navigationLabel`, `$navigationSort`, `$navigationParentItem`, `$navigationBadgeTooltip`, `$subNavigationPosition`, `$shouldRegisterNavigation`, `getNavigationBadge()`, `getNavigationBadgeColor()`, `getRecordSubNavigation(Page)`.

**Clusters**: `Filament\Clusters\Cluster` (`$clusterBreadcrumb`, `$shouldRegisterSubNavigation`, `getClusteredComponents()`, `canAccessClusteredComponents()`, `mount()` редирект, `getSubNavigation()`); Resource `$cluster`.

**Resources**: `form(Schema)`, `infolist(Schema)`, `table(Table)`, `getRelations()`, `getPages()`, `getWidgets()`, `$parentResource` (nested resources), `$recordTitleAttribute`; global search: `getGloballySearchableAttributes()`, `getGlobalSearchResultTitle()`, `getGlobalSearchResultDetails()`, `getGlobalSearchResultUrl()`, `getGlobalSearchResultActions()`, `getGlobalSearchEloquentQuery()`, `modifyGlobalSearchQuery()`, `$globalSearchSort`, `$globalSearchResultsLimit`, `$isGloballySearchable`, `$shouldSplitGlobalSearchTerms`. Pages: `ListRecords::getTabs()` / `getDefaultActiveTab()` (`Resources\Concerns\HasTabs`), `CreateRecord\Concerns\HasWizard` / `EditRecord\Concerns\HasWizard` (`getSteps()`, `getStartStep()`, `hasSkippableSteps()`), `HasRelationManagers::hasCombinedRelationManagerTabsWithContent()`, `getContentTabLabel()`, `getContentTabIcon()`, `ManageRelatedRecords`. RelationManagers: `RelationManager` (`$badge`, `$badgeColor`, `$badgeTooltip`, `$icon`, `$title`, `getBadge()`, `isReadOnly()`, `canViewForRecord()`), `RelationGroup::make($label, $managers)->badge()`.

**Schemas layout** (`Filament\Schemas\Components\*`): `Tabs` (`tabs`, `activeTab`, `persistTabInQueryString`, `vertical`, `scrollable`, `livewireProperty`), `Tabs\Tab` (`badge`, `badgeColor`, `badgeTooltip`, `badgeIcon`, `deferBadge`, `icon`, `modifyQueryUsing`, `query`), `Section` (`aside`, `collapsible`, `collapsed`, `persistCollapsed`, `compact`, `secondary`, `description`, `headerActions`, `footerActions`, `afterHeader`, `footer`), `Grid`, `Flex` (`from()`, `grow()`), `Fieldset`, `Group`, `FusedGroup`, `Wizard` (`steps`, `persistStepInQueryString`, `skippable`, `startOnStep`, `submitAction`, `nextAction`, `previousAction`), `Wizard\Step` (`icon`, `completedIcon`, `description`, `afterValidation`, `beforeValidation`), `Callout` (`info/success/warning/danger`, `actions`), `EmptyState` (`heading`, `footer`), `Text` (`badge`, `size`), `Icon`, `Image`, `Html`, `View`, `Livewire`, `EmbeddedTable`, `EmbeddedSchema`, `Actions`, `RenderHook`, `UnorderedList`; `Utilities\Get`, `Utilities\Set`. Общие: `columns()`, `columnSpan()`, `columnSpanFull()`, `dense()`, `visibleJs()/hiddenJs()`, `live()`, `afterStateUpdated()`, `partiallyRenderComponentsAfterStateUpdated()`, `skipRenderAfterStateUpdated()`, `contained()`.

**Forms** (`Filament\Forms\Components\*`): `TextInput` (`mask`, `prefix`, `suffix`), `Select` (`createOptionForm`, `editOptionForm`, `searchable`, `preload`), `Repeater` (`relationship()`, `table([Repeater\TableColumn])`, `itemLabel`, `reorderableWithButtons`, `addActionLabel`, `cloneable`, `minItems/maxItems`), `Builder` (`blocks`, `blockPickerColumns`, `addActionLabel`), `ToggleButtons` (`inline`, `grouped`), `Radio`, `CheckboxList`, `Checkbox`, `Toggle`, `DatePicker`, `DateTimePicker`, `TimePicker`, `FileUpload`, `RichEditor`, `MarkdownEditor`, `CodeEditor`, `ColorPicker`, `KeyValue`, `TagsInput`, `Textarea`, `Hidden`, `Slider`, `ModalTableSelect`, `TableSelect`, `MorphToSelect`, `ViewField`, `LivewireField`, `OneTimeCodeInput`; `hint/hintIcon/hintAction`, `helperText`, `required/unique/rules`.

**Infolists** (`Filament\Infolists\Components\*`): `TextEntry` (`badge`, `money`, `copyable`, `since`, `dateTime`, `listWithLineBreaks`, `bulleted`, `limitList`, `expandableLimitedList`, `html`, `markdown`), `IconEntry` (`boolean`), `ImageEntry`, `ColorEntry`, `KeyValueEntry`, `CodeEntry`, `ViewEntry`, `RepeatableEntry` (`table([RepeatableEntry\TableColumn])`, `contained`).

**Tables**: колонки `TextColumn` (`badge`, `money($currency, $divideBy, $locale, $decimalPlaces)`, `numeric`, `since`, `dateTime`, `limit`, `wrap`, `copyable`, `description`, `tooltip`, `url`, `weight`, `color`, `icon`, `formatStateUsing`, `toggleable`, `searchable`), `IconColumn`, `ImageColumn`, `ColorColumn`, `SelectColumn`, `TextInputColumn`, `ToggleColumn`, `CheckboxColumn`, `ViewColumn`, `ColumnGroup`, Layout `Split`/`Stack`/`Panel`/`Grid`; summarizers `Sum`, `Average`, `Count`, `Range`, `Values` (+ `money()` на summarizer); `Grouping\Group` (`collapsible`, `date`, `titlePrefixedWithLabel`, `groupQueryUsing`, `orderQueryUsing`, `scopeQueryUsing`); фильтры `SelectFilter`, `TernaryFilter`, `TrashedFilter`, `Filter`, `QueryBuilder` + constraints `Text/Number/Date/Select/Boolean/RelationshipConstraint`. Table: `groups`, `defaultGroup`, `groupingSettingsInDropdownOnDesktop`, `groupsOnly`, `persistFiltersInSession`, `persistSortInSession`, `persistSearchInSession`, `persistColumnSearchesInSession`, `filtersLayout`, `deferFilters`, `filtersFormColumns`, `filtersTriggerAction`, `emptyStateHeading/Description/Icon/Actions`, `recordUrl`, `recordActions`, `toolbarActions`, `headerActions`, `recordClasses`, `striped`, `poll`, `deferLoading`, `reorderable`, `defaultSort`, `paginated`, `paginationMode`, `defaultPaginationPageOption`, `extremePaginationLinks`, `columnManager`, `reorderableColumns`, `selectCurrentPageOnly`, `checkIfRecordIsSelectableUsing`, `contentGrid`, `heading`, `description`, `queryStringIdentifier`.

**Actions** (`Filament\Actions\*`, единые для таблиц/страниц/схем): `Action`, `ActionGroup`, `BulkAction`, `BulkActionGroup`, `CreateAction`, `EditAction`, `ViewAction`, `DeleteAction`, `DeleteBulkAction`, `ReplicateAction`, `RestoreAction`, `ForceDeleteAction`, `AttachAction`, `DetachAction`, `AssociateAction`, `ExportAction`, `ExportBulkAction`, `ImportAction`, `SelectAction`. Методы: `requiresConfirmation`, `slideOver`, `modalWidth`, `modalHeading`, `modalDescription`, `modalSubmitActionLabel`, `modalCancelActionLabel`, `modalIcon`, `modalIconColor`, `modalContent`, `modalContentFooter`, `modalFooterActions`, `extraModalFooterActions`, `stickyModalHeader`, `stickyModalFooter`, `closeModalByClickingAway`, `schema`, `fillForm`, `steps` (wizard в модалке), `authorize`, `keyBindings`, `successNotificationTitle`, `successRedirectUrl`, `deselectRecordsAfterCompletion`, `accessSelectedRecords`, `rateLimit`, `databaseTransaction`, `before/after`, `cancelParentActions`, `url/openUrlInNewTab`, `button/link/iconButton`, `badge`, `tooltip`, `outlined`, `hiddenLabel`, `groupedIcon`, `dropdownPlacement`.

**Widgets / Dashboard**: `Filament\Pages\Dashboard` (`getWidgets`, `getColumns`, `content`), `Dashboard\Concerns\HasFiltersForm::filtersForm(Schema)`, `Dashboard\Concerns\HasFiltersAction`, `Dashboard\Actions\FilterAction`, `Filament\Widgets\Concerns\InteractsWithPageFilters`; `StatsOverviewWidget` + `StatsOverviewWidget\Stat` (`chart`, `chartColor`, `description`, `descriptionIcon`, `descriptionColor`, `icon`, `value`), `ChartWidget` (`getFilters()`, `$maxHeight`), `LineChartWidget`, `BarChartWidget`, `DoughnutChartWidget`, `PieChartWidget`, `TableWidget`, `Widget::canView()`, `$isDiscovered`.

**Notifications**: `Filament\Notifications\Notification` (`title`, `body`, `success/warning/danger/info/status`, `actions`, `persistent`, `duration`, `sendToDatabase`, `broadcast`, `toDatabase`, `toBroadcast`).

**Render hooks**: `Filament\View\PanelsRenderHook` (полный список констант, использованы: `TOPBAR_START`, `TOPBAR_END`, `GLOBAL_SEARCH_AFTER`, `SIDEBAR_FOOTER`, `PAGE_HEADER_ACTIONS_BEFORE`, `RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE`); `Filament\Tables\View\TablesRenderHook`.

**Не найдено / делать своим кодом**: Filament-плагин переводов (используем `TranslatableTabs` поверх spatie/laravel-translatable 6.14), tree-компонент для категорий, pivot-матрица (Tax rates — custom Livewire Page), filament-shield (не установлен — права через spatie/laravel-permission 8.x + свои Policies).
