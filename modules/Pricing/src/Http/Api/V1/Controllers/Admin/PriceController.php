<?php

declare(strict_types=1);

namespace Modules\Pricing\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Core\Http\Api\CrudController;
use Modules\Pricing\Application\Actions\SavePrice;
use Modules\Pricing\Application\Actions\UpsertPrices;
use Modules\Pricing\Domain\Models\Price;
use Modules\Pricing\Domain\Models\PriceList;
use Modules\Pricing\Http\Api\V1\Resources\PriceResource;
use Modules\Pricing\Infrastructure\VariantLookup;
use Spatie\QueryBuilder\AllowedFilter;

/**
 * Prices of ONE list: /price-lists/{list}/prices. Permissions: pricing.prices.*; the bulk PUT needs
 * both create and update because it may do either.
 *
 * @extends CrudController<Price>
 */
final class PriceController extends CrudController
{
    protected string $model = Price::class;

    protected string $resource = PriceResource::class;

    protected bool $cursorPagination = true;

    protected function scope(Builder $query, Request $request): Builder
    {
        return $query->where('price_list_id', $this->list($request)->id);
    }

    protected function filters(): array
    {
        return [
            AllowedFilter::callback('sku', function (Builder $q, mixed $value): void {
                $needle = '%'.addcslashes(mb_strtoupper(is_array($value) ? (string) ($value[0] ?? '') : (string) $value), '\\%_').'%';
                $q->whereIn('variant_id', DB::table('catalog_product_variants')->select('id')->whereRaw('upper(sku) like ?', [$needle]));
            }),
            AllowedFilter::callback('variant', function (Builder $q, mixed $value): void {
                $ids = app(VariantLookup::class)->idsByPublicId(array_map('strval', (array) $value));
                $q->whereIn('variant_id', array_values($ids) ?: [0]);
            }),
        ];
    }

    protected function sorts(): array
    {
        return ['min_quantity', 'price_amount', 'created_at'];
    }

    protected function defaultSort(): string
    {
        return 'id';
    }

    protected function rules(?Model $record): array
    {
        return [
            'variant_id' => [$record ? 'prohibited' : 'required', 'string', 'size:26'],
            'min_quantity' => ['sometimes', 'regex:/^\d{1,14}(\.\d{1,4})?$/', 'gt:0'],
            'amount' => [$record ? 'sometimes' : 'required', 'integer', 'min:0', 'max:9000000000000000'],
            'compare_at_amount' => ['nullable', 'integer', 'min:0', 'max:9000000000000000'],
            'valid_from' => ['nullable', 'date'],
            'valid_to' => ['nullable', 'date', 'after:valid_from'],
        ];
    }

    protected function persist(Model $record, array $data, Request $request): Model
    {
        if (! $record->exists) {
            $data['variant_id'] = app(VariantLookup::class)->idsByPublicId([(string) $data['variant_id']])[$data['variant_id']]
                ?? throw new DomainRuleViolation(__('pricing::errors.variant_missing'), 'price-variant-missing', 422);
        }

        return SavePrice::make()->handle($this->list($request), $record->exists ? $record : null, $data);
    }

    /**
     * PUT /price-lists/{list}/prices {prices: [{variant_id, min_quantity?, amount, compare_at_amount?, valid_from?, valid_to?}]}
     */
    public function bulk(Request $request): JsonResponse
    {
        Gate::authorize('create', Price::class);
        Gate::authorize('update', new Price);

        $list = $this->list($request);
        $payload = $request->validate([
            'prices' => ['required', 'array', 'min:1', 'max:'.UpsertPrices::MAX_ROWS],
            'prices.*' => ['array:variant_id,min_quantity,amount,compare_at_amount,valid_from,valid_to'],
            'prices.*.variant_id' => ['required', 'string', 'size:26'],
            'prices.*.min_quantity' => ['nullable', 'regex:/^\d{1,14}(\.\d{1,4})?$/', 'gt:0'],
            'prices.*.amount' => ['required', 'integer', 'min:0', 'max:9000000000000000'],
            'prices.*.compare_at_amount' => ['nullable', 'integer', 'min:0', 'max:9000000000000000'],
            'prices.*.valid_from' => ['nullable', 'date'],
            'prices.*.valid_to' => ['nullable', 'date', 'after:prices.*.valid_from'],
        ]);

        $ids = app(VariantLookup::class)->idsByPublicId(array_column($payload['prices'], 'variant_id'));
        $unknown = array_values(array_diff(array_unique(array_column($payload['prices'], 'variant_id')), array_keys($ids)));
        if ($unknown !== []) {
            throw new DomainRuleViolation(__('pricing::errors.variant_missing'), 'price-variant-missing', 422, ['variant_ids' => $unknown]);
        }

        $rows = array_map(fn (array $row): array => [...$row, 'variant_id' => $ids[$row['variant_id']]], $payload['prices']);

        return response()->json(['data' => UpsertPrices::make()->handle($list, $rows)]);
    }


    /**
     * Nested routes carry the list before the record id and Laravel passes route parameters
     * positionally, so the record actions take both and delegate to the CRUD base.
     */
    public function showRecord(Request $request, string $list, string $id): JsonResource|JsonResponse
    {
        return $this->show($request, $id);
    }

    public function updateRecord(Request $request, string $list, string $id): JsonResource|JsonResponse
    {
        return $this->update($request, $id);
    }

    public function destroyRecord(Request $request, string $list, string $id): Response
    {
        return $this->destroy($request, $id);
    }

    private function list(Request $request): PriceList
    {
        return PriceList::query()->where('public_id', (string) $request->route('list'))->firstOrFail();
    }
}
