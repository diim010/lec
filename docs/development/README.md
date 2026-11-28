# Документация для разработчиков

Развёртывание, архитектура, расширение, API, тестирование. Пользовательская документация — [../users/](../users/README.md).

## Разделы

| Документ | О чём |
|---|---|
| [01-local-setup.md](01-local-setup.md) | Требования, Docker, `.env`, установка, запуск, очереди, фронтенд, отладка |
| [02-architecture.md](02-architecture.md) | Модульный монолит DDD, слои, конвенции данных, события, инфраструктура |
| [03-module-system.md](03-module-system.md) | `module.json`, `ModuleServiceProvider`, границы deptrac, `make:module`, точки расширения |
| [04-api-development.md](04-api-development.md) | REST API v1: конвенции, добавление эндпоинтов, права, Problem Details, идемпотентность |
| [05-admin-panel-development.md](05-admin-panel-development.md) | Filament 5 в модулях: ресурсы, кластеры, Policy, компоненты, дашборд |
| [06-testing.md](06-testing.md) | Pest 4, сьюты, фабрики, запуск, тестовая БД |
| [07-code-quality.md](07-code-quality.md) | Pint, PHPStan, deptrac, `composer ci` |
| [08-contributing.md](08-contributing.md) | Git-воркфлоу, стиль, конвенции, ADR, правила проекта |
| [09-marketing-module.md](09-marketing-module.md) | Marketing: промо-движок, сегменты, кампании, тесты, расхождения с планом |
| [10-module-status.md](10-module-status.md) | Что реально реализовано: все модули, фазы roadmap, как проверить |

## Быстрая навигация по справочникам

- Корневой обзор — [../../README.md](../../README.md)
- Архитектура (EN) — [../../ARCHITECTURE.md](../../ARCHITECTURE.md)
- REST API v1 — [../architecture/api.md](../architecture/api.md)
- Модель данных — [../architecture/data-model.md](../architecture/data-model.md)
- Контракты модулей — [../architecture/module-contracts.md](../architecture/module-contracts.md)
- ADR — [../adr/README.md](../adr/README.md)
- UX/IA админки — [../ux/admin-ia.md](../ux/admin-ia.md)

## Стек (проверено `composer show --direct`, `package.json`)

**Backend:** PHP 8.5 (composer требует `^8.3`), Laravel 13, Filament 5, PostgreSQL 16, Redis 7, Sanctum 4; `brick/money`, `spatie/laravel-data`, `spatie/laravel-permission`, `spatie/laravel-query-builder`, `spatie/laravel-settings`, `spatie/laravel-translatable`, `spatie/laravel-activitylog`.
**Quality:** Laravel Pint, PHPStan (larastan), deptrac, Pest 4 + PHPUnit 12.
**Frontend:** Vite 8, Tailwind CSS 4, Geist; `npm run build` / `npm run dev`.
