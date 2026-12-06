<?php

declare(strict_types=1);

namespace Modules\Inventory\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Modules\Core\Http\Api\CrudController;
use Modules\Inventory\Application\Actions\UpdateStockItemSettings;
use Modules\Inventory\Domain\Enums\BackorderPolicy;
use Modules\Inventory\Domain\Models\StockItem;
use Modules\Inventory\Http\Api\V1\Resources\StockItemResource;
use Modules\Inventory\Http\Api\V1\Support\Filters;
use Modules\Inventory\Infrastructure\ValidQuantity;
use Spatie\QueryBuilder\AllowedFilter;

/**
 * Read stock and edit its policy. Quantities are not writable here: they move only through the ledger endpoints.
 *
 * @extends CrudController<StockItem>
 */
final class StockItemController extends CrudController
{
    protected string $model = StockItem::class;

    protected string $resource = StockItemResource::class;

    protected function filters(): array
    {
        return [
            AllowedFilter::callback('warehouse', fn (Builder $query, mixed $value) => $query->whereHas('warehouse', fn (Builder $q) => $q->whereIn('public_id', Filters::strings($value)))),
            AllowedFilter::callback('sku', fn (Builder $query, mixed $value) => ($term = Filters::string($value)) === null ? $query : $query->where('sku', 'ilike', Filters::contains($term))),
            AllowedFilter::callback('variant_id', fn (Builder $query, mixed $value) => $query->whereIn('variant_id', array_map('intval', array_filter(Filters::strings($value), 'ctype_digit')))),
            AllowedFilter::callback('low', self::filterLow(...)),
            AllowedFilter::callback('backorder_policy', fn (Builder $query, mixed $value) => $query->whereIn('backorder_policy', array_filter(Filters::strings($value), fn (string $v): bool => BackorderPolicy::tryFrom($v) !== null))),
        ];
    }

    /**
     * @param  Builder<StockItem>  $query
     * @return Builder<StockItem>
     */
    private static function filterLow(Builder $query, mixed $value): Builder
    {
        return match (Filters::boolean($value)) {
            true => $query->lowStock(),
            false => $query->where(fn (Builder $q) => $q->whereNull('low_stock_threshold')->orWhereColumn('available', '>', 'low_stock_threshold')),
            null => $query,
        };
    }

    protected function sorts(): array
    {
        return ['sku', 'on_hand', 'reserved', 'available', 'created_at', 'updated_at'];
    }

    protected function defaultSort(): string
    {
        return 'sku';
    }

    protected function scope(Builder $query, Request $request): Builder
    {
        return $query->with('warehouse');
    }

    protected function rules(?Model $record): array
    {
        return [
            'low_stock_threshold' => ['sometimes', 'nullable', new ValidQuantity(allowZero: true)],
            'reorder_quantity' => ['sometimes', 'nullable', new ValidQuantity(allowZero: true)],
            'backorder_policy' => ['sometimes', 'string', 'in:'.implode(',', array_column(BackorderPolicy::cases(), 'value'))],
        ];
    }

    protected function persist(Model $record, array $data, Request $request): Model
    {
        /** @var StockItem $record */
        return UpdateStockItemSettings::make()->handle($record, $data)->load('warehouse');
    }
}
