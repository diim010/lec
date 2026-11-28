# Система модулей

Модуль — самодостаточный пакет в `modules/<Name>/` с манифестом `module.json`. Клиентские доработки живут в **отдельном модуле; ядро не правится**. Решение — [ADR-0001](../adr/0001-modular-monolith-and-module-boundaries.md), [ADR-0010](../adr/0010-extension-points-and-dependency-inversion.md).

## module.json

```json
{
    "name": "Catalog",
    "description": "...",
    "version": "0.1.0",
    "provider": "Modules\\Catalog\\Providers\\CatalogServiceProvider",
    "depends_on": ["Core", "Localization", "Tax"],
    "core": true            // опционально; core всегда загружается
}
```

- `name` — StudlyCase; PSR-4 `Modules\<Name>\` → `modules/<Name>/src/`, `Modules\<Name>\Database\` → `modules/<Name>/database/`.
- `depends_on` — допустимые зависимости; топологическая сортировка при загрузке; циклы не допускаются.
- `provider` — класс, наследующий `ModuleServiceProvider`.

## Загрузка

`App\Providers\ModulesServiceProvider` на boot сканирует `modules/*/module.json`, строит `ModuleRegistry`, регистрирует провайдеры включённых модулей по топосорту.

```dotenv
MODULES_ENABLED=*              # все; или список Catalog,Pricing
MODULES_DISABLED=Marketing
```

Зависимости и `"core": true` подтягиваются автоматически (`config/modules.php`). Команда `php artisan module:list`.

## ModuleServiceProvider

База `Modules\Core\Modules\ModuleServiceProvider`. Автоподключает по конвенции:

- `database/migrations/`;
- `lang/` → namespace `strtolower(name)`, `<name>::key`; JSON-переводы;
- `routes/api.php` → prefix `api/v1`, middleware `api`, name `api.v1.*`;
- Filament `src/Filament/{Clusters,Resources,Pages,Widgets}` → панель (`AdminPanelProvider::registerModules`);
- `database/seeders` → `ModuleRegistry::seeders()`.

**Хуки для переопределения:**

```php
public function moduleName(): string;                       // required
public function permissions(): array;                        // список "<module>.<resource>.<action>"
public function attentionSources(): array;                   // источники «Требует внимания»
public function configurePanel(Panel $panel): void;         // донастройка панели
protected function bootModule(): void;                      // привязки контрактов, Policy, слушатели
public function translationNamespace(): string;
```

## Границы (deptrac)

`php artisan module:boundaries` генерирует `deptrac.yaml`. Правило: **Core** (всегда) + публичный слой модулей из `depends_on`.

Публичный слой: `Domain/Contracts`, `Domain/Events`, `Domain/Enums`, `Domain/ValueObjects`, `Domain/Exceptions`, `Application/Data`. Всё прочее приватно. `vendor/bin/deptrac analyse` валит CI при нарушении. Фасады/хелперы Laravel допустимы в `Infrastructure`, но не в `Domain`.

## Создание модуля

```bash
php artisan make:module ClientAcme --depends=Catalog,Pricing
composer dump-autoload
php artisan module:boundaries
php artisan permissions:sync
```

Создаётся скелет (Domain/Application/Infrastructure/Http/Filament/Providers/Console/database/routes/lang/tests), `module.json`, провайдер; composer-PSR-4 дописывается автоматически. Пустые кластеры/группы не показываются.

Собственный скелет клиента = отдельный модуль; **новые базовые папки и зависимости без согласования не добавляются**; `core` не правится.

## Точки расширения (ADR-0010)

1. **Контракты:** переопределить привязку `Domain/Contracts` в контейнере.
2. **Доменные события:** слушатели на `DomainEvent`; свои события с `webhookAlias`.
3. **Пайплайны:** добавить этапы (`*Stage`, напр. `PriceCalculationStage`).
4. **Custom fields:** `core_custom_field_definitions`, `system.custom-fields` API.
5. **Filament:** расширения форм (`ProductFormExtensions`), `configurePanel`, свои ресурсы/виджеты/кластеры, render hooks.
6. **Webhooks.**

Пример сборки под клиента — README, `php artisan make:module`.

## Текущие модули

**Core** (core) · **Identity** (core) · **Tenancy** · **Analytics** (каркас) · **Localization** · **Tax** · **Customer** · **Catalog** · **Inventory** · **Marketing** (частично) · **Pricing** · **SocialPromotion** (каркас).

Composer резервирует PSR-4 для **Sales, Finance, B2B, Procurement** — каталогов кода пока нет. Актуальная таблица статусов, зависимости и команды проверки — [10-module-status.md](10-module-status.md); карта зависимостей — [../../ARCHITECTURE.md](../../ARCHITECTURE.md).
