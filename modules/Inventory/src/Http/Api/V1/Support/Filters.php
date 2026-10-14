<?php

declare(strict_types=1);

namespace Modules\Inventory\Http\Api\V1\Support;

use Illuminate\Support\Arr;

/**
 * Sanitises query-string filter values: arrays can be nested or oversized by a hostile caller, so filters only
 * ever see a bounded list of plain strings.
 */
final class Filters
{
    /**
     * @return list<string>
     */
    public static function strings(mixed $value, int $limit = 50): array
    {
        return collect(Arr::wrap($value))
            ->flatten()
            ->filter(fn (mixed $item): bool => is_string($item) && $item !== '' && mb_strlen($item) <= 128)
            ->take($limit)
            ->values()
            ->all();
    }

    public static function string(mixed $value): ?string
    {
        return self::strings($value, 1)[0] ?? null;
    }

    public static function boolean(mixed $value): ?bool
    {
        // The query builder already turns "true"/"false" into booleans.
        if (is_bool($value)) {
            return $value;
        }

        $text = self::string($value);

        return $text === null ? null : filter_var($text, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    }

    public static function contains(string $term): string
    {
        return '%'.addcslashes($term, '%_\\').'%';
    }
}
