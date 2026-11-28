# Тестирование

**Pest 4** + PHPUnit 12 + `pestphp/pest-plugin-laravel`. Скилл `testing-best-practices`. Правило проекта: добавлять/обновлять тесты для изменений поведения; проверять изменённое поведение и важные сбойные режимы, не больше; **не удалять тесты без согласования**.

## Сьюты

| Сьют | Каталоги |
|---|---|
| Unit | `tests/Unit`, `modules/*/tests/Unit` |
| Feature | `tests/Feature`, `modules/*/tests/Feature` |
| Arch | `tests/Arch` |

Конфиг `phpunit.xml`. Создание тестов — через `php artisan make:test --pest {Name}` (без суффикса каталога; `--unit` для unit).

## База данных

PostgreSQL 16 **`pgsql-test`** :5434, БД `lec_test`, tmpfs. Конфиг `phpunit.xml` + docker `pgsql-test`. Миграции на тестовой БД; **модели создаются фабриками** (`database/factories`, `modules/*/database/factories`, `Modules\<Name>\Database\Factories`); не создавать модели вручную; Faker — `$this->faker` или `fake()`. Не запускать `php artisan migrate:fresh` против основной БД ради тестов.

## Запуск

```bash
php artisan test --compact                 # всё
php artisan test --compact modules/Catalog/tests   # модуль
php artisan test --compact <file>          # файл
php artisan test --filter=testName
vendor/bin/pest [same args]
composer test                              # config:clear + artisan test
```

После `composer ci`/фича-тестов — полный прогон `php artisan test --compact`. **Перезапускать тест после каждого изменения в нём.** Не «чинить» тесты ослаблением проверок; сломанный тест — фиксить открыто и объяснять почему; если сам тест неверен — исправить тест и сказать; если правка меняет требование, принадлежащее другому владельцу — сначала согласовать. Не создавать verification-скрипты/tinker вместо тестов; не создавать модели в tinker без согласования.

## Что тестировать

- доменную логику (Actions, value objects, резолверы, пайплайны);
- HTTP/API: коды, формат ошибок, **права/abilities**, идемпотентность, валидацию;
- Filament-ресурсы и Policy;
- события/outbox/вебхуки;
- границы (`tests/Arch`, deptrac).

## CI

`composer ci`: Pint → `module:boundaries` → deptrac → PHPStan → `php artisan test`. [07-code-quality.md](07-code-quality.md).
