<?php

declare(strict_types=1);

namespace Modules\Localization\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Modules\Core\Http\Api\CrudController;
use Modules\Localization\Domain\Enums\ChannelType;
use Modules\Localization\Domain\Enums\TaxAddressBasis;
use Modules\Localization\Domain\Enums\TaxMode;
use Modules\Localization\Domain\Models\Channel;
use Modules\Localization\Http\Api\V1\Resources\ChannelResource;
use Spatie\QueryBuilder\AllowedFilter;

/** @extends CrudController<Channel> */
final class ChannelController extends CrudController
{
    protected string $model = Channel::class;

    protected string $resource = ChannelResource::class;

    protected function filters(): array
    {
        return [AllowedFilter::exact('code'), AllowedFilter::exact('type'), AllowedFilter::exact('is_active')];
    }

    protected function sorts(): array
    {
        return ['code', 'created_at'];
    }

    protected function defaultSort(): string
    {
        return 'code';
    }

    protected function rules(?Model $record): array
    {
        $required = $record ? 'sometimes' : 'required';

        return [
            'code' => [$required, 'string', 'max:64', 'alpha_dash', Rule::unique('loc_channels', 'code')->ignore($record)],
            'name' => [$required, 'array'],
            'name.*' => ['nullable', 'string', 'max:150'],
            'type' => [$required, Rule::enum(ChannelType::class)],
            'hostname' => ['nullable', 'string', 'max:255', Rule::unique('loc_channels', 'hostname')->ignore($record)],
            'locales' => [$required, 'array', 'min:1'],
            'locales.*' => ['string', 'exists:loc_locales,code'],
            'default_locale' => [$required, 'string', 'in_array:locales.*'],
            'currencies' => [$required, 'array', 'min:1'],
            'currencies.*' => ['string', 'exists:loc_currencies,code'],
            'default_currency' => [$required, 'string', 'in_array:currencies.*'],
            'tax_mode' => ['sometimes', Rule::enum(TaxMode::class)],
            'tax_address_basis' => ['sometimes', Rule::enum(TaxAddressBasis::class)],
            'country_codes' => ['sometimes', 'array'],
            'country_codes.*' => ['string', 'exists:loc_countries,code'],
            'is_active' => ['sometimes', 'boolean'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }
}
