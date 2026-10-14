<?php

declare(strict_types=1);

namespace Modules\Pricing\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Core\Http\Api\CrudController;
use Modules\Localization\Domain\Enums\TaxMode;
use Modules\Pricing\Application\Actions\SavePriceList;
use Modules\Pricing\Domain\Enums\PriceListType;
use Modules\Pricing\Domain\Enums\RoundingStrategy;
use Modules\Pricing\Domain\Models\PriceList;
use Modules\Pricing\Http\Api\V1\Resources\PriceListResource;
use Spatie\QueryBuilder\AllowedFilter;

/** @extends CrudController<PriceList> */
final class PriceListController extends CrudController
{
    protected string $model = PriceList::class;

    protected string $resource = PriceListResource::class;

    protected function filters(): array
    {
        return [
            AllowedFilter::exact('code'),
            AllowedFilter::exact('type'),
            AllowedFilter::exact('currency'),
            AllowedFilter::exact('is_active'),
        ];
    }

    protected function sorts(): array
    {
        return ['code', 'priority', 'created_at'];
    }

    protected function defaultSort(): string
    {
        return 'code';
    }

    protected function includes(): array
    {
        return ['assignments'];
    }

    protected function rules(?Model $record): array
    {
        $required = $record ? 'sometimes' : 'required';

        return [
            'code' => [$required, 'string', 'max:64', 'regex:/^[a-z0-9][a-z0-9_-]*$/', Rule::unique('pricing_price_lists', 'code')->ignore($record)->whereNull('deleted_at')],
            'name' => [$required, 'array'],
            'name.*' => ['nullable', 'string', 'max:150'],
            'type' => [$required, Rule::enum(PriceListType::class)],
            'currency' => [$required, 'string', 'size:3', Rule::exists('loc_currencies', 'code')],
            'tax_mode' => [$required, Rule::enum(TaxMode::class)],
            'parent_id' => ['nullable', 'string', Rule::exists('pricing_price_lists', 'public_id')->whereNull('deleted_at')],
            'auto_convert' => ['sometimes', 'boolean'],
            'conversion' => ['nullable', 'array:source_price_list_id,markup_percent,rounding'],
            'conversion.source_price_list_id' => ['nullable', 'string', Rule::exists('pricing_price_lists', 'public_id')->whereNull('deleted_at')],
            'conversion.markup_percent' => ['nullable', 'numeric', 'between:-90,1000', 'decimal:0,4'],
            'conversion.rounding' => ['nullable', 'array:strategy,ending,step'],
            'conversion.rounding.strategy' => ['nullable', Rule::enum(RoundingStrategy::class)],
            'conversion.rounding.ending' => ['nullable', 'integer', 'between:0,99'],
            'conversion.rounding.step' => ['nullable', 'integer', 'between:1,1000000'],
            'priority' => ['sometimes', 'integer', 'between:-32768,32767'],
            'valid_from' => ['nullable', 'date'],
            'valid_to' => ['nullable', 'date', 'after:valid_from'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function persist(Model $record, array $data, Request $request): Model
    {
        if (array_key_exists('parent_id', $data) && $data['parent_id'] !== null) {
            $data['parent_id'] = PriceList::query()->where('public_id', $data['parent_id'])->value('id');
        }

        if (isset($data['conversion']['source_price_list_id'])) {
            $data['conversion']['source_price_list_id'] = PriceList::query()->where('public_id', $data['conversion']['source_price_list_id'])->value('id');
        }

        return SavePriceList::make()->handle($record->exists ? $record : null, $data);
    }
}
