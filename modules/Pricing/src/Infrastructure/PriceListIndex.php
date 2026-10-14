<?php

declare(strict_types=1);

namespace Modules\Pricing\Infrastructure;

use Modules\Pricing\Domain\Models\PriceList;

/**
 * Request-scoped id => (public id, code) map of all price lists, so API resources can render
 * references (parent, conversion source) without a query per record. The table stays small.
 */
final class PriceListIndex
{
    /** @var array<int, array{id: string, code: string}>|null */
    private ?array $map = null;

    /**
     * @return array{id: string, code: string}|null
     */
    public function reference(?int $id): ?array
    {
        if ($id === null) {
            return null;
        }

        if (! isset($this->map[$id])) {
            $this->map = PriceList::query()->withTrashed()->get(['id', 'public_id', 'code'])
                ->mapWithKeys(fn (PriceList $l): array => [$l->id => ['id' => $l->public_id, 'code' => $l->code]])
                ->all();
        }

        return $this->map[$id] ?? null;
    }

    public function forget(): void
    {
        $this->map = null;
    }
}
