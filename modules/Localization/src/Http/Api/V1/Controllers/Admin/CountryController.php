<?php

declare(strict_types=1);

namespace Modules\Localization\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Modules\Core\Http\Api\CrudController;
use Modules\Localization\Domain\Models\Country;
use Modules\Localization\Http\Api\V1\Resources\CountryResource;
use Spatie\QueryBuilder\AllowedFilter;

/** @extends CrudController<Country> */
final class CountryController extends CrudController
{
    protected string $model = Country::class;

    protected string $resource = CountryResource::class;

    protected string $routeKey = 'code';

    protected int $perPage = 100;

    protected function filters(): array
    {
        return [AllowedFilter::exact('is_active'), AllowedFilter::exact('is_eu')];
    }

    protected function sorts(): array
    {
        return ['code'];
    }

    protected function defaultSort(): string
    {
        return 'code';
    }

    protected function includes(): array
    {
        return ['regions'];
    }

    protected function rules(?Model $record): array
    {
        return [
            'code' => [$record ? 'prohibited' : 'required', 'string', 'size:2', 'regex:/^[A-Z]{2}$/', Rule::unique('loc_countries', 'code')],
            'iso3' => ['nullable', 'string', 'size:3'],
            'name' => [$record ? 'sometimes' : 'required', 'array'],
            'name.*' => ['nullable', 'string', 'max:100'],
            'phone_code' => ['nullable', 'string', 'max:8'],
            'currency_code' => ['nullable', 'string', 'size:3', 'exists:loc_currencies,code'],
            'is_eu' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'address_format' => ['nullable', 'array'],
            'address_format.fields' => ['sometimes', 'array'],
            'address_format.required' => ['sometimes', 'array'],
            'address_format.postcode_regex' => ['nullable', 'string', 'max:200'],
        ];
    }
}
