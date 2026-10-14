<?php

declare(strict_types=1);

namespace Modules\Localization\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Modules\Core\Http\Api\CrudController;
use Modules\Localization\Domain\Enums\RoundingMode;
use Modules\Localization\Domain\Models\Currency;
use Modules\Localization\Http\Api\V1\Resources\CurrencyResource;
use Spatie\QueryBuilder\AllowedFilter;

/** @extends CrudController<Currency> */
final class CurrencyController extends CrudController
{
    protected string $model = Currency::class;

    protected string $resource = CurrencyResource::class;

    protected function filters(): array
    {
        return [AllowedFilter::exact('code'), AllowedFilter::exact('is_active'), AllowedFilter::exact('is_base')];
    }

    protected function sorts(): array
    {
        return ['code', 'sort'];
    }

    protected function defaultSort(): string
    {
        return 'sort';
    }

    protected function rules(?Model $record): array
    {
        return [
            'code' => [$record ? 'prohibited' : 'required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/', Rule::unique('loc_currencies', 'code')],
            'numeric_code' => ['nullable', 'digits:3'],
            'name' => [$record ? 'sometimes' : 'required', 'array'],
            'name.*' => ['nullable', 'string', 'max:100'],
            'symbol' => [$record ? 'sometimes' : 'required', 'string', 'max:8'],
            'decimals' => ['sometimes', 'integer', 'between:0,4', $record instanceof Currency && $record->is_base ? 'prohibited' : 'nullable'],
            'rounding_mode' => ['sometimes', Rule::enum(RoundingMode::class)],
            'cash_rounding_step' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'integer'],
        ];
    }
}
