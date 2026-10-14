<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Catalog\Domain\Enums\OptionType;
use Modules\Catalog\Domain\Models\Option;
use Modules\Catalog\Http\Api\V1\Resources\OptionResource;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Core\Http\Api\CrudController;
use Spatie\QueryBuilder\AllowedFilter;

/** @extends CrudController<Option> */
final class OptionController extends CrudController
{
    protected string $model = Option::class;

    protected string $resource = OptionResource::class;

    protected function filters(): array
    {
        return [AllowedFilter::exact('code'), AllowedFilter::exact('type'), AllowedFilter::exact('is_active')];
    }

    protected function sorts(): array
    {
        return ['code', 'sort', 'created_at'];
    }

    protected function defaultSort(): string
    {
        return 'sort';
    }

    protected function includes(): array
    {
        return ['values'];
    }

    protected function rules(?Model $record): array
    {
        $required = $record ? 'sometimes' : 'required';

        return [
            'code' => [$record ? 'prohibited' : 'required', 'string', 'max:64', 'alpha_dash', Rule::unique('catalog_options', 'code')],
            'name' => [$required, 'array'],
            'name.*' => ['nullable', 'string', 'max:150'],
            'help_text' => ['sometimes', 'array'],
            'type' => [$record ? 'prohibited' : 'required', Rule::enum(OptionType::class)],
            'config' => ['sometimes', 'array'],
            'is_active' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'integer'],
        ];
    }

    public function destroy(Request $request, string $id): Response
    {
        $option = $this->find($id, $request);
        Gate::authorize('delete', $option);

        if ($option->productOptions()->exists()) {
            throw new DomainRuleViolation(__('catalog::options.errors.in_use'), 'option_in_use', 409);
        }

        $option->delete();

        return response()->noContent();
    }
}
