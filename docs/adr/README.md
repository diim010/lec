# Architecture Decision Records

Формат — сокращённый [MADR](https://adr.github.io/madr/): Статус, Контекст, Решение, Последствия, Рассмотренные альтернативы.
Источник истины по объёму работ — план спринта (`create-foundation-framework-for-polymorphic-chipmunk.md`); ADR фиксируют *как* мы реализуем его решения. Изменение принятого ADR — только новым ADR со статусом `Supersedes 00NN`.

| № | Решение | Статус |
|---|---|---|
| [0001](0001-modular-monolith-and-module-boundaries.md) | Модульный монолит, границы модулей, deptrac | Accepted |
| [0002](0002-ulid-public-ids-bigint-pk.md) | ULID как публичный ID, bigint PK внутри | Accepted |
| [0003](0003-money-integer-minor-units.md) | Деньги — integer minor units + валюта (brick/money) | Accepted |
| [0004](0004-multi-currency-exchange-rate-snapshots.md) | Мультивалютность и снимки курса в документах | Accepted |
| [0005](0005-translatable-jsonb-content.md) | Переводимый контент в JSONB | Accepted |
| [0006](0006-tax-engine.md) | Налоговый движок: inclusive/exclusive, reverse charge, `TaxCalculator` | Accepted |
| [0007](0007-domain-events-and-transactional-outbox.md) | Доменные события + transactional outbox (внутренние подписчики и webhooks) | Accepted |
| [0008](0008-api-conventions.md) | Конвенции REST API: RFC 9457, Idempotency-Key, курсорная пагинация, store/admin | Accepted |
| [0009](0009-commerce-context-object.md) | Единый объект контекста `CommerceContext` | Accepted |
| [0010](0010-extension-points-and-dependency-inversion.md) | Точки расширения и инверсия зависимостей между модулями | Accepted |
| [0011](0011-canonical-promotion-calculation.md) | Канонический расчёт промо через `Sales\CartAdjuster` | Accepted |
| [0012](0012-analytics-read-models-and-publication-gate.md) | Read-модели аналитики и human gate для необратимых действий | Accepted |

Связанные документы: [`../architecture/data-model.md`](../architecture/data-model.md), [`../architecture/module-contracts.md`](../architecture/module-contracts.md), [`../architecture/api.md`](../architecture/api.md).

> 2026-10-07: ADR 0001, 0002, 0003, 0007, 0008 have implementation addenda (Phase 2 gate, `docs/qa/phase-2-gate.md`).
