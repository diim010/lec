<?php

declare(strict_types=1);

namespace Modules\Tax\Http\Api\V1\Controllers\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Core\Http\Api\CrudController;
use Modules\Tax\Application\Actions\SaveTaxRate;
use Modules\Tax\Domain\Models\TaxClass;
use Modules\Tax\Domain\Models\TaxRate;
use Modules\Tax\Domain\Models\TaxZone;
use Modules\Tax\Http\Api\V1\Resources\TaxRateResource;
use Spatie\QueryBuilder\AllowedFilter;

/** @extends CrudController<TaxRate> */
final class TaxRateController extends CrudController
{
    protected string $model = TaxRate::class;

    protected string $resource = TaxRateResource::class;

    protected function scope(Builder $query, Request $request): Builder
    {
        return $query->with(['zone', 'taxClass']);
    }

    protected function filters(): array
    {
        return [
            AllowedFilter::callback('zone', fn (Builder $q, mixed $value) => $q->whereHas('zone', fn (Builder $z) => $z->whereIn('code', (array) $value))),
            AllowedFilter::callback('class', fn (Builder $q, mixed $value) => $q->whereHas('taxClass', fn (Builder $c) => $c->whereIn('code', (array) $value))),
            AllowedFilter::callback('active_at', $this->filterActiveAt(...)),
            AllowedFilter::exact('code'),
        ];
    }

    /**
     * @param  Builder<TaxRate>  $query
     */
    private function filterActiveAt(Builder $query, mixed $value): void
    {
        $query->activeAt(CarbonImmutable::parse((string) $value));
    }

    protected function sorts(): array
    {
        return ['valid_from', 'rate', 'priority', 'created_at'];
    }

    protected function defaultSort(): string
    {
        return '-valid_from';
    }

    protected function rules(?Model $record): array
    {
        $required = $record ? 'sometimes' : 'required';

        return [
            'zone_id' => [$record ? 'prohibited' : 'required', 'string', Rule::exists('tax_zones', 'public_id')],
            'class_id' => [$record ? 'prohibited' : 'required', 'string', Rule::exists('tax_classes', 'public_id')],
            'code' => ['sometimes', 'string', 'max:64', 'alpha_dash', Rule::unique('tax_rates', 'code')->ignore($record)],
            'name' => ['sometimes', 'array'],
            'name.*' => ['nullable', 'string', 'max:150'],
            'rate' => [$required, 'numeric', 'between:0,100', 'decimal:0,4'],
            'is_compound' => ['sometimes', 'boolean'],
            'priority' => ['sometimes', 'integer', 'between:-32768,32767'],
            'valid_from' => [$required, 'date_format:Y-m-d'],
            'valid_to' => ['nullable', 'date_format:Y-m-d'],
            'external_code' => ['nullable', 'string', 'max:64'],
        ];
    }

    protected function persist(Model $record, array $data, Request $request): Model
    {
        if (! $record->exists) {
            $data['zone_id'] = TaxZone::query()->where('public_id', $data['zone_id'])->value('id');
            $data['class_id'] = TaxClass::query()->where('public_id', $data['class_id'])->value('id');
        }

        return SaveTaxRate::make()->handle($record->exists ? $record : null, $data)->load(['zone', 'taxClass']);
    }
}
