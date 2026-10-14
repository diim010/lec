<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Api\V1\Sorts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\QueryBuilder\Sorts\Sort;

/**
 * @implements Sort<Model>
 *
 * Sorts by a jsonb translatable column in the request locale (fallback: app fallback locale).
 */
final class TranslatedSort implements Sort
{
    /**
     * @param  Builder<Model>  $query
     */
    public function __invoke(Builder $query, bool $descending, string $property): void
    {
        $direction = $descending ? 'desc' : 'asc';
        $query->orderByRaw("coalesce({$query->getModel()->getTable()}.{$property}->>?, {$query->getModel()->getTable()}.{$property}->>?) {$direction}", [
            app()->getLocale(), config('app.fallback_locale', 'en'),
        ]);
    }
}
