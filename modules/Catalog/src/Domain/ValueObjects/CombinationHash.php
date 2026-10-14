<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\ValueObjects;

/**
 * Stable identity of an option-value combination: sha256 of the sorted value ids.
 * The empty combination (default variant of simple products) hashes the empty string.
 */
final readonly class CombinationHash
{
    /**
     * @param  list<int>  $optionValueIds
     */
    public static function of(array $optionValueIds): string
    {
        $ids = array_map('intval', $optionValueIds);
        sort($ids);

        return hash('sha256', implode(',', $ids));
    }

    public static function empty(): string
    {
        return self::of([]);
    }
}
