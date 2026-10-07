# Phase 2 (Foundation) Quality Gate: Reality Check

- Gate: NEXUS-Sprint Phase 2 (Foundation): Core + Identity + tooling
- Assessor: Reality Checker (integration / security review)
- Date: 2026-10-07
- Scope: `modules/Core`, `modules/Identity`, `app/Providers`, `bootstrap/`, `config/{modules,auth,sanctum}.php`, `deptrac.yaml`, `tests/Arch`, `.github/workflows/ci.yml`, `docker-compose.yml`
- Reference: plan `create-foundation-framework-for-polymorphic-chipmunk.md`, ADR 0001–0010, `docs/ux/admin-ia.md`

## Verdict: NEEDS WORK

**Overall rating: C+.** The tooling is green and the module mechanics work. But the authorization model that every later module will inherit has two confirmed **critical** privilege-escalation paths and four **high** issues. Security problems in the foundation are copied into every module built on top of it, so they must be fixed before Phase 3 (Catalog reference module) starts. The plan's Phase 4 gate ("0 critical/high") would fail today.

| Area | Status |
|---|---|
| Tooling (Pest, PHPStan L6, Pint, deptrac, composer audit) | PASS (with caveat: one arch rule is a false green, see M4) |
| Module registry / config-driven assembly | PARTIAL (works for Core+Identity; `core` flag not enforced; ModuleContract from the plan not built) |
| Identity authorization (roles, tokens, users) | **FAIL**: 2 critical, 2 high (empirically reproduced) |
| API infrastructure (Problem Details, idempotency, throttling) | **FAIL**: idempotency race; no rate limiting on API routes; ADR 0008 shape not met |
| Outbox / webhooks | PARTIAL: relay is correct for webhooks; in-process consumers bypass the outbox (ADR 0007 violation); SSRF |
| Phase 2 gate per plan ("CI green", Docker incl. php-fpm/horizon) | NOT EVIDENCED: repo has zero commits, CI never ran; compose lacks php-fpm/horizon |

---

## 1. Evidence: commands and results

| # | Command | Result |
|---|---|---|
| 1 | `PAO_DISABLE=1 php artisan test --compact` | **40 passed (137 assertions), 3.71 s**, exit 0 |
| 2 | `vendor/bin/phpstan analyse --memory-limit=1G --no-progress` | `{"result":"passed","errors":0}`, exit 0 |
| 3 | `vendor/bin/deptrac analyse --no-progress` | Violations 0, Allowed 39, Uncovered 552, exit 0 |
| 4 | `vendor/bin/pint --test` | passed, exit 0 |
| 5 | `php artisan module:boundaries --path=<scratch>` + `diff` vs `deptrac.yaml` | identical: deptrac.yaml is in sync with module.json |
| 6 | `php artisan module:list` | Core (yes), Identity (yes, depends Core) |
| 7 | `MODULES_ENABLED=Core php artisan module:list` | Core + Identity: core modules pulled in (correct) |
| 8 | `MODULES_DISABLED=Identity php artisan module:list` / `route:list --path=admin` | Identity **disabled even though `core: true`**. App boots with 12 admin routes and no Identity policies/gate. See M5 |
| 9 | `MODULES_DISABLED=Core ...` | `ModuleDependencyException: Module [Core] required by [Identity] is explicitly disabled.` (correct) |
| 10 | `MODULES_ENABLED=Nope ...` | fails fast with `ModuleDependencyException::missing` (correct) |
| 11 | `php artisan route:list --path=api [-v]` | 3 routes: `auth/token` (POST, throttle 10/1), `auth/me`, `auth/token` (DELETE). Middleware = `api`, `auth:sanctum` only |
| 12 | `tinker: app('router')->getMiddlewareGroups()['api']` | `[SubstituteBindings]` only: **no throttle** (H4) |
| 13 | `composer audit` | No advisories |
| 14 | `curl :8020/up`, `curl :8020/admin/login` | 200 in 0.022 s; 200 in 0.046 s |
| 15 | `git status` / `git log` | branch `main`, **no commits**; everything untracked. CI (`ci.yml`) has never run |
| 16 | `grep -rL "declare(strict_types=1)" modules/**/src` | `modules/Identity/src/Domain/Models/User.php` is missing it, yet the arch test "module code is strictly typed" passes (M4) |
| 17 | Security probe suite (scratch Pest file outside the repo, run against test DB 5434 via `vendor/bin/pest <file>`) | See table below |

### Security probe results (reproduced, not inferred)

| Probe | Scenario | Observed |
|---|---|---|
| P1 | Token of a user later set `is_active=false` calls `GET /api/v1/auth/me` | **200**: deactivated user keeps API access |
| P2 | `$superAdmin->can('delete', $superAdmin)` | **true**: self-delete guard bypassed by `Gate::before` |
| P3 | User with only `identity.users.{view,update}` + `identity.tokens.{view,create}` calls TokensRelationManager "issue" on a **super-admin's** record | **1 token created for the super-admin**, with abilities chosen by the attacker, and the plaintext was shown to the attacker |
| P4 | Same non-admin user edits the super-admin: `roles => []`, new password | **Password changed = true; still super-admin = false** (takeover + lockout) |
| P5 | User with `identity.roles.{view,update}` edits **own** role and ticks `identity.users.delete`, `identity.tokens.create`, `core.webhooks.create` | **hasPermissionTo('identity.users.delete') = true** (self-escalation) |
| P6 | `GET /api/v1/<route>/{user}` with unknown ULID; route throwing `AuthorizationException` | 404 body `"title":"No query results for model [Modules\\Identity\\Domain\\Models\\User] 01JABC..."`, type `http-404`. 403 type `http-403`, not `forbidden` |
| P7 | Create webhook endpoint `http://169.254.169.254/latest/meta-data/` | **Accepted**; delivery would POST there and store 2 KB of the response for admins to read (SSRF) |
| P10 | `GET /admin/catalog` (empty shared cluster) | 200 (empty page reachable by URL; hidden from nav) |

---

## 2. Findings ranked by severity

### CRITICAL

**C1. Any holder of `identity.users.update` can take over or demote a super-admin** (P4)
- `modules/Identity/src/Domain/Policies/UserPolicy.php:10-19` has no protection for super-admin targets. `modules/Identity/src/Filament/Resources/Users/Schemas/UserForm.php:55-63` (password) and `:81-87` (roles) let the editor remove the super-admin role (only *adding* it is disabled) and set a new password.
- Impact: a manager with user-edit rights resets the super-admin's password and logs in as them, or strips the last super-admin and locks the installation.
- Fix:
  1. `UserPolicy::update/delete` returns false when `$record->hasRole(SUPER_ADMIN) && ! $user->hasRole(SUPER_ADMIN)`.
  2. Role assignment: allow only roles whose permission set ⊆ the actor's permissions. Enforce this server-side in a `SyncUserRoles` Action, not via `disableOptionWhen`.
  3. Changing another user's password requires a separate permission (`identity.users.reset_password`) or a super-admin.
  4. Add regression tests for P4.

**C2. Any holder of `identity.tokens.create` can mint API tokens for any user, including super-admins (impersonation)** (P3)
- `modules/Identity/src/Filament/Resources/Users/RelationManagers/TokensRelationManager.php:61-90`: `authorize` checks only `create PersonalAccessToken`. The owner record is arbitrary. The ability list (`:102`) is every platform permission, intersected with neither the issuer's nor the owner's rights. The plaintext token is shown to the issuer.
- Because `ResourcePolicy::check` grants everything to a super-admin token that carries the ability, the issuer gains super-admin API power.
- Fix:
  1. Issue tokens only for yourself, or require `$issuer->hasRole(SUPER_ADMIN)` / an explicit `identity.tokens.issue_for_others` permission.
  2. Never allow issuing tokens for a user who outranks the issuer.
  3. Intersect abilities with `issuer ∩ owner` permissions server-side.
  4. Audit-log every issuance/revocation.
  5. Make expiry mandatory (ADR 0008: 90 days for admin).

### HIGH

**H1. Self-privilege escalation through the role permission matrix** (P5)
- `modules/Identity/src/Filament/Resources/Roles/Pages/SyncsPermissionMatrix.php:52,63` syncs whatever is in raw form state. `RolePolicy` (`modules/Identity/src/Domain/Policies/RolePolicy.php`) only protects the `super-admin` role name.
- Fix: a `SyncRolePermissions` Action that rejects permissions the actor does not hold (unless super-admin) and forbids editing a role the actor is assigned to. Validate the incoming values against `PermissionRegistry::all()` instead of letting spatie throw `PermissionDoesNotExist` (500).

**H2. Deactivated users keep working API tokens** (P1)
- `is_active` is checked only at `POST /auth/token` (`AuthTokenController.php:29`) and `canAccessPanel` (`User.php:53`). Sanctum has no `authenticateAccessTokensUsing` hook, and deactivation (`UsersTable.php:86`, `UserForm` toggle) does not revoke tokens.
- Fix: in `IdentityServiceProvider::bootModule` add `Sanctum::authenticateAccessTokensUsing(fn ($token, bool $valid) => $valid && $token->tokenable?->is_active)`. Also delete tokens on deactivation (model observer on `is_active` false).

**H3. Idempotency middleware has a double-execution race and diverges from ADR 0008**
- `modules/Core/src/Http/Middleware/EnsureIdempotency.php:34-44`: the cache lookup happens **before** the lock and is **not repeated after** acquiring it. Request B reads "no entry", A finishes, stores, and releases, then B acquires the lock and executes again: a duplicate order or payment.
- Lock TTL is 30 s (`:40`). A request running longer lets a duplicate run concurrently.
- Other defects:
  - All guests share one scope (`'guest'`, `:31`), so one guest can replay another guest's response if keys collide.
  - 4xx responses (401/409/429) are cached.
  - Only `Content-Type` is replayed, so `Location` is lost.
  - The fingerprint omits the query string.
  - Errors use generic `http-409`/`http-422` instead of `idempotency-key-in-use`/`idempotency-key-mismatch`, and there is no `Retry-After`.
- Fix:
  - Per ADR: `core_idempotency_keys` table with a unique `(scope, key)` row inserted as `processing` *before* executing (insert-or-conflict = the lock), then updated to `completed` with the response.
  - Scope by token id / cart token.
  - sha256 over method + full URI + body.
  - Do not persist 5xx/429.
- Also: the middleware alias `idempotent` is not applied to any route yet.

**H4. No rate limiting on the authenticated API**
- `CoreServiceProvider.php:61` defines `RateLimiter::for('api')`, but the `api` group contains only `SubstituteBindings` (evidence #12), and `ModuleServiceProvider.php:53` does not add `throttle:api`.
- Fix: `$middleware->throttleApi()` in `bootstrap/app.php` (or `->middleware(['api','throttle:api'])` in `ModuleServiceProvider`). Also add the ADR 0008 tiers (store guest 60/IP, admin 600/token, auth 10/IP+email).

**H5. SSRF via webhook endpoints, with response read-back** (P7)
- `WebhookEndpointResource.php:79-80` validates `url()` only (https only in production). `DeliverWebhook.php:45-57` follows redirects and stores the first 2 KB of the response, shown in `DeliveriesRelationManager` infolist.
- Fix:
  - Resolve the host and reject loopback, RFC 1918, link-local, ULA and metadata ranges at save *and* at send time (DNS rebinding).
  - `Http::withoutRedirecting()`.
  - https required except an explicit allowlist.
  - Truncate or omit response bodies for non-2xx.

### MEDIUM

**M1. Outbox guarantees are only half-implemented (ADR 0007)**
- `Outbox.php:36-39` dispatches in-process listeners with `event($event)` in `DB::afterCommit`. This is exactly the "lost between commit and queue" pattern ADR 0007 rejects. A crash after commit means Inventory/Finance/Marketing consumers never run. `core_inbox` exists but is unused.
- There is no `IntegrationEvent`, no `#[ConsumesEvent]`, and no `DeliverToConsumer`.
- `Outbox::record` does not assert `DB::transactionLevel() > 0`. Called outside a transaction, it gives no atomicity and dispatches immediately.
- `RelayOutbox.php:30-46` has head-of-line blocking: one malformed message (e.g. `json_decode` throws at `:63`) rolls back the batch forever. `attempts`/`last_error` columns are never written.
- Webhook retries live only as delayed queue jobs (`DeliverWebhook.php:92`). No sweeper re-dispatches `failed`/`pending` deliveries whose `next_attempt_at` has passed, so a lost Redis job means a lost delivery.
- Fix:
  - Relay fans out to consumers by name through the inbox.
  - Guard `record()` with a transaction assertion.
  - Per-message try/catch that increments `attempts` and sets `last_error` + `available_at` back-off.
  - A scheduled `webhooks:retry-due` sweeper.

**M2. `Gate::before` super-admin bypass defeats safety rules** (P2)
- `IdentityServiceProvider.php:49-55` returns `true` before `UserPolicy::delete` (self-delete) and `RolePolicy::update/delete` (super-admin role) are consulted. A super-admin can delete themselves or the `super-admin` role, which locks the installation.
- The existing test (`AdminPanelTest.php:84`) checks only a non-admin, so it is green while the rule is broken for the case it was written for.
- Fix: move invariant checks into policy `before()` hooks that return `false`, or use `Gate::after`, or have `Gate::before` return null for `delete`/`update` on `User`/`Role`.

**M3. RFC 9457 handler: dead branches and an information leak** (P6)
- `modules/Core/src/Http/ProblemDetails.php:38-40`: Laravel's `prepareException` converts `ModelNotFoundException` and `AuthorizationException` *before* render callbacks, so the `not-found`/`forbidden` branches never fire.
- The 404 title exposes `Modules\Identity\Domain\Models\User` and the queried id.
- The ADR 0008 fields `code`, `detail`, `trace_id` and `errors[{pointer}]` are missing. Codes `validation-error`/`server-error` differ from the ADR's `validation-failed`/`internal-error`.
- Fix: inspect `$e->getPrevious()`, emit fixed titles, add `code` + `trace_id`, and convert Laravel errors to JSON-pointer entries.

**M4. Architecture tests give false assurance**
- `tests/Arch/ArchitectureTest.php:10-13` ("strictly typed") passes although `modules/Identity/src/Domain/Models/User.php` lacks `declare(strict_types=1)`.
- ADR 0001 §6 rules are not tested: Actions `final` with a single `handle()`, controllers not using foreign models, Domain free of Filament. `User` (Domain) implements `Filament\Models\Contracts\FilamentUser` and uses `Filament\Panel`.
- Fix: correct the expectations (use explicit `Modules\Core`, `Modules\Identity` targets), add the missing rules, and move panel-access logic out of Domain (or record an ADR exception).

**M5. `core: true` modules can be disabled**
- `ModuleRegistry.php:95` applies `MODULES_DISABLED` after adding core modules. `MODULES_DISABLED=Identity` boots an app with no Gate/policies, no `permissions:sync`, while `config/auth.php` and `database/seeders/DatabaseSeeder.php` still hard-reference `Modules\Identity\…\User`.
- Fix: throw `ModuleDependencyException` when a core module is listed in `disabled`.

**M6. Permissions of temporarily disabled modules are silently wiped from roles**
- `SyncsPermissionMatrix.php:63` `syncPermissions()` with only the enabled modules' permissions. Saving any role while, e.g., Marketing is disabled deletes Marketing grants.
- Fix: sync only within the enabled set and keep the rest (`role->permissions->diff(registry)->merge(new)`).

**M7. Audit log covers almost nothing security-relevant**
- Only `User` logs `name,email,is_active` (`User.php:62-66`). There is no audit of role assignment, role permission changes, token issue/revoke, password changes, webhook endpoint create/update (URL/secret), or login.
- Fix: log these events, plus a `HasAuditLog` trait in Core, which the plan requires.

**M8. Money scale inconsistencies (ADR 0003)**
- `Money::plus/minus/compareTo/equals` (`Money.php:52-122`) ignore `$scale`. Adding scale-2 and scale-4 values of the same currency silently corrupts amounts.
- `MoneyCast::get` (`MoneyCast.php:30`) uses the ISO default scale, while `MoneyInput`/`MoneyColumn` use `CurrencyProvider::decimals()`. Once Localization overrides decimals, admin input and persisted values differ by 10^n.
- Fix: assert the same scale in all binary operations, and use `CurrencyProvider` in the cast.

**M9. `DocumentNumberGenerator` does not enforce its own contract**
- `DocumentNumberGenerator.php:20` opens its own transaction. Called outside the document's transaction, numbers can gap. ADR 0002 also requires the interface `Core\Domain\Contracts\SequenceGenerator`.
- `prefix`/`pattern` passed after the first call are silently ignored (`insertOrIgnore`).
- Fix: assert `DB::transactionLevel() > 0`, and bind it behind the contract.

**M10. Token lifetime**
- `/auth/token` defaults to 365 days (`AuthTokenController.php:41`). The admin UI allows no expiry (`TokensRelationManager.php:68`), and `sanctum.expiration` is null.
- ADR 0008 requires 90 days for admin tokens. Make expiry mandatory and capped.

**M11. Default seeded super-admin credentials**
- `database/seeders/DatabaseSeeder.php:22-23` falls back to `admin@lec.test` / `admin-password-local` with no environment guard.
- Fix: refuse to seed in production without `SEED_ADMIN_PASSWORD`.

### LOW

- **L1.** `DeliveriesRelationManager.php:67` "retry" has no `authorize()`. Retrying while the endpoint is disabled leaves the delivery `pending` forever. Re-enabling an endpoint does not reset `consecutive_failures` (20), so the next failure disables it again.
- **L2.** `WebhookSignature::verify` compares the whole header string, so whitespace or extra `v1` values fail. There is no multi-signature support for secret rotation.
- **L3.** `module:boundaries --path` treats absolute paths as relative to `base_path()` (crash seen during evidence #5).
- **L4.** `make:module` does not validate the name (`Str::studly` keeps `.`/`/`) and rewrites `composer.json` through `json_encode`.
- **L5.** Empty shared clusters (`/admin/catalog`, …) return 200 by direct URL (P10).
- **L6.** `MoneyInput` accepts 4 decimals and silently rounds HALF_UP to the currency scale (`MoneyInput.php` regex vs `Money::of`).
- **L7.** `/auth/token` has a timing difference between unknown email (no `Hash::check`) and wrong password, which enables user enumeration.
- **L8.** No pruning: `model:prune` is scheduled but no model is `Prunable`. There is no `core:outbox:prune`, and webhook deliveries are not pruned (ADR 0007 §9).
- **L9.** `POST /auth/token` with `abilities: []` behaves the same as omitting it (`filled()`). The contract is ambiguous, so document it or reject it.

---

## 3. Does the module system let a customer solution be assembled by config?

**Partially, but this is unproven at the scale that matters.**

What works (evidence #6–#10):
- `MODULES_ENABLED` / `MODULES_DISABLED` with transitive dependency pull-in, topological boot order, cycle and missing-module detection.
- Panel auto-discovery of `src/Filament/{Clusters,Resources,Pages,Widgets}` per enabled module.
- Module routes, migrations, lang and permissions only for enabled modules.
- deptrac regenerated from `module.json` and in sync.

Gaps:
1. Only 2 modules exist, both `core`. No optional module has ever been switched off, so "disable ERP without touching core" is untested.
2. `core: true` is not enforced (M5).
3. The plan's `ModuleContract` (`routes()`, `filamentPlugin()`, `navigationGroups()`, `settings()`) is replaced by conventions. There is no settings hook and no store/admin route split (ADR 0008 `/api/v1/store|admin`), so modules mount everything under `/api/v1/<anything>`.
4. Toggling modules corrupts role grants (M6).
5. Shared clusters for Catalog/Warehouse/Marketing/Customers live in Core and exist even when those modules are disabled (hidden from nav, reachable by URL).
6. A new customer module needs `make:module` + `composer dump-autoload`. This is acceptable, but `composer.json` already pre-declares PSR-4 roots for 11 non-existent modules.
7. `routes:cache` / `config:cache` bake in the module set. There is no documented "rebuild caches after changing MODULES_*" step.

---

## 4. ADR deviations

| ADR | Requirement | Implementation | Status |
|---|---|---|---|
| 0001 §3/§6 | Domain must not depend on Filament/Http | `Identity\Domain\Models\User` uses `Filament\Panel`, `FilamentUser`, `HasName` | Deviation |
| 0001 §6 | Arch tests: Actions final + single `handle()`, controllers don't use foreign models | Not tested; strict-types rule ineffective | Missing |
| 0001 §6 | Public layer includes `Application\DTO` | deptrac/make:module use `Application\Data` | Deviation (pick one, update ADR) |
| 0002 | Column `ulid`, trait `HasUlid`, `getRouteKeyName(): 'ulid'` | `public_id`, `HasPublicId` | Deviation (naming) |
| 0002 | `Core\Domain\Contracts\SequenceGenerator` | Concrete `Infrastructure\Sequences\DocumentNumberGenerator`, no contract | Deviation |
| 0003 | `Modules\Core\Domain\ValueObjects\Money`, `CurrencyMismatch` exception, `toMinor(): string`, `currency()`, `ofMinor(int\|string)`, `allocate(int ...$ratios)` | `Domain\Money\Money`, `InvalidArgumentException`, public props, `ofMinor(int)`, `allocate(array)` | Deviation |
| 0003 | `MoneyCast::using('subtotal_amount','currency')`; precision from `loc_currencies.decimals` | `MoneyCast::class.':currency'`; cast uses ISO defaults (M8) | Deviation |
| 0007 §1/§4/§5 | `IntegrationEvent`, consumers by name via `#[ConsumesEvent]`, `DeliverToConsumer`, inbox dedup | In-process `event()` after commit; inbox unused | **Major deviation** (M1) |
| 0007 §2 | Envelope with `aggregate{type,id,ulid,version}`, `correlation_id`, `causation_id`, `actor` | `{id,event,version,occurred_at,data}` | Deviation |
| 0007 §3 | Command `core:outbox:relay`, queues `events`/`webhooks` | `outbox:relay`, default queue | Deviation |
| 0007 §8 | Headers `X-Webhook-Signature/Id/Event`; 410 disables endpoint; disable after 50 failures | `Webhook-*` (no X-); 410 not handled; disables after 20 | Deviation |
| 0007 §9/§10 | Pruning (30/30/90 days); lag metric + alert | Not implemented | Missing |
| 0008 | `/api/v1/store/*` and `/api/v1/admin/*`; `ModuleContract::routes()` | Flat `/api/v1/*` via file convention | Deviation |
| 0008 | Problem Details with `code`, `detail`, `trace_id`, `errors[{pointer}]`; handler `ApiExceptionHandler` | Partial (M3) | Deviation |
| 0008 | Idempotency in `core_idempotency_keys`, token-scoped, sha256, `processing` state, `Retry-After` | Cache-based, user-scoped, sha1, race (H3) | **Major deviation** |
| 0008 | Rate-limit tiers; `ability:` middleware; `X-Request-Id`; admin token TTL 90 days; laravel-data DTOs for mass assignment | No throttle on API (H4); no `ability:` middleware; no request id; TTL 365 days; no DTOs | Deviation |
| Plan §1 | `ModuleContract`, `AggregateRoot`, `Sku`, `Quantity`, `HasAuditLog`, Settings framework, `CustomFields` | Only `RecordsDomainEvents` trait + custom-fields table; rest absent | Partially missing (may be Phase 3 scope; state explicitly) |
| Plan §6 Phase 2 gate | "CI green"; compose with php-fpm, pgsql, redis, horizon, mailpit | Repo has no commits so CI never ran; compose has pgsql, pgsql-test, redis, mailpit only; Horizon not installed | Not met |

---

## 5. Required fixes before Phase 2 can be marked READY

1. C1, C2, H1: rewrite Identity authorization around "never grant more than you hold; never act on someone who outranks you", implemented as Actions with server-side checks. Add the P3/P4/P5 probes as permanent regression tests.
2. H2: Sanctum `authenticateAccessTokensUsing` active-user check plus token revocation on deactivation.
3. H3: DB-backed idempotency per ADR 0008, including a concurrency test (two requests, same key, one execution).
4. H4: apply `throttle:api` to module route groups and add a test asserting a 429.
5. H5: SSRF guard on webhook URLs at save and send time, without redirects.
6. M1: either implement inbox-backed consumers per ADR 0007 or amend the ADR. At minimum, assert the transaction in `Outbox::record` and stop head-of-line blocking.
7. M2, M4, M5: fix the `Gate::before` ordering, the arch-test false green, and enforce `core: true`.
8. Make the first commit and get one real green run of `.github/workflows/ci.yml` (coverage `--min=70` has never been measured; no pcov/xdebug locally).

## 6. Evidence required for re-assessment

- CI run URL (green), including the coverage figure.
- Pest output with new tests:
  - non-admin cannot demote or reset a super-admin;
  - non-admin cannot mint tokens for others;
  - no self-escalation via role;
  - deactivated token returns 401;
  - concurrent idempotent POST runs once;
  - API returns 429;
  - private-IP webhook URL rejected;
  - super-admin cannot delete self or the super-admin role.
- `MODULES_DISABLED=Identity php artisan module:list` fails with a clear error.
- A third, non-core module (even a stub) enabled/disabled via `MODULES_ENABLED`, with `route:list` and panel navigation captured for both states.

**Estimated effort:** 2–4 developer-days for the critical/high items and their tests. One more revision cycle is expected before the gate passes.

---
Assessor: Reality Checker · Evidence: command outputs above; probe suite kept outside the repo (scratchpad) so no project source was modified · Re-assessment required after fixes.

---

## 7. Remediation (2026-10-07, round 1)

| Finding | Fix | Regression test |
|---|---|---|
| C1 super-admin takeover | `Identity\Domain\Services\Authority`: nobody acts on a user who outranks them; `UserPolicy::update/delete/restore` use it; role select limited to assignable roles + server-side rule | `PrivilegeEscalationTest` P4, P4b |
| C2 token minting for others | Tokens only for yourself (or by super-admin); abilities = owner ∩ issuer grantable, validated server-side; expiry required, default 90 d / max 365 d; issuance audited | P3 |
| H1 role self-escalation | `Authority::mergeRolePermissions`: only grantable permissions change, others (incl. disabled modules — M6) preserved; locked checkboxes in UI; `RolePolicy` forbids editing roles above you; changes audited (M7) | P5, audit test |
| H2 inactive users keep tokens | `Sanctum::authenticateAccessTokensUsing` checks `is_active`/trashed; deactivation and deletion revoke tokens | P1, P1b |
| H3 idempotency race | Lock acquired before lookup, lookup under lock, 120 s lock, per-token/user/IP scope, only 2xx stored | `ApiInfrastructureTest` |
| H4 no API rate limit | `$middleware->throttleApi()` | H4 |
| H5 SSRF | `OutboundUrlGuard` (private/reserved/metadata/credentials/scheme, https in prod) at save and before each delivery; redirects disabled; `WEBHOOK_ALLOWED_HOSTS` escape hatch | P7, P7b |
| M1 outbox | `Outbox::record` requires a transaction; per-message savepoint + back-off (poison messages no longer block); webhook retry sweeper every 5 min | `OutboxAndWebhooksTest` |
| M2 `Gate::before` | Removed; super-admin handled in `ResourcePolicy` so safety rules apply | P2 |
| M3 problem details | Original cause inspected; generic 403/404 titles; `code` + `trace_id` added | P6 |
| M4 strict types | `User.php` now `declare(strict_types=1)` | Arch suite |
| M5 core modules | Disabling a `core` module throws | M5 |
| M8 Money scale | Scale mismatch rejected; cast reads decimals from `CurrencyProvider` | `MoneyTest` |
| M9 sequences | `DocumentNumberGenerator` refuses to run outside a transaction | `DocumentNumberGeneratorTest` |
| M11 seeder | Refuses default admin credentials in production | — |
| L5 empty clusters | `Cluster::canAccess()` requires an accessible clustered component | P10 |

### Accepted ADR deviations (to be reflected in ADR addenda)
- **ADR-0002**: column/trait named `public_id` / `HasPublicId` (not `ulid` / `HasUlid`) — semantics identical.
- **ADR-0003**: `Modules\Core\Domain\Money\Money` namespace (not `ValueObjects`).
- **ADR-0008**: idempotency records stored in the cache store (Redis, 24 h TTL) instead of `core_idempotency_keys`; table kept for a later durable implementation.
- **ADR-0007**: in-process consumers currently run after commit via Laravel events; inbox-based named consumers (`core_inbox`) are scheduled for Phase 3 together with the first cross-module flow (OrderPlaced).
- **ADR-0001**: Domain enums/models may implement Filament presentation contracts (`HasLabel/HasColor/HasIcon`, `FilamentUser`) — pragmatic exception, vendor contracts only.

### Still open (not blocking foundation)
- Repository has no commits ⇒ CI has not run remotely (awaiting owner approval to commit).
- docker-compose has no php-fpm/Horizon service (Horizon not yet installed; queue runs via `queue:work`).
- Store/admin API split and `ModuleContract` routes: introduced with the first storefront module (Catalog).

---

## 8. Re-assessment (2026-10-07, after remediation round 1)

**Verdict: NEEDS WORK.** One finding still blocks (R2-H1). It is small (about 1 hour plus a test). Everything else from round 1 is fixed or reasonably accepted.

The coordinator asked that "repo has no commits / CI not run remotely" be treated as an owner-approval item. I have excluded it from the verdict.

### 8.1 Evidence

| Command | Result |
|---|---|
| `PAO_DISABLE=1 php artisan test --compact` | **60 passed (212 assertions)**, 5.92 s, exit 0 (was 40/137) |
| `vendor/bin/phpstan analyse --memory-limit=1G --no-progress` | 0 errors |
| `vendor/bin/deptrac analyse --no-progress` | 0 violations, 0 errors |
| `vendor/bin/pint --test` | passed |
| `MODULES_DISABLED=Identity php artisan module:list` | `Module [Identity] is a core module and cannot be disabled.` (M5 fixed) |
| `php artisan route:list --path=api -v` + authenticated flood probe | 120 × 200 then 5 × 429 (H4 fixed). Unauthenticated floods return 401 before the throttle runs, because `Authenticate` has higher middleware priority. Acceptable. |
| Probe suite v2 (scratchpad `Probe2Test.php`, test DB 5434 only) | Results below |
| OutboundUrlGuard fuzz (scratchpad `guard.php`, no DB) + `filter_var` matrix on PHP 8.5.11 | Results below |

### 8.2 Round-1 findings: re-test results

| ID | Probe | Round 1 | Now | Status |
|---|---|---|---|---|
| C1 | non-admin demotes / re-passwords super-admin | takeover | pw unchanged, still SA, page denied | **Fixed** |
| C2 | non-admin mints token for super-admin | 1 token | 0 tokens (action unauthorized) | **Fixed** |
| H1 | roles.update holder adds perms to own role | escalated | not escalated | **Fixed** |
| H2 | deactivated user's token on `/me` | 200 | 401 | **Fixed** |
| H3 | idempotency race | lookup before lock | lock → lookup under lock → execute; per-token/user/IP scope; only 2xx stored; `Location` replayed. Cross-token isolation verified (B6: second token with the same key executed independently, no replay) | **Fixed** (residual: see R2-L3) |
| H4 | API throttle | none | 429 after 120/min per token | **Fixed** |
| H5 | SSRF | metadata IP accepted | `169.254.169.254`, `::ffff:127.0.0.1`, `::ffff:7f00:1`, `[0:0:0:0:0:ffff:127.0.0.1]`, `localhost`, `localhost.`, `127.0.0.1.nip.io`, decimal `2130706433`, octal `0177.0.0.1`, hex `0x7f.0.0.1`, short `127.1`, `\@` / userinfo tricks: all rejected. Redirects disabled; re-checked before each send | **Mostly fixed** (see R2-M1, R2-M2) |
| M1 | outbox | no tx guard, HOL blocking | `Outbox::record` throws outside a tx; per-message savepoint + back-off + `last_error`; sweeper scheduled | **Fixed** (residual: R2-L1) |
| M2 | super-admin self-delete / delete SA role | allowed | both false | **Fixed** |
| M3 | Problem Details | class-name leak | `not-found`, generic title, `code`, `trace_id` | **Fixed** (`code` uses `not_found` while ADR 0008 uses `not-found`: align one of them) |
| M4 | strict types | missing on User | present | **Fixed** (other arch-rule gaps from M4 are still untested; non-blocking) |
| M5 | disable core module | allowed | throws | **Fixed** |
| M6/M7 | matrix wipes disabled-module grants / audit | wiped / none | preserved; role-permission changes and token issuance audited | **Fixed** |
| M8, M9, M11 | Money scale, sequences tx, seeder | — | verified in code + new tests | **Fixed** |
| L5 | `/admin/catalog` empty cluster | 200 | 403 | **Fixed** |

### 8.3 New findings: bypasses of the Authority rules

**R2-H1 (HIGH, blocking). Bulk "deactivate" bypasses Authority, so a non-admin can lock out every super-admin**
- Probe B2: a user with only `identity.users.view` + `identity.users.delete` runs the `deactivate` bulk action on a super-admin. Result: `is_active=false`.
- Because deactivation now revokes all tokens (`User.php:40`), the super-admin also loses API access, and `canAccessPanel` now denies their panel login. The per-record policy correctly says `update=false, delete=false` (probe B2b), but `modules/Identity/src/Filament/Resources/Users/Tables/UsersTable.php:78-89` authorizes only `deleteAny`, which has no per-record check. It then calls `$u->update(['is_active' => false])` on every selected record except self.
- Fix: inside the action, filter with `->filter(fn (User $u) => auth()->user()->can('update', $u))`, or use `authorizeIndividualRecords('update')` if available in Filament 5. Report the skipped records. Better: move this into a `DeactivateUser` Action that calls `Authority::canManageUser`, so the API and console cannot bypass it either. Add a regression test using the same B2 scenario.

**R2-M1 (MEDIUM). SSRF denylist misses special-purpose ranges that `FILTER_FLAG_NO_PRIV_RANGE | NO_RES_RANGE` does not cover on PHP 8.5**
- Accepted at save time (probe R-P7):
  - `http://100.100.100.200/latest/meta-data/`: **Alibaba Cloud metadata**, inside 100.64.0.0/10 (CGNAT);
  - `http://[64:ff9b::a9fe:a9fe]/`: NAT64 mapping of 169.254.169.254, which reaches metadata on NAT64/DNS64 networks.
- Also allowed by `filter_var` (matrix): `2002::/16` (6to4, e.g. `2002:7f00:1::`), `198.18.0.0/15`, `192.0.0.0/24`, multicast `224.0.0.0/4`.
- File: `modules/Core/src/Infrastructure/Webhooks/OutboundUrlGuard.php:46-50`.
- Fix: add an explicit CIDR denylist (100.64/10, 192.0.0/24, 198.18/15, 224/4, 240/4, 64:ff9b::/96, 64:ff9b:1::/48, 2002::/16, 2001::/32 Teredo). Unwrap embedded IPv4 (mapped, NAT64, 6to4) and re-check it. Add these to P7b.

**R2-M2 (MEDIUM). DNS-rebinding TOCTOU still possible**
- `OutboundUrlGuard::check` resolves with `dns_get_record` (`:58-63`). Guzzle/cURL then resolves again with `getaddrinfo` (`DeliverWebhook.php:45-50`). A low-TTL rebinding domain can return a public IP to the guard and `127.0.0.1` / `169.254.169.254` to cURL.
- The two resolvers also differ: `dns_get_record` ignores `/etc/hosts` and search domains.
- Today the response body is stored for admins to read, so this gives readable SSRF.
- Fix: have `check()` return the vetted IPs and pin the connection to them: `Http::withOptions(['curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"]]])`, or Guzzle `force_ip_resolve` plus a custom handler. Keep SNI/Host as the original hostname.

**R2-M3 (MEDIUM). Role editing can demote users who outrank the editor**
- Probe B1: an editor with `identity.roles.{view,update}` + `identity.users.view` edits a role whose permissions are all within their own. Another user (the "boss", who has more permissions) gets `identity.users.view` only through that role. After the editor clears the role, the boss lost `identity.users.view`.
- This breaks Authority invariant 2 ("nobody acts on a user who outranks them") indirectly, through a shared role. `Authority::canEditRole` (`Authority.php:80-85`) checks only the role's own permissions, not who holds it.
- Fix: `canEditRole` also requires `canManageUser($actor, $holder)` for every holder of the role (or for a super-admin actor). Alternatively, allow only additions within grantable scope when a holder outranks the actor.

**R2-M4 (MEDIUM). Restoring a deleted super-admin bypasses Authority**
- Probe B5: a holder of `identity.users.delete` restored a soft-deleted super-admin through `RestoreBulkAction` (`UsersTable.php:90`). `UserPolicy::restore` has the Authority check, but the bulk action authorizes only `restoreAny`.
- Restoring a deliberately removed super-admin (e.g. a departed employee) brings back a super-admin account.
- Fix: same as R2-H1, a per-record `restore` check in the bulk action and `restoreAny` limited accordingly.

**R2-M5 (MEDIUM, design decision). Peers can take over each other's accounts**
- Probe B3: two users with the same role (`identity.users.{view,update}`) can reset each other's passwords. `Authority::canManageUser` uses subset (⊆), so equal rank counts as "outranks".
- This is lateral movement, and audit attribution is lost.
- Fix (either): use a strict superset for password, email and role changes on *other* users, or add a separate `identity.users.reset_password` permission. Otherwise accept it explicitly in an ADR addendum.

**R2-L1 (LOW). Webhook sweeper edge cases**
- `RelayOutbox::sweepDueDeliveries` re-dispatches only `status = failed`. A delivery whose first job was lost stays `pending` forever.
- It does not guard against a still-queued delayed job: `DeliverWebhook::handle` does not check `next_attempt_at <= now()` and takes no row lock. A backlog of more than 5 minutes therefore causes duplicate sends, and each failed duplicate schedules its own retry chain.
- Receivers can dedupe on `Webhook-Id`, but job count grows.
- Fix: `lockForUpdate` + `next_attempt_at` check at the start of `handle`; include stale `pending`.
- Separately, poison outbox messages retry forever (capped at a 1 h back-off). Add a max-attempts dead state.

**R2-L2 (LOW). Token revocation by a lower-ranked user**
- Probe B4: a holder of `identity.tokens.delete` revoked a super-admin's token. `TokenPolicy` is the plain ResourcePolicy and does not consult `Authority::canManageUser` on the token owner. Impact is denial of service only.

**R2-L3 (LOW). Idempotency residuals (accepted ADR deviation aside)**
- Lock TTL is 120 s, so a request running longer can be duplicated.
- Guest scope is the client IP. Without correct `TrustProxies`, all guests behind one proxy/NAT share a scope, so one guest can receive another guest's stored response.
- Under cache eviction (Redis `allkeys-lru`) a key can disappear and the request re-executes.
- Use the cart token for guests (ADR 0008), `noeviction` for the idempotency store, and add `Retry-After: 1` on 409.

### 8.4 Accepted deviations (section 7): assessment

- ADR-0002 / ADR-0003 naming and ADR-0001 Filament contracts in Domain: acceptable once the ADR addenda are actually written. They are not written yet; make that a Phase 3 entry criterion.
- ADR-0008 cache-backed idempotency: acceptable for Foundation only with a Redis `noeviction` policy (or a dedicated store). Otherwise the guarantee is silently probabilistic. Record this in the addendum.
- ADR-0007 inbox consumers deferred to Phase 3: acceptable. No cross-module consumer exists yet. The OrderPlaced flow must not ship without them.
- docker-compose without php-fpm/Horizon, and the store/admin API split: acceptable deferrals, but they are tracked here because the plan made the former a Phase 2 gate item.

### 8.5 To reach READY

1. **R2-H1** (blocking): per-record authorization in the bulk deactivate action, plus a regression test.
2. Strongly recommended before Phase 3, because Catalog will copy these patterns:
   - R2-M4 (same fix pattern as R2-H1);
   - R2-M1 and R2-M2 (SSRF denylist + IP pinning);
   - R2-M3 (role edit vs holders).
3. Decide R2-M5 (fix or ADR addendum).

With R2-H1 fixed and covered by a test, I would rate Foundation **B / READY for Phase 3, conditional on** R2-M1…M4 being scheduled into the first Phase 3 iteration.

Assessor: Reality Checker · probes: scratchpad `Probe2Test.php`, `guard.php` (outside the repo; test DB 5434 only) · overall rating now **B-** (was C+).

## 9. Remediation round 2 (2026-10-07)

| Finding | Fix | Regression test |
|---|---|---|
| R2-H1 bulk deactivate | `authorizeIndividualRecords('update')` + `DeactivateUsers` Action re-checks `can('update')` per user | `R2-H1` |
| R2-M1 SSRF ranges | Explicit CIDR denylist (CGNAT incl. 100.100.100.200, 198.18/15, 192.0.0/24, multicast, reserved…), IPv4 unwrapped from ::ffff:, NAT64, 6to4, ::a.b.c.d | `P7` dataset (R2-M1 cases) |
| R2-M2 DNS rebinding | `OutboundUrlGuard::vet()` returns vetted IPs; delivery pinned with `CURLOPT_RESOLVE` | — (network) |
| R2-M3 shared roles | `Authority::canEditRole` requires the editor to outrank every other holder | `R2-M3` |
| R2-M4 bulk restore | `authorizeIndividualRecords('restore')` | `R2-M4` |
| R2-M5 peers | Outranking is strict (proper subset of permissions); self-edit still allowed | `R2-M5` |
| Low: duplicate sends / stuck pending | Atomic claim (`pending|failed` → `sending`, due-time check); sweeper handles stale `pending` and crashed `sending` | race test |
| Low: poison outbox | Parks after 10 attempts | — |
| Low: token revoke DoS | Revoke only own tokens or of users you outrank | token revoke test |
| Users table N+1 | Found by R2-H1 test under strict mode: eager-load `roles.permissions`, `permissions` | `R2-H1` |
| ADR addenda | Written for 0001, 0002, 0003, 0007, 0008 (incl. Redis `noeviction` requirement) | — |

Evidence: Pest 73 passed (236 assertions) · PHPStan 0 · deptrac 0 violations · Pint pass · Arch 5/5.
