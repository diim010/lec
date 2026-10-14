<?php

declare(strict_types=1);

namespace Modules\Inventory\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Modules\Core\Http\Api\CrudController;
use Modules\Inventory\Domain\Enums\StockMovementType;
use Modules\Inventory\Domain\Models\StockMovement;
use Modules\Inventory\Http\Api\V1\Resources\StockMovementResource;
use Modules\Inventory\Http\Api\V1\Support\Filters;
use Spatie\QueryBuilder\AllowedFilter;
use Throwable;

/**
 * The ledger, read-only, newest first, cursor-paginated (it only grows).
 *
 * @extends CrudController<StockMovement>
 */
final class StockMovementController extends CrudController
{
    protected string $model = StockMovement::class;

    protected string $resource = StockMovementResource::class;

    protected bool $cursorPagination = true;

    protected function filters(): array
    {
        return [
            AllowedFilter::callback('warehouse', fn (Builder $query, mixed $value) => $query->whereHas('warehouse', fn (Builder $q) => $q->whereIn('public_id', Filters::strings($value)))),
            AllowedFilter::callback('sku', fn (Builder $query, mixed $value) => ($term = Filters::string($value)) === null ? $query : $query->whereHas('stockItem', fn (Builder $q) => $q->where('sku', 'ilike', Filters::contains($term)))),
            AllowedFilter::callback('variant_id', fn (Builder $query, mixed $value) => $query->whereIn('variant_id', array_map('intval', array_filter(Filters::strings($value), 'ctype_digit')))),
            AllowedFilter::callback('type', fn (Builder $query, mixed $value) => $query->whereIn('type', array_filter(Filters::strings($value), fn (string $v): bool => StockMovementType::tryFrom($v) !== null))),
            AllowedFilter::callback('reference_type', fn (Builder $query, mixed $value) => ($type = Filters::string($value)) === null ? $query : $query->where('reference_type', $type)),
            AllowedFilter::callback('reference_id', fn (Builder $query, mixed $value) => ($id = Filters::string($value)) !== null && ctype_digit($id) && strlen($id) < 19 ? $query->where('reference_id', (int) $id) : $query->whereRaw('false')),
            AllowedFilter::callback('occurred_from', fn (Builder $query, mixed $value) => ($at = $this->date($value)) === null ? $query : $query->where('occurred_at', '>=', $at)),
            AllowedFilter::callback('occurred_to', fn (Builder $query, mixed $value) => ($at = $this->date($value)) === null ? $query : $query->where('occurred_at', '<=', $at)),
        ];
    }

    /**
     * Cursor pagination needs a unique order: ids are, and they follow time.
     */
    protected function sorts(): array
    {
        return ['id'];
    }

    protected function defaultSort(): string
    {
        return '-id';
    }

    protected function scope(Builder $query, Request $request): Builder
    {
        return $query->with(['warehouse', 'stockItem']);
    }

    protected function rules(?Model $record): array
    {
        return [];
    }

    private function date(mixed $value): ?Carbon
    {
        $text = Filters::string($value);

        if ($text === null || preg_match('/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2})?(Z|[+-]\d{2}:?\d{2})?)?$/', $text) !== 1) {
            return null;
        }

        try {
            return Carbon::parse($text);
        } catch (Throwable) {
            return null;
        }
    }
}
