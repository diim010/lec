# Phase 3 Quality Gate: Reality Check (Localization, Tax, Customer, Catalog + Core additions)

- Gate: NEXUS-Sprint Phase 3
- Assessor: Reality Checker (integration / security review)
- Date: 2026-10-07
- Scope: `modules/Localization`, `modules/Tax`, `modules/Customer`, `modules/Catalog`, Core additions (`CrudController`, `Address` VO, `KeepsSingleFlag`, `ExchangeRateSnapshot`), all uncommitted in the working tree
- Method: static review plus throw-away probe tests, run on my own DB (`DB_DATABASE=lec_test_gate`, port 5434). Probes were copied into `modules/*/tests/Feature/zz_probe_*.php`, run, and deleted (`git status` shows no `zz_` files). No source, migration, test, config or `.env` file was changed. The dev DB (5433) was not touched.

## Verdict: NEEDS WORK

**Overall rating: B-.** The suite is broad and mostly green, the money math holds up under randomized checks, and the nested-route/BOLA design is sound. But the public storefront API leaks data and returns 500s on anonymous input. A `catalog.products.view`-only user can still archive any product through a Filament bulk action, which is the same bypass class the Phase 2 gate found. GDPR anonymization is incomplete. Several referential-integrity guards are missing on Localization. One Phase 2 regression test is red because of Phase 3 itself.

| Area | Status |
|---|---|
| Tooling: Pest per module, deptrac | PASS with one red Core test (F10). deptrac 0 violations |
| Tooling: PHPStan | 1 error, only in the known out-of-scope `Dashboard.php`. Phase 3 code is clean |
| Admin REST authz (token ability + policy + nested scoping) | PASS. No BOLA found. Minor include/ability gaps (F7) |
| Filament authz | **FAIL**: product bulk actions have no authorization (F1) |
| Public store API | **FAIL**: data leaks (F2, F3), anonymous 500s (F4) |
| Customer GDPR | **FAIL**: erasure incomplete (F5) |
| Tax math | PASS: 400 random documents, 0 invariant violations. Design risk in reverse-charge trust (F9) |
| Option engine | PARTIAL: crash inputs (F4), 15 s / 15,000-query generate (F8), duplicate slugs (F6) |
| Localization integrity | **FAIL**: deletes and `decimals` changes without guards (F11, F12) |
| Module assembly by config | PASS |
| Phase 2 attack classes repeated | Privilege-bypass class: YES (F1). Info-leak class: YES (F2, F3). SSRF: no. Idempotency: Phase 2 H3 not fixed |

No Critical findings were reproduced. There are 6 High, 7 Medium and several Low findings.

---

## 1. Evidence: commands and results

| # | Command | Result |
|---|---|---|
| 1 | `DB_DATABASE=lec_test_gate php artisan test --compact modules/Localization` | **24 passed (102 assertions)**, 9.8 s |
| 2 | same, `modules/Tax` | **122 passed (1018 assertions)**, 45.4 s |
| 3 | same, `modules/Customer` | **38 passed (400 assertions)**, 23.2 s |
| 4 | same, `modules/Catalog` | **117 passed (688 assertions)**, 60.2 s |
| 5 | same, `modules/Core` | **1 failed, 45 passed (129 assertions)**. Fails: `SecurityRegressionTest > P10: empty shared clusters are not reachable by URL`. Expected 403, got 302 (F10) |
| 6 | same, `modules/Identity` | 23 passed (96 assertions) |
| 7 | same, `tests/Arch` | 5 passed (14 assertions) |
| 8 | `vendor/bin/phpstan analyse --memory-limit=1G --no-progress` | 1 error: `modules/Core/src/Filament/Pages/Dashboard.php:53 return.unusedType`. Known unrelated item, not counted against Phase 3 |
| 9 | `vendor/bin/deptrac analyse --no-progress` | Violations 0, Skipped 0, Uncovered 3800 (vendor classes), Allowed 971, Errors 0 |
| 10 | Pint | Skipped, as instructed (it would modify files) |
| 11 | `php artisan route:list --path=api` | 126 routes. Every `admin/*` route has `api`, `auth:sanctum`, `idempotent` middleware. The `api` group contains `throttle:api` (Phase 2 H4 is fixed). Store routes have `commerce.context`. Configure has an extra `throttle:60,1` |
| 12 | Module assembly (see §5) | All variations behave correctly |
| 13 | Probe suite | Results in §2 |

Totals: 375 tests, 374 green, 1 red. Total suite time is about 2.5 min, run module by module as requested.

Not executed: `migrate:rollback` round trip. The tool classifier denied `migrate:fresh` against my own DB, so I did not retry. I reviewed `down()` statically instead. All four Phase 3 migrations have a `down()` that drops tables in dependency order. Reversibility is NOT empirically verified.

---

## 2. Findings

### HIGH

**F1. Product bulk actions in Filament have no authorization, so a view-only user can archive products.**
- Location: `modules/Catalog/src/Filament/Resources/Products/Tables/ProductsTable.php:114-137`. The `changeStatus` and `archive` `BulkAction`s have no `->authorize()`. The per-record `statusAction` (`:149`) does authorize, but bulk bypasses it.
- Reproduction (Livewire probe): user with only `catalog.products.view` calls `ListProducts::callTableBulkAction('archive', [$product])`. Observed `PROBE-bulk status after archive = archived`. The user never held `catalog.products.update` or `catalog.products.publish`, and a published product vanishes from the storefront.
- Same class as the Phase 2 bulk-action finding.
- Second defect in the same action: `changeStatus` line 127 `ProductStatus::from($data['status'])` throws `TypeError` for every user, because Filament hands over the enum instance. The bulk "change status" is broken, and no test covers it.
- Fix:
  1. Add `->authorizeIndividualRecords('update')` plus a `publish` check for Active. Inside `ChangesProductStatus::apply`, call `Gate::forUser(...)->authorize(...)` per record. The domain action `ChangeProductStatus` must not trust the UI.
  2. Use `$data['status'] instanceof ProductStatus ? ... : ProductStatus::from(...)`.
  3. Add a regression test per permission combination.

**F2. Public storefront exposes every product attribute, including non-public ones.**
- Location: `modules/Catalog/src/Http/Api/V1/Resources/ProductResource.php:39` (`'attributes' => (object) $this->resource->getAttribute('attributes')` is emitted on the store routes too).
- Reproduction: attribute `cost_price` with `is_filterable=false` set on an active product. `GET /api/v1/store/products` returned `{"supplier":"ACME Ltd","cost_price":"12.50"}`.
- Impact: cost, supplier and any internal flag stored in `attributes` is public. The existing test `StoreApiTest` asserts that non-filterable attributes are not *filterable*, but never that they are *hidden*.
- Fix: introduce a storefront-visibility flag on `catalog_attributes` (for example `is_visible_on_storefront`). In the resource, expose only attributes the flag allows. Admin routes keep the full set. Add a leak test.

**F3. Public storefront leaks inactive variants and inactive categories.**
- Location: `StoreProductController.php:65` (`allowedIncludes('variants', 'brand', 'categories')` on index, no scope) and `:75` (`show` loads `categories` unfiltered). `StoreCategoryController::show` loads `parent`/`children` without the `is_active` filter.
- Reproduction:
  - `GET /store/products?include=variants,categories` returned `["L-2","L-2-OFF"]` where `L-2-OFF` is `is_active=false`. The `show` endpoint correctly filters (`["L-2"]`), so the two endpoints disagree.
  - The category name `SECRET-INACTIVE-CAT` appeared in both index and show.
- Fix: scope includes (`variants` constrained to `is_active`, `categories` constrained to `is_active`), or use dedicated store resources that never expose admin state. Apply the same rule to category `parent`/`children`.

**F4. Anonymous input crashes the public API with 500 (several routes).**
- `POST /store/products/{id}/configure` (public, unauthenticated):
  - `selections: {"qty": "1e5"}` on a Number option: 500. `OptionRuleEngine::validateNumber` accepts it because `is_numeric('1e5')` is true, and `bccomp()` rejects the string. Same in `ConditionEvaluator.php:159-162`.
  - `selections: {"color": [["x"]]}` and `{"color": {"a": {"b": "c"}}}`: 500. `ConfigurationInput.php:28` runs `array_map('strval', ...)` on nested arrays. `selections.*` is only validated as `nullable`.
  - `quantity: "1e-9"`: 500. The rule is `numeric|gt:0|max:999999` with no precision bound, and downstream bcmath rejects the exponent form.
- `GET /store/products?filter[attributes][color][][]=x` and `filter[attributes][color][a][b]=x`: 500 (`(string) reset($expected)` on a nested array in the `attributes` filter callback, `StoreProductController.php` around `:50`).
- Impact: unauthenticated callers can generate unbounded 500s and exception logs. The errors do not leak internals (Problem Details body is generic).
- Fix: validate `selections.*` as `nullable|string|max:N` or `array` with `selections.*.*` as `string|max:N` (reject nested arrays). Cap array and string sizes. Normalize numerics with `BigDecimal::of()` in a try/catch, or validate with a decimal regex rather than `is_numeric`. Cast the filter value to scalar after `is_scalar` checks. Add tests for each input above.

**F5. GDPR anonymization is incomplete.**
- Reproduction (`PROBE gdpr completeness`: create customer with address, update, anonymize via API; then scan tables):
  - `core_outbox_messages` still contains the original email: `CustomerRegistered::payload()` includes `email` (`Customer/src/Domain/Events/CustomerRegistered.php`). Outbox rows and webhook deliveries are never scrubbed. This contradicts the docblock on `CustomerUpdated` ("no PII in the outbox"). `customer.created` is also a webhook alias, so the email goes to external endpoints and is stored in `core_webhook_deliveries`.
  - `activity_log`, `cust_customers`, `cust_addresses`: clean (good).
  - Soft-deleted customers are unreachable: `DELETE /customers/{id}` soft-deletes and keeps PII (`email` still `del@example.test` in the row). `POST .../anonymize` and `GET .../export` then return **404**, because `CrudController::find()` excludes trashed rows (`Core/src/Http/Api/CrudController.php:165`). An erasure request cannot be fulfilled for a deleted customer.
  - Identity `User` linked by `user_id` keeps name and email. The action only nulls the foreign key.
- Also: `ExportCustomerData` omits `notes` (free text that may hold PII) and does not log the export (no activity entry for a subject-access read).
- Fix:
  1. Remove `email` from the `CustomerRegistered` payload (ids only) or scrub outbox/delivery payloads of that aggregate in `AnonymizeCustomer`.
  2. Make anonymize and export operate with `withTrashed()`. Make DELETE anonymize or at least block PII retention.
  3. Fire an event so Identity can scrub the linked user.
  4. Add `notes` to the export. Audit-log export and anonymize with the actor.
  5. Tests for each leftover store.

**F6. Localization integrity: unguarded deletes, mutable `decimals`, and unbounded manual rates.**
- Deletes (probe, as super-admin):
  - `DELETE /currencies/EUR` (used by channels and exchange rates): **204**.
  - `DELETE /channels/{default}`: **204**. After the last active channel is gone, every store route throws `LogicException` ("No active sales channel configured", `EloquentChannelDirectory.php:28`): the storefront is down.
  - `DELETE /locales/ru` (used by channels): **204**.
  - Tax handles the equivalent case correctly (`DELETE` of a used tax class/zone returns 409), so the pattern exists in the codebase.
- `decimals` (`CurrencyController.php:45`, Filament `CurrencyResource.php:74`): `PUT currency {decimals: 0}` on USD returned 200. Money is stored as integer minor units (ADR 0003). Changing the scale after documents exist silently reinterprets every stored amount by 10^n. Only the base currency is protected.
- Rates (`ExchangeRateController.php:53`): `0.00000001` and `99999999.99999999` are both accepted (201). There is no sanity bound or deviation guard against the previous rate, so a typo or abuse changes all converted prices. A manual row for the same pair on the same day is also accepted (201).
- Rate update (`ExchangeRateController.php:63`): `persist()` on an existing row resets `valid_from => now()` when omitted, forces `source = 'manual'`, and overwrites `created_by`. This rewrites history of provider rows. In one run an update returned 500 (a collision with another manual row of the same pair); in a clean run it succeeded, so the collision path is plausible but only observed once.
- Fix: refuse deletion of currencies, locales and channels that are referenced (409, like Tax), and always keep one active default channel. Lock `decimals` once any document or price exists (or require a migration action). Add rate bounds plus a configurable maximum deviation (for example reject more than 50 percent from the last rate unless confirmed). Make historic rates immutable (new row instead of update). Keep the provider source on edit.

### MEDIUM

**F7. Authorization gaps in nested/included data.**
- `?include=addresses` on `GET /admin/customers/{id}` returns the addresses (street, phone, tax id) for a token holding only `customer.customers.view`. It does not require `customer.addresses.view` (probe: 200 with full address). Conversely, `customer.addresses.view` alone lists any customer's addresses via `/customers/{c}/addresses` without `customer.customers.view` (probe: 200). The permission split is therefore not enforced. `CrudController::find()` applies `allowedIncludes` with no per-include policy.
- `catalog.variants.generate` permission exists (`CatalogServiceProvider.php:35`) but is never checked. The generate endpoint checks `catalog.products.update` plus `catalog.variants.create` (`VariantController.php:41-42`), so granting or withholding `generate` has no effect.
- `ProductPayload` allows `is_visible` with only `update`, bypassing `publish` (a draft/active product can be hidden or shown without the publish permission).
- Fix: policy check per include, drop or honor the `generate` permission, require `publish` for `is_visible` changes on active products.

**F8. Variant generation can run for 15 s and issue 15,000 queries (DoS by an authenticated admin).**
- `GenerateVariants` at the 5000-combination limit (`CombinationPlanner::DEFAULT_LIMIT`): dry run 0.07 s (10 queries, 688 KB response). Real run **15.4 s, 15,009 queries, 5000 variants**, in one transaction holding a `lockForUpdate` on the product. The loop in `GenerateVariants.php:72` runs a `uniqueSku` existence query plus create plus attach per variant.
- Also `CombinationPlanner::plan` multiplies option sizes with `array_reduce` on ints. A very large option set overflows to float and raises a `TypeError`, not the `tooManyCombinations` error.
- Fix: batch insert, preload the SKU set, lower the default limit (for example 500) with a queued job above it, set a per-request time limit, and compute the product with an early exit.

**F9. Reverse-charge relies on a caller-asserted status.**
- `POST /admin/tax/calculate` with `customer: {type: business, tax_id_status: valid}` and no tax id at all returned tax 0 and `reverse_charge: true`. `RuleEvaluator.php:28` compares the string status only. Today only admin tokens with `tax.rates.view` can reach it, so there is no anonymous exploit. But the `TaxCustomerData` contract (`taxIdStatus`) has no provenance (no `verified_at`, no value object issued only by `TaxIdValidator`). The data model (`docs/architecture/data-model.md:777-780`) documents `tax_id_status`/`tax_id_verified_at` columns, and Customer has none. When Sales/B2B passes client data in Phase 4+, this becomes a zero-tax bypass.
- Also: the sandbox accepts `customer.customer_id` from the request, which selects exemption certificates. A `tax.rates.view` token can probe which customers have certificates.
- Fix: introduce a `VerifiedTaxId` value object produced only by the validator (with `checked_at` and TTL); the calculator must not accept a bare status. Require a non-empty `taxId` plus an origin country for reverse-charge rules. Gate `customer_id` in the sandbox behind a separate permission.

**F10. Core test suite is red because of Phase 3.**
- `modules/Core/tests/Feature/SecurityRegressionTest.php:65` asserts `/admin/catalog` returns 403 as an "empty cluster". Catalog now populates it, so the route correctly redirects (302). The assertion is stale. `/admin/catalog` is no longer a valid empty-cluster example (use a still-empty cluster, for example warehouse). Phase 3 closed with a failing test in the Phase 2 regression file.

**F11. Customer anonymize/update race (TOCTOU).**
- `UpdateCustomer`/`SaveAddress` check `isAnonymized()` on an in-memory model. Probe: load model, anonymize through another instance, then `UpdateCustomer` on the stale instance: **accepted**, and the DB row contained `first_name = Resurrected`. PII can be written after erasure.
- Fix: `lockForUpdate()` and re-check inside the transaction, or a DB `CHECK` (`anonymized_at IS NULL OR phone IS NULL ...`).

**F12. Restore and uniqueness edge cases.**
- Restoring a soft-deleted customer when a new customer holds the same email raises `UniqueConstraintViolationException` (500). The partial unique index is on `lower(email) WHERE deleted_at IS NULL`. Probe confirmed. The Filament `RestoreAction` has no pre-check.
- Product `slug.*` has no uniqueness check or index (`ProductPayload.php:33`; no slug index in the migration): two products with slug `same` both got **201** and storefront lookup `->first()` becomes ambiguous. Slug lookups (`slug->>'en'`) have no index, so they are sequential scans on the hot storefront path.
- `PUT /products/{id}` `If-Match` is compared outside the transaction (`ProductController.php:83`) and `lock_version` is incremented afterward: a lost update remains possible. `If-Match` is optional.
- Concurrent SKU creation relies on the unique index and would surface as a 500 (unique violation is not mapped to 409/422). Inferred, not probed.

**F13. Deleting an option value that variants use is allowed.**
- `DELETE /options/{o}/values/{v}` returned 204 while two active variants referenced it. The links remain but the value is gone, leaving active, sellable variants with a missing option value. No in-use check (`OptionValueController::destroy`).

### LOW

- **L1.** Option `config` is a free-form array (`OptionController.php:56`). `min_days`/`max_days` are interpolated into `DateTime::modify()` (`OptionRuleEngine.php:276`) unvalidated. `config.regex` is not compile-checked, so an invalid regex rejects every input. ReDoS was tested: `^(a+)+$`, `^(a|aa)+$`, `^(\w+\s?)*$` all return "Backtrack limit exhausted" in 0 s, so it is bounded. A 100 KB entry was processed in 0.01 s. No cap on entry length unless `max_length` is configured.
- **L2.** VIES URL path built from request input (`ViesTaxIdValidator.php:32`: `/ms/{$country}/vat/{$number}`) is not URL-encoded; `/`, `?` and `#` survive the cleanup regex. The host is config-pinned, so this is path injection on a trusted host only. Encode both segments. Rate providers use hard-coded HTTPS hosts (no SSRF), but follow redirects (`Http::get`); add `withoutRedirecting()`.
- **L3.** Tax calculate: `lines.*.amount` has no max (`PHP_INT_MAX` gives a 500), no cap on number of lines (3000 lines took 0.93 s and 1.6 MB; unbounded beyond that), `quantity` is accepted but ignored (`1e5`, `-1` and `0.0000001` give identical results), and negative amounts silently produce net 0 (no credit-note semantics). Add `max` on lines (for example 500) and amounts, drop or honor `quantity`, and reject or implement negatives.
- **L4.** `abort(404, "Unknown channel [{$code}]")` echoes the raw `X-Channel` header (`ResolveCommerceContext.php`); the Problem Details body shows a fixed "Not Found" title in my probe, so there is no reflection today, but the message is passed as `detail` input. Header/injection probes (`<script>`, SQL-ish, 5000-char value, huge/junk `Accept-Language`) all behaved safely (404/200/422). `X-Channel` lets any caller enumerate channel codes.
- **L5.** `RateLimiter::for('api')` keys by `$request->user()` (`CoreServiceProvider.php:70`), but `throttle:api` runs before `auth:sanctum`, so the key is always the IP. Admin tokens behind a shared NAT share one bucket.
- **L6.** Phase 2 H3 (idempotency race, cache-based) is not fixed: `EnsureIdempotency` has no `core_idempotency_keys` table. Every Phase 3 admin route now uses it, so the race (double execution of POST /customers, generate, anonymize) is inherited.
- **L7.** Customer search index mismatch: GIN trigram index is on `first_name || ' ' || last_name || ' ' || email` but `Customer::search()` queries `email ILIKE`, `phone ILIKE` and the name concat separately, so the index is not used. `/admin/customers?filter[search]` will sequential-scan.
- **L8.** `Catalog` hard-depends on `Tax` (`module.json`) yet `ProductPayload::taxClassId()` silently returns `null` when `TaxClassDirectory` is unbound. Either the dependency is soft (then remove the hard dependency) or hard (then drop the fallback).
- **L9.** Customer API accepts raw HTML in names (`<script>alert(1)</script>` stored, 201). Filament escapes on output, but any other consumer (emails, PDFs) must too. Two addresses both flagged `is_default_billing` on create returned 201 (the last wins via `KeepsSingleFlag`): acceptable, but undocumented.
- **L10.** `CrudController` accepts both PUT and PATCH, but `ExchangeRateController` and others require full bodies on PATCH (`The base field is required`), so PATCH behaves like PUT. Document or use `sometimes`.

### Checked and found sound

- Nested routes are scoped through the parent relation: `customers/{customer}/addresses/{address}`, `options/{option}/values/{value}`, `products/{product}/rules/{rule}` return 404 for foreign ids. Variants are authorized by the variant policy.
- Token abilities: `ResourcePolicy::check` is applied (tested with a token carrying only `customer.groups.view`: 403 on customers). `variants/bulk` uses `ResourcePolicy::check` directly.
- Tax: 400 randomized documents (inclusive/exclusive, discounts, shipping, 5 countries, seeded `mt_srand(4242)`) show net sum, tax sum, gross and summary rows all consistent (0 violations). Deleting a used tax class or zone returns 409. Overlapping rates are blocked by the `EXCLUDE USING gist` constraint plus a 409 mapping; `btree_gist` is created in the Core migration.
- Raw SQL: all `whereRaw`/`orderByRaw` fragments bind user input (`slug->>?`, `attributes ->> ?`, `TranslatedSort` binds the locale; the property comes from the allow-list). `LikeEscape` is used for LIKE terms. No injection found.
- Store lists exclude drafts, hidden, archived and future-dated products; the `show` endpoint 404s on them. Store index with all includes costs 7 queries for 15 products. Admin index with includes is flat at 3 queries (no N+1). The 305 queries I first observed came from my own probe setup.
- Option rule grammar has no regex and no code evaluation; evaluation recursion is bounded by JSON depth. `GenerateVariants` is idempotent (unique `(product_id, combination_hash)` index plus product row lock).
- Customer events carry only ids for update/group-change/anonymize. Outbox writes happen inside the action transactions. Activity log options exclude PII.
- Rate providers (CBR, ECB) are pinned to hard-coded HTTPS hosts and parse with `SimpleXMLElement` without `LIBXML_NOENT`.
- `Money` allocation/rounding paths used by Tax pass the unit tests (`TaxMathTest`).

---

## 3. ADR and documentation deviations introduced or confirmed in Phase 3

| Reference | Requirement | Reality | Status |
|---|---|---|---|
| `module-contracts.md:570-571` (ADR 0007) | `catalog.product.published` / `catalog.product.archived` events | `modules/Catalog/src/Domain/Events` is empty. `ChangeProductStatus` emits nothing | Missing |
| ADR 0007 | Events for Localization (rate changes) and Tax (rate changes) | `Domain/Events` empty in both | Missing (confirm if Phase 3 scope) |
| `api.md:81` | `POST /admin/exchange-rates/fetch` | Not implemented. Fetching exists only as a Filament action | Missing |
| `api.md` | `POST /admin/products/{id}/configure` | Implemented only as `POST /store/products/{id}/configure` | Deviation |
| `api.md` | Permissions named `.read` (for example `localization.rates.read`) | Permissions are `.view` | Naming deviation |
| `api.md` | Documented store routes (`attributes/filterable`, `availability`, `prices/quote`, ...) | Not present (later phases) | Out of Phase 3 |
| `api.md` | Admin delete/read-by-id routes for these resources | Implemented but not listed in the doc | Doc drift (about 60 routes) |
| `data-model.md:777-780` | `tax_id_status`, `tax_id_verified_at`, `catalog_product_units` | No such columns or table in the Phase 3 migrations (companies are a later module) | Gap, relevant to F9 |
| ADR 0003 | Money scale stability | Currency `decimals` mutable after use (F6) | Deviation |
| ADR 0006 | Inclusive prices: net + tax = gross | Verified by probe (good) | OK |
| ADR 0008 | Idempotency via DB table, process-safe | Cache-based (Phase 2 H3 still open) | Carried over |
| ADR 0008 | Problem Details | Present with `code` field. 404 no longer leaks model names (improved vs Phase 2) | Improved |
| ADR 0001 | Cross-module access through contracts only | Customer and Catalog validate with `exists:loc_*` against Localization tables (`AddressRules.php:30`, `CustomerController.php:76`, `ProductPayload.php:35`). Dependencies are declared, but this is table-level coupling that deptrac cannot see | Soft deviation |

Boundaries: deptrac reports 0 violations, and `module.json` `depends_on` matches actual imports (Catalog uses 2 Tax contracts and 1 Localization contract; Customer and Tax import only Core and allowed modules). The deptrac rules do not detect raw table coupling.

---

## 4. Coverage gaps (important behaviors with no test)

1. Product bulk actions (`changeStatus`, `archive`): no test at all, which is how F1 and the `TypeError` shipped.
2. Any negative public-API input for `configure`, the `attributes` filter and the `selections` shape (F4).
3. Store resource leakage: no test asserts that non-public attributes, inactive variants or inactive categories are hidden (F2, F3).
4. Customer erasure of soft-deleted customers, outbox/webhook scrubbing, and export of deleted customers (F5). The anonymize test checks only the `cust_*` and activity tables.
5. Include-level authorization (`include=addresses`) and the per-permission split (F7).
6. Localization: deletes of referenced currency/locale/channel, `decimals` change, rate bounds and rate update semantics (F6).
7. Concurrency: stale-model update after anonymize (F11), parallel `GenerateVariants`, concurrent SKU/slug creation, idempotent replay of Phase 3 POSTs.
8. Production mode: `Model::shouldBeStrict(! isProduction())` (`CoreServiceProvider.php:58`) means tests and local runs throw on lazy loading, missing attributes and silently discarded attributes, while production silently tolerates them. There is no test or CI job with `APP_ENV=production`, so behavior differences (discarded fillables) are never exercised.
9. Migration rollback round trip (`migrate:rollback`), not executed here.
10. Tax: negative amounts, huge amounts, line-count limits, VIES failure modes with `Http::fake`.
11. Flakiness: no Faker values are asserted in Phase 3 tests (no `fake()`/`faker` in the four modules' tests). The Customer factory generates random names that the tests do not assert on. No flaky test observed in a single run; I did not repeat runs.

---

## 5. Assembling a customer solution by config (`MODULES_ENABLED` / `MODULES_DISABLED`)

| Config | `php artisan module:list` | Result |
|---|---|---|
| `Core,Identity,Localization` | Core, Identity, Localization on. Catalog, Customer, Tax off | OK. 57 routes under admin and 37 under `api/v1`. `CurrencyProvider` resolves to `DatabaseCurrencyProvider`. `TaxCalculator` not bound. Catalog classes remain autoloadable but inert |
| `Core,Identity,Localization,Customer` | Customer on, Catalog and Tax off | OK |
| `Customer` | Pulls in Core, Localization, Identity (core) | OK, transitive resolution |
| `Catalog` | Pulls in Core, Localization, **Tax**, Identity | OK. Tax is auto-enabled because Catalog depends on it |
| `MODULES_DISABLED=Tax` (Catalog enabled by default `*`) | `ModuleDependencyException: Module [Tax] required by [Catalog] is explicitly disabled.` | Correct, clear failure |
| `MODULES_ENABLED=Catalog MODULES_DISABLED=Tax` | Same exception | Correct |
| `MODULES_DISABLED=Localization` | `Module [Localization] required by [Catalog] is explicitly disabled.` | Correct |
| `Core,Identity` | Only the two core modules | OK. `about` boots |

So "Catalog without Tax" fails clearly only when Tax is *explicitly* disabled; with `MODULES_ENABLED` it is pulled in automatically. That matches the Phase 2 design. Phase 2 M5 (core modules can be disabled) was not retested.

Caveat: `routes:cache`/`config:cache` bake in the module set, and migrations of disabled modules are not run. Switching sets on an existing DB leaves orphan tables and role permissions of the disabled modules (Phase 2 M6 still applies).

---

## 6. What must be fixed before Phase 3 can close

Blocking:
1. F1: authorize product bulk actions per record and fix the `ProductStatus::from` `TypeError`. Add regression tests.
2. F2, F3: stop leaking attributes, inactive variants and inactive categories on the store API. Add leak tests.
3. F4: validate and harden `configure` and the `attributes` filter against nested/odd input. Add tests for 422 instead of 500.
4. F5: remove email from the outbox payload or scrub on anonymize, and make erasure and export work for soft-deleted customers.
5. F6: guard Localization deletes (409), lock `decimals` once used, add rate bounds, and make historic rates immutable.
6. F10: fix the stale P10 assertion so the Core suite is green.

Should fix in the same revision:
7. F7 (include authorization and the dead `generate` permission), F8 (batch generation and lower limit), F9 (verified tax-id value object), F11 (race), F12 (restore collision, slug uniqueness and index), F13 (option-value in-use guard), L6 (DB-backed idempotency).
8. Run the `migrate:rollback` round trip and an `APP_ENV=production` test pass in CI.

Evidence required for re-assessment:
- Pest output for the new regression tests listed above, plus all module suites green (target: 0 failed).
- Probe re-run outputs for `PROBE-attr-leak`, `PROBE-index-variants`, `PROBE-configure[...]`, `PROBE-bulk`, `PROBE-gdpr` and `PROBE-softdel` showing the fixed behavior.
- Migration rollback log, and a CI run URL.

**Estimated effort:** 3 to 5 developer-days for the blocking items plus tests; one more revision cycle expected.
