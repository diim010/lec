<?php

declare(strict_types=1);

namespace Modules\Tax\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Modules\Core\Http\Api\CrudController;
use Modules\Tax\Domain\Enums\TaxClassKind;
use Modules\Tax\Domain\Models\TaxClass;
use Modules\Tax\Http\Api\V1\Resources\TaxClassResource;
use Spatie\QueryBuilder\AllowedFilter;

/** @extends CrudController<TaxClass> */
final class TaxClassController extends CrudController
{
    protected string $model = TaxClass::class;

    protected string $resource = TaxClassResource::class;

    protected function filters(): array
    {
        return [AllowedFilter::exact('code'), AllowedFilter::exact('kind'), AllowedFilter::exact('is_active')];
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
            'code' => [$required, 'string', 'max:32', 'alpha_dash', Rule::unique('tax_classes', 'code')->ignore($record)],
            'name' => [$required, 'array'],
            'name.*' => ['nullable', 'string', 'max:150'],
            'kind' => [$required, Rule::enum(TaxClassKind::class)],
            'is_active' => ['sometimes', 'boolean'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }
}
