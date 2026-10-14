<?php

declare(strict_types=1);

namespace Modules\Localization\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Modules\Core\Http\Api\CrudController;
use Modules\Localization\Domain\Models\Locale;
use Modules\Localization\Http\Api\V1\Resources\LocaleResource;
use Spatie\QueryBuilder\AllowedFilter;

/** @extends CrudController<Locale> */
final class LocaleController extends CrudController
{
    protected string $model = Locale::class;

    protected string $resource = LocaleResource::class;

    protected function filters(): array
    {
        return [AllowedFilter::exact('is_active')];
    }

    protected function sorts(): array
    {
        return ['sort', 'code'];
    }

    protected function defaultSort(): string
    {
        return 'sort';
    }

    protected function rules(?Model $record): array
    {
        return [
            'code' => [$record ? 'prohibited' : 'required', 'string', 'max:10', 'regex:/^[a-z]{2,3}(-[A-Z]{2})?$/', Rule::unique('loc_locales', 'code')],
            'name' => [$record ? 'sometimes' : 'required', 'string', 'max:100'],
            'native_name' => [$record ? 'sometimes' : 'required', 'string', 'max:100'],
            'fallback_code' => ['nullable', 'string', 'exists:loc_locales,code'],
            'is_rtl' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'is_default' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'integer'],
        ];
    }
}
