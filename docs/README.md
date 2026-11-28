# Документация LEC Foundation

Единая точка входа. Документация разделена на **для пользователей** (работа в админ-панели) и **для разработчиков** (развёртывание, архитектура, расширение), плюс справочные разделы.

Корневой обзор проекта — [../README.md](../README.md). Краткая архитектура на английском — [../ARCHITECTURE.md](../ARCHITECTURE.md).

---

## 📘 Для пользователей — [users/](users/README.md)

Пользователи работают в админ-панели Filament `/admin`. Разделы не требуют знания кода.

| Документ | О чём |
|---|---|
| [users/README.md](users/README.md) | Обзор, глоссарий, общие принципы |
| [users/01-getting-started.md](users/01-getting-started.md) | Вход, демо-доступ, первый обзор, навигация, профиль |
| [users/02-admin-panel.md](users/02-admin-panel.md) | Карта панели, группы, кластеры, дашборд, таблицы, формы, переводы, деньги, статусы, права |
| [users/03-catalog.md](users/03-catalog.md) | Товары, варианты, движок опций и правил, категории, бренды, атрибуты |
| [users/04-pricing.md](users/04-pricing.md) | Прайс-листы, цены, правила, приоритеты, валюты |
| [users/05-inventory.md](users/05-inventory.md) | Склады, остатки, движения, резервы, допуск минуса, приёмка/перемещение/корректировка |
| [users/06-customers.md](users/06-customers.md) | Клиенты, типы, статусы, группы, адреса, анонимизация, экспорт |
| [users/07-tax.md](users/07-tax.md) | Налоговые зоны, классы, ставки, правила, освобождения, проверка налоговых ID |
| [users/08-localization.md](users/08-localization.md) | Локали, валюты, курсы, страны/регионы, каналы, единицы измерения |
| [users/09-webhooks.md](users/09-webhooks.md) | Вебхуки: события, подпись HMAC, доставки, ретраи, dead-letter |
| [users/10-users-and-roles.md](users/10-users-and-roles.md) | Пользователи, роли, права, API-токены, журнал действий |
| [users/11-tenancy.md](users/11-tenancy.md) | Модуль Tenancy: тенанты и дистрибьюторы |
| [users/12-api-quickstart.md](users/12-api-quickstart.md) | Быстрый старт интеграции по REST API |
| [users/13-marketing.md](users/13-marketing.md) | Акции, сегменты, кампании; движок скидок и ограничения текущей версии |
| [users/14-analytics-and-social.md](users/14-analytics-and-social.md) | Analytics и SocialPromotion: что уже есть, а что только в roadmap |

Глубокая IA админки (контракт для дизайна и разработки) — [ux/admin-ia.md](ux/admin-ia.md). Персоны — [spec/personas.md](spec/personas.md).

---

## 🛠 Для разработчиков — [development/](development/README.md)

| Документ | О чём |
|---|---|
| [development/README.md](development/README.md) | Обзор раздела |
| [development/01-local-setup.md](development/01-local-setup.md) | Требования, Docker, `.env`, установка, запуск, очереди, фронтенд |
| [development/02-architecture.md](development/02-architecture.md) | Модульный монолит, слои, конвенции данных, события, инфраструктура |
| [development/03-module-system.md](development/03-module-system.md) | `module.json`, `ModuleServiceProvider`, границы, `make:module`, точки расширения |
| [development/04-api-development.md](development/04-api-development.md) | REST API v1: конвенции, добавление эндпоинтов, права, Problem Details, идемпотентность |
| [development/05-admin-panel-development.md](development/05-admin-panel-development.md) | Filament 5 в модулях: ресурсы, кластеры, Policy, компоненты, дашборд |
| [development/06-testing.md](development/06-testing.md) | Pest 4, сьюты, фабрики, запуск, тестовая БД |
| [development/07-code-quality.md](development/07-code-quality.md) | Pint, PHPStan, deptrac, `composer ci` |
| [development/08-contributing.md](development/08-contributing.md) | Git-воркфлоу, стиль кода, конвенции, ADR, правила проекта |
| [development/09-marketing-module.md](development/09-marketing-module.md) | Движок промо, DTO, условия/действия, сегменты, расхождения с ADR-0011 |
| [development/10-module-status.md](development/10-module-status.md) | Фактическое состояние всех модулей и roadmap-фаз |

---

## 📚 Справочные разделы

| Раздел | Содержание |
|---|---|
| [ARCHITECTURE.md](../ARCHITECTURE.md) | Краткая архитектура проекта (EN) |
| [architecture/api.md](architecture/api.md) | Каталог REST API v1 |
| [architecture/data-model.md](architecture/data-model.md) | Модель данных |
| [architecture/module-contracts.md](architecture/module-contracts.md) | Контракты между модулями и события |
| [adr/](adr/README.md) | Architecture Decision Records (0001–0012) |
| [ux/](ux/admin-ia.md) | Информационная архитектура админ-панели |
| [spec/](spec/backlog.md) | Discovery: бэклог, персоны, трассируемость |
| [spec/roadmap-marketing-social-analytics.md](spec/roadmap-marketing-social-analytics.md) | Roadmap и список задач: маркетинг, продвижение в соцсетях, аналитика |
| [qa/](qa/phase-2-gate.md) | QA-гейты фаз |

## Общие соглашения документации

- Документация на русском; файл `ARCHITECTURE.md` на английском. Код и идентификаторы — как в исходниках.
- Ссылки — относительные. При добавлении документа обновляйте индексы (`docs/README.md`, `users/README.md`, `development/README.md`).
- Факты проверяются по коду: `php artisan route:list`, `composer show --direct`, `module.json`, lang-файлы. Устаревшие сведения помечайте.
