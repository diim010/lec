# Contributing — рабочий процесс и конвенции

## Git

- Ветки от `main`; осмысленные коммиты (conventional commits по возможности); PR с описанием + ссылкой на задачу/ADR.
- `composer ci` зелёный перед мержем. `vendor/bin/pint --dirty --format agent`.
- **Не коммитить** `.env`, секреты, `vendor`, `node_modules`, `storage`, сгенерированные `deptrac.yaml` вручную (он генерируется командой), `.deptrac.cache`.
- **Не удалять тесты** без согласования. Не прятать падения.
- Не откатывать чужие изменения; сомнительные файлы — сначала разобраться.

## Стиль PHP (проектные правила + Laravel Pint)

- PHP 8.5; `declare(strict_types=1)`.
- **Фигурные скобки** для всех управляющих структур, даже однострочных.
- **Constructor property promotion**; явные return types + type hints всех параметров; без пустых zero-arg `__construct`.
- **TitleCase** ключи enum (`FavoritePerson`, `BestLake`, `Monthly`).
- **PHPDoc** вместо инлайн-комментариев; `@param`/`@return`, **array shape** типы; инлайн только для очень сложного.
- Осмысленные имена; проверять **существующие компоненты** перед созданием новых; следовать стилю соседних файлов.
- Не создавать новые базовые папки без согласования; не менять структуру приложения.

## Laravel

- **Laravel way:** `php artisan make:*` (с `--no-interaction`); для generic class `make:class`; для модулей `make:module`; `php artisan list` / `--help`.
- Eloquent **API Resources** + версионирование (если API уже не построен иначе); `route()` + named routes; `php artisan route:list`.
- Модели — с фабриками и seeders; `migrate` через artisan; `tinker --execute '...'` с одинарными кавычками; не создавать модели в tinker без согласования.
- `php artisan config:show <key>`; `search-docs` перед изменениями по API пакетов.

## Модульность и границы

- Клиентское — отдельным модулем; ядро не править; `make:module`; после добавления: `composer dump-autoload`, `module:boundaries`, `permissions:sync`.
- Не расширять публичный API модуля без нужды; не тянуть приватные классы другого модуля.
- Новые права — через `permissions()` + `permissions:sync`.
- **Не добавлять зависимости** (composer/npm) без согласования.

## События

Доменные события, не прямые вызовы; payload — IDs + снимки; outbox; `webhookAlias`. См. [02-architecture.md](02-architecture.md).

## Переводы

`lang/{ru,en}` модулей; ключи `<name>::`; переводимые поля JSONB; лейблы Filament через переводы; ленивые лейблы. Не хардкодить UI-строки там, где проект использует переводы.

## Тесты

[06-testing.md](06-testing.md); фича-тесты по умолчанию; фабрики; `--pest`; `make:test`; не создавать verification-скрипты, если тесты покрывают.

## Документация

**Создавать/изменять файлы документации только по явному запросу.** При изменении поведения обновлять соответствующую доку. Индексы — `docs/README.md`, `docs/users/README.md`, `docs/development/README.md`.

### Architecture Decision Records (ADR)

`docs/adr/`, формат MADR (сокращённый): Статус, Контекст, Решение, Последствия, Рассмотренные альтернативы. **Изменение принятого ADR — только новым ADR со статусом `Supersedes 00NN`.** Новый архитектурный выбор → новый ADR + строка в `docs/adr/README.md`.

## Агенты и инструменты

Проектные правила в `AGENTS.md`/`CLAUDE.md` (Laravel Boost guidelines), скиллы в `.agents`/`**/skills`, `.ai/rules` (если есть) читать перед изменениями. Обязательные скиллы при работе в домене. Не коммитить изменения чужих инструментов.
