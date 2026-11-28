# Модуль Inventory — склад

Кластер **Учёт → Склад и закупки** (`/admin/warehouse`). Модуль Inventory отвечает за склады, остатки, движения и резервирование.

## Склады

**Склад (`warehouse`)**: название, код, адрес, активность. Склады связываются с **каналами** продаж ([08-localization.md](08-localization.md)): `channel.warehouses`. Товар может быть доступен на одном складе и недоступен на другом.

## Остатки (`stock item`)

Остаток — по паре **вариант × склад**. Ключевые величины:

| Величина | Смысл |
|---|---|
| `on_hand` | фактически на складе |
| `reserved` | зарезервировано под заказы/операции |
| `available` | доступно = `on_hand − reserved` (+ учёт допуска минуса) |

**Инвариант:** `on_hand` = сумма всех движений; резервы **не** являются движениями и меняют только `reserved`. Точность гарантируется записью движений.

## Движения склада (`stock movement`)

Любое изменение `on_hand` — запись движения. Типы:

| Тип | Смысл |
|---|---|
| `receipt` | приход |
| `issue` | расход |
| `transfer_in` / `transfer_out` | перемещение между складами (пара) |
| `adjustment` | корректировка |
| `return` | возврат |
| `count` | инвентаризация/пересчёт |

- Движения `adjustment` и `count` можно обратить (сторнировать) — `isReversible`.
- Журнал движений (`/admin/warehouse/stock-movements`) — только просмотр; изменения вносятся действиями.

### Операции

| Операция | API | Эффект |
|---|---|---|
| **Приёмка** (receive) | `POST /api/v1/admin/stock/receive` | `+on_hand`, движение `receipt` |
| **Перемещение** (transfer) | `POST /api/v1/admin/stock/transfer` | `transfer_out` + `transfer_in` между складами |
| **Корректировка** (adjust) | `POST /api/v1/admin/stock/adjust` | `adjustment`, можно `count` |

## Резервирование

**Резерв (`reservation`)** временно удерживает доступный остаток (под заказ, корзину, операцию) без изменения `on_hand`:

- статусы: `active` → `released` / `consumed` / `expired`;
- `reserve` → `release` → `fulfill` (исполнение → `consumed`); резерв может истечать по TTL;
- контракт `ReservationService` ([docs/architecture/module-contracts.md](../architecture/module-contracts.md)).

## Допуск минуса (`backorder policy`)

Что делать, когда спрос превышает остаток:

| Политика | Смысл |
|---|---|
| `deny` (по умолчанию) | отказать в резервировании |
| `allow` | разрешить уйти в минус (предзаказ, под заказ, неучтённые товары) |

## Витрина и каналы

Доступность на витрине считается с учётом складов канала и политики минуса. Контракт `StockAvailability` для проверки доступности.

## Права

`inventory.warehouses.*`, `inventory.stock.*`, `inventory.movements.*`, `inventory.stock-movements.view`, `inventory.stock.receive`, `inventory.stock.transfer`, `inventory.stock.adjust` и т.п. по схеме `<module>.<resource>.<action>` (фактические имена — в `modules/Inventory`).

## Типовые задачи кладовщика

1. Проверить низкие остатки и «требует внимания» на дашборде.
2. Провести **приёмку** (`receipt`).
3. Провести **перемещение** между складами.
4. Сделать **корректировку** по результатам инвентаризации (`count`).
5. Посмотреть `on_hand / reserved / available` по варианту и складу; журнал **движений**.

API-эндпоинты: `/api/v1/admin/warehouses*`, `/api/v1/admin/stock*`, `/api/v1/admin/stock-movements*` — см. [docs/architecture/api.md](../architecture/api.md).
