# Матрица трассируемости: требование → модуль → тесты

Типы тестов:
- **U** — Unit (Pest, доменный слой: VO, сервисы, правила; без БД где возможно), `modules/*/tests/Unit`
- **F** — Feature (Pest + БД: Actions, listeners, Filament-страницы через Livewire-тесты), `modules/*/tests/Feature`
- **A** — API (HTTP-тесты `/api/v1/*` + контрактная сверка с OpenAPI), `modules/*/tests/Feature/Api`
- **E** — E2E (сквозной сценарий §8 через API; панель — через браузер со скриншотами Evidence Collector)
- **Ar** — Arch (Pest Arch / deptrac)
- **P** — Performance (k6), **S** — Security review

Статус заполняется по мере реализации: `—` не начато / `T` тест написан / `G` зелёный.

| ID | Модуль | P | Тесты | Ключевая проверка | Статус |
|---|---|---|---|---|---|
| CORE-001 | Core | M | U, F | топосортировка, цикл → исключение, `module:list` | — |
| CORE-002 | Core | M | F, Ar | сгенерированный модуль проходит Arch | — |
| CORE-003 | Core | M | F, A | роуты выключенного модуля → 404 | — |
| CORE-004 | Core | M | Ar | импорт чужой модели → fail | — |
| CORE-005 | Core | M | U, F | события диспатчатся после commit; ULID binding | — |
| CORE-006 | Core | M | U (property-based) | allocate без потери, разные валюты → исключение | — |
| CORE-007 | Core | M | U | валидация Sku/Quantity | — |
| CORE-008 | Core | M | A | `application/problem+json`, нет trace | — |
| CORE-009 | Core | M | A | повтор POST без двойного эффекта | — |
| CORE-010 | Core | M | A | 412 / 428 | — |
| CORE-011 | Core | M | A | filter/sort/include, неразрешённое → 400 | — |
| CORE-012 | Core | M | A | 429 + `Retry-After` | — |
| CORE-013 | Core | M | A | store-токен не попадает в admin | — |
| CORE-014 | Core | S | F | outbox в транзакции, ретраи, HMAC | — |
| CORE-015 | Core | M | A | контрактная сверка со схемой | — |
| CORE-016 | Core | M | F | страница настроек сохраняет и аудирует | — |
| CORE-017 | Core | S | U, F | валидация `extra` по схеме | — |
| CORE-018 | Core | M | F | шаг fake-модуля встраивается по приоритету | — |
| CORE-019 | Core | M | F | StatusBadge из Enum, MoneyInput пересчёт | — |
| CORE-020 | Core | M | F, E | Brand-тема, переключатель языка | — |
| CORE-021 | Core | S | F, E | виджет скрыт без права | — |
| CORE-022 | Core | M | CI | `composer ci` зелёный, `/up` 200 | — |
| CORE-023 | Core | M | F | lazy loading → исключение в тестах | — |
| IDN-001 | Identity | M | F | деактивация, хэш пароля | — |
| IDN-002 | Identity | M | F, A | 403 по прямому URL, Policy общая | — |
| IDN-003 | Identity | M | A | токен без ability → 403 | — |
| IDN-004 | Identity | M | F | изменения прав в логе | — |
| IDN-005 | Identity | S | F | отображение в таймзоне пользователя | — |
| LOC-001 | Localization | M | U, F | одна дефолтная, fallback без циклов | — |
| LOC-002 | Localization | M | U, F | ISO 4217, одна базовая | — |
| LOC-003 | Localization | M | U, F | курс на дату (`valid_from ≤ дата`) | — |
| LOC-004 | Localization | S | F | сбой провайдера не стирает курсы (fake HTTP) | — |
| LOC-005 | Localization | M | U (property-based) | half-up, cash 0.05, round-trip ≤ 1 minor | — |
| LOC-006 | Localization | M | F | slug уникален в локали, фильтр «не переведено» | — |
| LOC-007 | Localization | M | U | несовместимые единицы → исключение | — |
| LOC-008 | Localization | M | F | AddressFieldset по стране | — |
| LOC-009 | Localization | M | U, F | резолв `Context` | — |
| LOC-010 | Localization | M | A | `Accept-Language`, `X-Currency`, 422 | — |
| LOC-011 | Localization | M | F, E | экраны кластера по правам | — |
| TAX-001 | Tax | M | U | специфичная зона приоритетнее | — |
| TAX-002 | Tax | M | U | дефолтный класс | — |
| TAX-003 | Tax | M | U, F | пересечение периодов запрещено, compound | — |
| TAX-004 | Tax | M | U (матрица) | inclusive/exclusive × B2C/B2B × reverse-charge × скидка | — |
| TAX-005 | Tax | M | U, F | reverse-charge при валидном VAT ID | — |
| TAX-006 | Tax | M | U | три режима определения зоны | — |
| TAX-007 | Tax | M | F | снимок не меняется после смены ставки | — |
| TAX-008 | Tax | S | F | job VIES, недоступность → «не проверен» | — |
| TAX-009 | Tax | C | F | подмена биндинга контракта | — |
| CUS-001 | Customer | M | F | уникальный email, global search | — |
| CUS-002 | Customer | M | F | один дефолтный адрес на тип | — |
| CUS-003 | Customer | M | U | группа в Context | — |
| CUS-004 | Customer | M | A, S | BOLA: чужой ULID → 404/403 | — |
| CUS-005 | Customer | S | F | анонимизация сохраняет заказы | — |
| CAT-001 | Catalog | M | F, A | уникальный SKU, типы товара | — |
| CAT-002 | Catalog | M | U, F | запрет циклов в дереве | — |
| CAT-003 | Catalog | S | F | CRUD Brands | — |
| CAT-004 | Catalog | M | F, A | фильтр по JSONB-атрибуту | — |
| CAT-005 | Catalog | M | F | типы опций | — |
| CAT-006 | Catalog | M | U | percent-модификатор через Money | — |
| CAT-007 | Catalog | M | U | только variant-опции в генерации | — |
| CAT-008 | Catalog | M | U | requires/excludes/shows_if, кейс «Гравировка/Металл» | — |
| CAT-009 | Catalog | M | U, F | идемпотентность по хэшу, исключение запрещённых | — |
| CAT-010 | Catalog | M | F, E | inline edit + bulk | — |
| CAT-011 | Catalog | M | U, A, P | ошибки правил, required, p95 < 200 мс | — |
| CAT-012 | Catalog | M | F, E | предпросмотр = ответ API | — |
| CAT-013 | Catalog | M | F, E | табы формы, медиа | — |
| CAT-014 | Catalog | M | A | курсорная пагинация, локаль | — |
| CAT-015 | Catalog | C | U | цена/остаток bundle | — |
| PRC-001 | Pricing | M | U, F | цепочка резолва PriceList | — |
| PRC-002 | Pricing | M | U | авто-конвертация + психологическое округление | — |
| PRC-003 | Pricing | M | U | тиры, пересечение запрещено | — |
| PRC-004 | Pricing | M | U, F | порядок шагов, breakdown | — |
| PRC-005 | Pricing | M | F | контрактная цена для пользователя компании | — |
| INV-001 | Inventory | M | F | CRUD складов | — |
| INV-002 | Inventory | M | U, F | проекция = сумма движений | — |
| INV-003 | Inventory | M | U, F | неизменяемость, запрет минуса | — |
| INV-004 | Inventory | M | F, E | резерв по OrderPlaced идемпотентен, снятие при отмене | — |
| INV-005 | Inventory | M | F | расход при отгрузке | — |
| INV-006 | Inventory | S | F | событие `stock.low` | — |
| SAL-001 | Sales | M | F, A | невалидная конфигурация не в корзине | — |
| SAL-002 | Sales | S | F | фильтр abandoned | — |
| SAL-003 | Sales | M | F, A, E | снимки, `OrderPlaced`, idempotency | — |
| SAL-004 | Sales | M | U, A | недопустимый переход → 409 | — |
| SAL-005 | Sales | M | F, E, P | вкладки, badge, список < 500 мс | — |
| SAL-006 | Sales | M | F, E | Wizard = API-заказ | — |
| SAL-007 | Sales | M | F | лимит суммы оплат, частичная отгрузка | — |
| SAL-008 | Sales | M | A | фильтры, ETag | — |
| FIN-001 | Finance | M | F, E | счёт по событию, снимок курса | — |
| FIN-002 | Finance | M | U, F | вычисление статуса счёта | — |
| FIN-003 | Finance | M | U | курсовая разница | — |
| FIN-004 | Finance | M | F | вкладка Overdue | — |
| FIN-005 | Finance | M | F, E | превышение лимита → блок/согласование | — |
| B2B-001 | B2B | M | F | global search по ИНН | — |
| B2B-002 | B2B | M | F, A, S | изоляция данных компании (BOLA) | — |
| B2B-003 | B2B | M | F | истёкший контракт не применяется | — |
| B2B-004 | B2B | M | F | аудит лимита | — |
| B2B-005 | B2B | M | U, F, A, E | переходы RFQ/Quote, конвертация в заказ | — |
| B2B-006 | B2B | M | F, E | порог → согласование → confirmed | — |
| B2B-007 | B2B | M | F, E | навигация портала по роли | — |
| PRO-001 | Procurement | M | F | CRUD поставщиков | — |
| PRO-002 | Procurement | M | U, F | статусы PO | — |
| PRO-003 | Procurement | M | F | частичная приёмка → движения | — |
| MKT-001 | Marketing | M | U, F | условия/действия, приоритет, stop rules | — |
| MKT-002 | Marketing | M | F, A, E | лимиты купона атомарны | — |
| MKT-003 | Marketing | M | U, F | состав динамического сегмента | — |
| MKT-004 | Marketing | S | F | отчёт по кампании | — |
| MKT-005 | Marketing | M | F, E | начисление идемпотентно | — |
| NFR-001 | Сквозное | M | S, A | OWASP API Top 10 | — |
| NFR-002 | Сквозное | M | P | k6-отчёт | — |
| NFR-003 | Сквозное | M | CI | покрытие домена ≥ 80%, L8 | — |
| NFR-004 | Сквозное | M | Ar, S | нет полей PAN/CVV | — |
| NFR-005 | Сквозное | S | F | см. CUS-005 | — |
| NFR-006 | Сквозное | M | F | `migrate:fresh --seed` | — |
| NFR-007 | Сквозное | M | E | цепочка §8 в двух каналах | — |

Исключены из трассировки (Won't): TAX-010, MKT-006.

## E2E-сценарий §8 → покрываемые требования

| Шаг | Требования |
|---|---|
| Конфигурация товара | CAT-008, CAT-011, PRC-004, LOC-010 |
| Корзина + купон | SAL-001, MKT-001, MKT-002 |
| B2B-заказ выше порога | SAL-003, B2B-006, FIN-005, CORE-009 |
| Согласование | B2B-006, SAL-004 |
| Резерв остатков | INV-004 |
| Счёт | FIN-001, TAX-005, TAX-007 |
| Начисление баллов | MKT-005 |
| Каналы RU/RUB/inclusive и EU/EUR/reverse-charge | LOC-009, TAX-004, TAX-005, PRC-002 |

## Итоги покрытия

| Модуль | M | S | C | W |
|---|---|---|---|---|
| Core | 20 | 3 | 0 | 0 |
| Identity | 4 | 1 | 0 | 0 |
| Localization | 10 | 1 | 0 | 0 |
| Tax | 7 | 1 | 1 | 1 |
| Customer | 4 | 1 | 0 | 0 |
| Catalog | 13 | 1 | 1 | 0 |
| Pricing | 5 | 0 | 0 | 0 |
| Inventory | 5 | 1 | 0 | 0 |
| Sales | 7 | 1 | 0 | 0 |
| Finance | 5 | 0 | 0 | 0 |
| B2B | 7 | 0 | 0 | 0 |
| Procurement | 3 | 0 | 0 | 0 |
| Marketing | 4 | 1 | 0 | 1 |
| NFR | 6 | 1 | 0 | 0 |
