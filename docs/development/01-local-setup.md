# Локальная разработка

## Требования

- **PHP 8.5** (composer требует `php: ^8.3`; проектные правила — PHP 8.5), расширения под PostgreSQL (`pdo_pgsql`, `pgsql`), Redis, `intl`, `mbstring`, `zip` и т.п.;
- **Composer 2**, **Node.js 20+** (в окружении разработки Node 26), **npm**;
- **PostgreSQL 16**, **Redis 7** (можно через Docker);
- Docker + Docker Compose (рекомендуется).

## Сервисы (docker-compose.yml)

`docker compose up -d` поднимает:

| Сервис | Порт хоста | Назначение |
|---|---|---|
| `pgsql` (PostgreSQL 16) | `FORWARD_DB_PORT` или **5433** | основная БД `lec` / `lec` / `secret` |
| `pgsql-test` (PostgreSQL 16, tmpfs) | `FORWARD_TEST_DB_PORT` или **5434** | БД `lec_test` для тестов |
| `redis` (Redis 7) | `FORWARD_REDIS_PORT` или **6380** | кэш + очереди |
| `mailpit` | **8026** (UI), **1026** (SMTP) | перехват почты |

## Установка

```bash
git clone <repo> && cd <repo>
docker compose up -d

composer install
cp .env.example .env
php artisan key:generate

# БД
php artisan migrate --seed
# = миграции + SyncPermissions + демо-админ + сиды модулей (permissions:sync внутри)

# Фронтенд
npm install --ignore-scripts
npm run build        # или npm run dev / composer run dev
```

Скрипт `composer setup` делает установку целиком. Есть и `composer run dev` (artisan dev + vite).

### `.env` — ключевые значения (см. `.env.example`)

```dotenv
APP_NAME="LEC Foundation"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8020            # в .env.example: http://localhost:8010; укажите порт вашего serve
APP_LOCALE=ru
APP_FALLBACK_LOCALE=en

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5433
DB_DATABASE=lec
DB_USERNAME=lec
DB_PASSWORD=secret

SESSION_DRIVER=database
CACHE_STORE=redis
QUEUE_CONNECTION=redis
REDIS_CLIENT=predis
REDIS_HOST=127.0.0.1
REDIS_PORT=6380
REDIS_PASSWORD=null

MAIL_MAILER=smtp
MAIL_HOST=127.0.0.1
MAIL_PORT=1026

MODULES_ENABLED=*                         # или список; зависимости и core подтягиваются
MODULES_DISABLED=
BASE_CURRENCY=RUB                         # базовая валюта
CONTENT_LOCALES=ru,en                     # локали контента

# Демо-админ при seed:
SEED_ADMIN_EMAIL=admin@lec.test           # default admin@lec.test
SEED_ADMIN_PASSWORD=admin-password-local  # default admin-password-local (только локально!)
```

**Пароли и ключи** (`APP_KEY`, `DB_PASSWORD`, `REDIS_PASSWORD`, токены) — только в `.env`, не в коммитах.

## Запуск

```bash
php artisan serve --port=8020     # приложение + админка /admin
npm run dev                        # Vite dev server (hot reload) — параллельно
# или одной командой:
composer run dev
```

- Админка: `http://localhost:8020/admin`, вход `admin@lec.test` / `admin-password-local` (или ваши `SEED_ADMIN_*`).
- Почта: http://localhost:8026 (Mailpit).
- Health-check: `GET /up`.

### Очереди (нужны!)

`QUEUE_CONNECTION=redis`; доменные события, **outbox relay**, доставка вебхуков и письма идут через очереди:

```bash
php artisan queue:work redis        # worker
php artisan outbox:relay            # (если нужен ручной запуск relay; обычно через scheduler)
php artisan schedule:work           # планировщик (в production — cron `schedule:run` каждую минуту)
```

Без worker'а вебхуки и уведомления не доставляются.

## Фронтенд

- `npm run build` — продакшен-сборка в `public/build`. Если изменения не видны или ошибка `Unable to locate file in Vite manifest`, выполните `npm run build` или поднимите `npm run dev`.
- Tailwind 4 + Filament-тема `resources/css/filament/admin/theme.css`.

## Тесты

Отдельная БД `pgsql-test` :5434. `php artisan test --compact`. См. [06-testing.md](06-testing.md).

## Полезные команды

```bash
php artisan list                     # все команды
php artisan route:list --except-vendor
php artisan tinker
php artisan permissions:sync
php artisan module:boundaries        # перегенерировать deptrac.yaml
php artisan module:list              # список модулей
php artisan make:module ClientAcme --depends=Catalog
vendor/bin/pint --dirty --format agent   # стиль перед коммитом
composer ci                          # полный CI
```

## Laravel Boost (MCP для AI-ассистентов)

Проект содержит `laravel/boost` (`boost.json`, `.mcp.json`); правила в `AGENTS.md`. Перед изменениями, зависящими от API пакетов Laravel, используйте поиск по документации (`search-docs`).
