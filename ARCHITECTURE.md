# Architecture

**LEC Foundation** — modular DDD monolith for e-commerce, B2B, ERP, and marketing solutions.
Built on **Laravel 13**, **Filament 5**, **PostgreSQL 16**, **Redis 7**.
Single-tenant: each client gets their own installation; modules are toggled via config.
Full documentation hub: `docs/README.md`. User docs: `docs/users/`. Developer docs: `docs/development/`.

## Tech Stack

| Layer | Technology |
|---|---|
| Runtime | PHP 8.5 (composer `^8.3`), Laravel 13 |
| Admin UI | Filament 5 |
| Database | PostgreSQL 16 |
| Cache / Queues | Redis 7 |
| Auth | Sanctum (Bearer tokens with abilities) |
| Money | brick/money (integer minor units) |
| Permissions | spatie/laravel-permission |
| DTOs | spatie/laravel-data |
| Translations | spatie/laravel-translatable (JSONB columns) |
| API filtering | spatie/laravel-query-builder |
| Audit trail | spatie/laravel-activitylog |
| Static analysis | PHPStan (larastan), deptrac |
| Code style | Laravel Pint |
| Tests | Pest 4 |

## Module System

All domain logic lives in `modules/<Name>/`. The `app/` directory is bootstrap-only (panels, global providers). Modules are self-contained packages with a manifest (`module.json`) that declares name, version, and dependencies.

### Module Registry & Loading

1. `ModulesServiceProvider` discovers all `modules/*/module.json` files at boot.
2. Topological sort by `depends_on` determines registration order.
3. `MODULES_ENABLED=Catalog,Sales` in `.env` selects active modules; `*` enables all. `MODULES_DISABLED` excludes specific ones. Core modules (`"core": true`) are always loaded.
4. Each module's `ServiceProvider` extends `ModuleServiceProvider`, which auto-wires migrations, translations, API routes, and Filament resources.

### Module Layout

```
modules/<Name>/
├── module.json                    # manifest: name, version, depends_on, core
├── src/
│   ├── Domain/                    # business logic (framework-agnostic)
│   │   ├── Models/                # Eloquent models
│   │   ├── Enums/                 # PHP enums (TitleCase keys)
│   │   ├── Events/                # domain events extending DomainEvent
│   │   ├── Contracts/             # interfaces (public API)
│   │   ├── ValueObjects/          # immutable value types
│   │   ├── Exceptions/            # domain-specific exceptions
│   │   ├── Policies/              # authorization policies
│   │   └── Services/              # domain services
│   ├── Application/               # use-case orchestration
│   │   ├── Actions/               # single-purpose use-case classes
│   │   ├── Data/                  # DTOs (spatie/laravel-data, public API)
│   │   └── Listeners/             # event listeners
│   ├── Infrastructure/            # contract implementations, integrations
│   ├── Http/
│   │   └── Api/V1/               # REST controllers, requests, resources
│   ├── Filament/                  # admin panel resources, pages, widgets
│   ├── Providers/                 # module service provider
│   └── Console/                   # artisan commands
├── database/
│   ├── migrations/
│   ├── factories/
│   └── seeders/
├── routes/api.php
├── lang/{en,ru}/
└── tests/{Feature,Unit}/
```

### Module Dependency Graph

```
                           ┌──────┐
                           │ Core │
                           └──┬───┘
                    ┌─────────┼──────────┐
                    ▼         ▼          ▼
              ┌──────────┐ ┌──────────┐ ┌──────────┐
              │ Identity │ │Localizat.│ │   ...    │
              └──────────┘ └────┬─────┘ └──────────┘
                         ┌──────┼──────────┐
                         ▼      ▼          ▼
                      ┌─────┐ ┌────────┐ ┌──────────┐
                      │ Tax │ │Customer│ │ Catalog  │
                      └──┬──┘ └───┬────┘ └────┬─────┘
                         │        │            │
                         ▼        ▼            ▼
                      ┌───────────────────────────┐
                      │          Pricing          │
                      └───────────────────────────┘
                                  │
                         ┌────────┴────────┐
                         ▼                 ▼
                    ┌───────────┐    ┌───────────┐
                    │ Inventory │    │   Sales   │
                    └───────────┘    └───────────┘
```

Current modules: **Core**, **Identity**, **Tenancy**, **Localization**, **Tax**, **Customer**, **Catalog**, **Inventory**, **Marketing** (partial: promotions, segments, campaigns), **Pricing**, plus skeletons **Analytics** and **SocialPromotion**. Planned (composer PSR-4 reserved, no code yet): Sales, Finance, B2B, Procurement. See `docs/development/10-module-status.md` for the verified state.

## Boundary Enforcement

### Public vs Private API

Each module exposes a **public surface** that other modules may depend on:
- `Domain/Contracts/` — interfaces
- `Domain/Events/` — domain events
- `Domain/Enums/` — enumerations
- `Domain/ValueObjects/` — value types
- `Domain/Exceptions/` — exceptions
- `Application/Data/` — DTOs

Everything else (models, actions, infrastructure, Filament, HTTP) is **private** to the module.

### Enforcement

1. `module.json` → `depends_on` declares allowed dependencies.
2. `php artisan module:boundaries` generates `deptrac.yaml` with layer rules from the manifests.
3. `vendor/bin/deptrac analyse` fails CI if a module reaches into another module's private internals.

Rule: a module may use **Core** (always) plus the **public surface** of modules listed in its `depends_on`.

## Cross-Module Communication

### Synchronous — Contracts

Modules define interfaces in `Domain/Contracts/` and bind implementations in their service provider. Consumers depend on the interface, never on the concrete class.

| Contract | Module | Purpose |
|---|---|---|
| `CurrencyProvider` | Core (default) / Localization (override) | current currency |
| `LocaleProvider` | Core (default) / Localization (override) | current locale |
| `TaxCalculator` | Tax | compute tax for a document |
| `TaxZoneResolver` | Tax | resolve zone from address |
| `PriceResolver` | Pricing | resolve price for a variant |
| `ConfigurationResolver` | Catalog | resolve product configuration |
| `StockAvailability` | Inventory | check stock levels |
| `ReservationService` | Inventory | reserve/release stock |
| `CustomerDirectory` | Customer | look up customers |
| `CurrencyConverter` | Localization | convert between currencies |
| `ExchangeRateProvider` | Localization | fetch exchange rates |

### Asynchronous — Domain Events

Events extend `DomainEvent` (ADR-0007). They are:
1. Recorded on the aggregate via `RecordsDomainEvents` trait.
2. Written to `core_outbox_messages` in the same DB transaction as the state change (transactional outbox).
3. Relayed to Laravel listeners and webhook endpoints.

Events carry IDs and data snapshots, never Eloquent models.

## Data Conventions

### Identifiers

- **Internal**: `bigint` auto-incrementing primary keys.
- **External** (URLs, API): `public_id` column storing a ULID. See ADR-0002.

### Money

`brick/money` with integer minor units (ADR-0003). Database columns: `<name>_amount bigint` + `currency char(3)`. Eloquent cast: `MoneyCast`. API representation:

```json
{"amount": "1999", "currency": "EUR", "formatted": "19,99 €"}
```

### Translations

JSONB columns via `spatie/laravel-translatable` (ADR-0005). Example: `{"en": "Red", "ru": "Красный"}`.

### Permissions

Format: `<module>.<resource>.<action>` (e.g., `catalog.products.view`). The same string serves as:
- A permission for Filament policies
- An ability for Sanctum tokens

A token cannot have abilities beyond its owner's permissions.

## REST API

- Base path: `/api/v1`
- Auth: `POST /api/v1/auth/token` returns a Bearer token with scoped abilities
- Errors: RFC 9457 (`application/problem+json`)
- Idempotency: `Idempotency-Key` header for POST/PATCH
- Rate limiting: per-token
- Filtering/sorting: spatie/laravel-query-builder
- Resources: Eloquent API Resources (versioned)

API routes are registered per-module in `routes/api.php`, auto-prefixed under `api/v1` by `ModuleServiceProvider`.

## Admin Panel (Filament)

Modules register their Filament resources, pages, and widgets automatically (`modules/<Name>/src/Filament/{Clusters,Resources,Pages,Widgets}`). Filament 5 `/admin`, `->topNavigation()`, SPA mode. Navigation groups (`Modules\Core\Filament\NavigationGroup`) by business area:
- **Sales** — sales screens (as modules are enabled)
- **Commerce** — clusters: Catalog, Customers & B2B, Marketing (promotions, segments, campaigns)
- **Erp** — cluster: Warehouse & Procurement (inventory)
- **System** — cluster: Settings, plus Users, Roles, Webhooks, Audit Log, Tenancy

Dashboard with period filter, per-module widgets, and a "needs attention" feed (`AttentionSource`). Visibility is driven by policies. Shared Filament components: `MoneyColumn`, `MoneyEntry`, `MoneyInput`, `TranslatableTabs`. See `docs/ux/admin-ia.md` and `docs/development/05-admin-panel-development.md`.

## Infrastructure Services

### Webhooks

HMAC-signed outbound webhooks with retry and dead-letter support. Managed via admin panel (`WebhookEndpoint` resource). Domain events with a `webhookAlias()` are delivered to matching subscriptions.

### Transactional Outbox

`core_outbox_messages` table ensures at-least-once delivery of domain events. `RelayOutbox` job picks up pending messages and dispatches them.

### Document Numbers

`DocumentNumberGenerator` in Core provides sequential, gap-free document numbering with configurable prefixes and patterns.

### Exchange Rates

Pluggable rate providers (ECB, CBR) fetch rates on schedule via `FetchExchangeRates` action. `ExchangeRateSnapshot` provides point-in-time immutability for financial calculations.

## Testing

Pest 4 with Laravel plugin. Test suites:

| Suite | Directories |
|---|---|
| Unit | `tests/Unit`, `modules/*/tests/Unit` |
| Feature | `tests/Feature`, `modules/*/tests/Feature` |
| Arch | `tests/Arch` |

Tests run against a dedicated PostgreSQL instance on port 5434 (`pgsql-test` in docker-compose). Models are created via factories. Feature tests dominate.

```bash
php artisan test --compact                    # full suite
php artisan test modules/Catalog/tests/       # single module
php artisan test --filter=testName            # single test
```

## CI Pipeline

```bash
composer ci
```

Runs in order:
1. **Pint** — code style (`vendor/bin/pint --test`)
2. **Module boundaries** — `php artisan module:boundaries` regenerates deptrac.yaml
3. **Deptrac** — enforces dependency rules (`vendor/bin/deptrac analyse`)
4. **PHPStan** — static analysis at configured level
5. **Tests** — full Pest suite

## Local Development

```bash
docker compose up -d          # PostgreSQL :5433, test DB :5434, Redis :6380, Mailpit :8026
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed    # runs permissions:sync and seeds demo admin
composer run dev              # starts dev server (artisan + vite)
```

## Extension Points

Client customizations go in a dedicated module — the core is not modified:

```bash
php artisan make:module ClientAcme --depends=Sales,Catalog
composer dump-autoload && php artisan module:boundaries
```

Extension mechanisms:
- **Contracts** — rebind interfaces in the container
- **Domain events** — react to events from other modules
- **Pipeline stages** — insert custom logic into processing pipelines (e.g., `PriceCalculationStage`)
- **Custom fields** — `core_custom_field_definitions` table for runtime-defined fields

## Key ADRs

| ADR | Decision |
|---|---|
| 0001 | Modular monolith with deptrac-enforced boundaries |
| 0002 | ULID public IDs, bigint internal PKs |
| 0003 | Money as integer minor units (brick/money) |
| 0004 | Multi-currency with exchange rate snapshots |
| 0005 | Translatable content in JSONB columns |
| 0006 | Tax engine: zones, classes, rules, calculators |
| 0007 | Domain events with transactional outbox |
| 0008 | API conventions (versioned, RFC 9457 errors) |
| 0009 | Commerce context object |
| 0010 | Extension points and dependency inversion |

Full ADRs in `docs/adr/`.

## Directory Map

```
.
├── app/                          # Laravel bootstrap (panels, global providers)
├── modules/                      # all domain modules
│   ├── Core/                     # shared kernel (always loaded)
│   ├── Identity/                 # users, roles, permissions, audit
│   ├── Localization/             # locales, currencies, countries, channels, UoM
│   ├── Tax/                      # tax zones, classes, rates, rules, calculator
│   ├── Customer/                 # customers, groups, addresses
│   ├── Catalog/                  # products, variants, categories, brands, attributes, options
│   ├── Inventory/                # warehouses, stock, reservations, movements
│   ├── Marketing/                # promotions, segments, campaigns (partial)
│   ├── Pricing/                  # price lists, rules, price resolver
│   ├── Tenancy/                  # tenants, distributors (super-admin only)
│   ├── Analytics/                # skeleton: permissions only
│   └── SocialPromotion/          # skeleton: permissions only
├── config/                       # Laravel config files
├── database/                     # global migrations, seeders
├── docs/                         # docs hub: users/, development/, adr/, architecture/, ux/, spec/, qa/
├── routes/                       # global routes (web, console)
├── tests/                        # global tests and arch tests
├── docker-compose.yml            # local dev services
├── deptrac.yaml                  # generated boundary rules
├── phpstan.neon                  # static analysis config
├── phpunit.xml                   # test runner config
└── pint.json                     # code style config
```
