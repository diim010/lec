# Разработка админ-панели (Filament 5)

Админка — Filament 5, панель `admin` (`app/Providers/Filament/AdminPanelProvider.php`). IA-контракт — [../ux/admin-ia.md](../ux/admin-ia.md) (внимание: часть документа описывает целевое состояние; сверяйтесь с кодом). Ниже — фактическая реализация.

> **Скиллы проекта:** при работе с Filament используйте skills `filament-development`, `filament-optimizer`, `laravel-best-practices`, `testing-best-practices`, `tailwindcss-development`. Перед изменениями по API Filament — `search-docs` (Laravel Boost).

## Панель

```php
$panel
    ->id('admin')->path('admin')->default()
    ->login()->passwordReset()->profile(isSimple: false)
    ->brandName(...)
    ->colors([...])                    // primary #234fc4; success/warning/danger/info семантика
    ->font('Geist', LocalFontProvider::class)
    ->maxContentWidth(Width::Full)
    ->topNavigation()                  // топ-навигация (сайдбар не используется)
    ->spa()->unsavedChangesAlerts()->databaseNotifications()
    ->globalSearchKeyBindings(['command+k','ctrl+k'])
    ->navigationGroups(...)            // NavigationGroup::cases()
    ->renderHook(PanelsRenderHook::TOPBAR_START, ...)   // бейдж окружения вне production
    ->viteTheme('resources/css/filament/admin/theme.css')
    ...
```

### Группы навигации (`Modules\Core\Filament\NavigationGroup`)

`Sales`, `Commerce`, `Erp`, `System`; лейблы `core::navigation.groups.*`; сворачиваемые; `System` свёрнута. Подписи (ru): Продажи / Коммерция / Учёт / Система.

### Кластеры (`Modules\Core\Filament\Clusters\*`)

`CatalogCluster` (Commerce), `CustomersCluster` (Commerce), `MarketingCluster` (Commerce), `WarehouseCluster` (Erp), `SettingsCluster` (System); `SubNavigationPosition::Start`; пустой кластер недоступен. Ресурс присоединяется через `protected static ?string $cluster = XCluster::class;`.

## Ресурсы модулей

По конвенции `modules/<Name>/src/Filament/Resources/...`, подключаются `discoverResources` автоматически (как и Clusters/Pages/Widgets). `ModuleServiceProvider::configurePanel()` — донастройка.

```php
class ProductResource extends Resource {
    protected static ?string $cluster = CatalogCluster::class;
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Commerce;
    // model, navigationIcon, label (lang), pages, form/table (Schema), Policy
}
```

- **Policy обязателен** для каждого действия; видимость — `Resource::can*`, `Action::authorize()`; не проверять роли вручную (`hasRole`) — только Policy; нет Policy = нет доступа.
- **Тонкий UI:** любая мутация в `->action()` — один вызов `Application\Action` + уведомление; та же Action, что в API.
- **Чтение — Infolist; состояние — Action.** Документы с жизненным циклом открываются `ViewRecord`; переходы — header actions; `EditRecord` для них только в draft.
- Переводы лейблов `<name>::...`; переводимые поля — `TranslatableTabs`.

## Общие компоненты Core

`MoneyColumn`, `MoneyEntry`, `MoneyInput`, `TranslatableTabs`. Деньги — целые минимальные единицы + валюта.

## Дашборд

`modules/Core/src/Filament/Pages/Dashboard.php`; фильтр периода (`DashboardPeriod`, presets + custom); виджеты модулей `src/Filament/Widgets`, `DashboardWidgets`, `AuthorizesDashboardWidget`; лента **«Требует внимания»** `NeedsAttentionTable` + `AttentionSource`/`AttentionItem`, `ModuleServiceProvider::attentionSources()`; модули добавляют свои виджеты автоматически.

## Расширения форм

Пример `Catalog\Filament\Extensions\ProductFormExtensions`, `Inventory\Filament\Extensions\ProductStockTab`, `Pricing\Filament\Extensions\ProductPricesTab`; render hooks Filament; `configurePanel`.

## Фронтенд-ассеты

`->viteTheme(...)`, `npm run build`; Tailwind 4; если изменения не видны — пересобрать (`Unable to locate file in Vite manifest`).

## Тесты Filament

Фича-тесты ресурсов (`modules/*/tests/Feature/Filament`), проверка Policy и действий; `php artisan make:test --pest`. Скилл `testing-best-practices`. [06-testing.md](06-testing.md).
