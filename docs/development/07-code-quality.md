# Качество кода и CI

## `composer ci`

```bash
composer ci
```

Порядок:

1. **Pint** — `vendor/bin/pint --test` (стиль);
2. **`php artisan module:boundaries`** — перегенерирует `deptrac.yaml`;
3. **deptrac** — `vendor/bin/deptrac analyse --no-progress` (границы модулей);
4. **PHPStan** — `vendor/bin/phpstan analyse --memory-limit=1G --no-progress` (larastan);
5. **Тесты** — `php artisan test`.

## Pint

Laravel Pint, конфиг `pint.json`. **После изменения любых PHP-файлов обязательно:**

```bash
vendor/bin/pint --dirty --format agent      # фиксит; не `--test`
```

## PHPStan

`phpstan.neon` (+ `phpstan.modules.php` для модулей); larastan. `--memory-limit=1G`. Типы: `declare(strict_types=1)`, явные return types, параметры, **PHPDoc array shapes**, PHP 8 constructor promotion; без пустых `__construct()`; **TitleCase** ключи enum.

## deptrac

`deptrac.yaml` **генерируется** `php artisan module:boundaries` из `module.json` — не править вручную. `.deptrac.cache`. Правило см. [03-module-system.md](03-module-system.md).

## Стиль (кратко; полное — [08-contributing.md](08-contributing.md))

- фигурные скобки всегда, в т.ч. однострочные;
- именование по смыслу (`isRegisteredForDiscounts`, не `discount()`); `snake_case` колонки БД; `camelCase` методы; `StudlyCase` классы; `UPPER_SNAKE` константы;
- `use`, строгие сравнения, ранние возвраты; без `else` после `return`;
- не создавать файлы, когда можно править существующие; **не добавлять зависимости без согласования**; не создавать новые базовые папки;
- PHPDoc вместо инлайн-комментариев; инлайн-комментарии только для сложного;
- **Laravel way:** `php artisan make:*` для создания; `--no-interaction`; Eloquent API Resources + версионирование; named routes + `route()`; `php artisan config:show`.

## Проверка фронтенда

`npm run build`; Tailwind 4. Если UI не обновляется — пересборка.

## Laravel Boost

`laravel/boost` MCP; **`search-docs` перед изменениями, зависящими от API пакетов Laravel/Filament**; `database-query` read-only; `database-schema`; `get-absolute-url`; `browser-logs`; Artisan напрямую. Правила `AGENTS.md`. Перед созданием/правкой файла — прочитать `.ai/rules` (если есть) и matching rules; `grep -rin 'keyword' .ai/rules`. В этом проекте `.ai/rules` отсутствует.
