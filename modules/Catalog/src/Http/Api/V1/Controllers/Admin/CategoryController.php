<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\Catalog\Domain\Models\Category;
use Modules\Catalog\Http\Api\V1\Resources\CategoryResource;
use Modules\Core\Http\Api\CrudController;
use Spatie\QueryBuilder\AllowedFilter;

/** @extends CrudController<Category> */
final class CategoryController extends CrudController
{
    protected string $model = Category::class;

    protected string $resource = CategoryResource::class;

    protected int $perPage = 100;

    protected function filters(): array
    {
        return [
            AllowedFilter::callback('parent', function ($query, $value): void {
                $value === 'null' || $value === '' ? $query->whereNull('parent_id') : $query->whereHas('parent', fn ($q) => $q->where('public_id', $value));
            }),
            AllowedFilter::exact('is_active'),
        ];
    }

    protected function sorts(): array
    {
        return ['position', 'depth', 'created_at'];
    }

    protected function defaultSort(): string
    {
        return 'path';
    }

    protected function includes(): array
    {
        return ['parent', 'children'];
    }

    protected function rules(?Model $record): array
    {
        return [
            'parent' => ['nullable', 'string', 'exists:catalog_categories,public_id'],
            'name' => [$record ? 'sometimes' : 'required', 'array'],
            'name.*' => ['nullable', 'string', 'max:150'],
            'slug' => ['sometimes', 'array'],
            'description' => ['sometimes', 'array'],
            'position' => ['sometimes', 'integer'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function persist(Model $record, array $data, Request $request): Model
    {
        if (array_key_exists('parent', $data)) {
            $data['parent_id'] = $data['parent'] === null ? null : Category::query()->where('public_id', $data['parent'])->value('id');
            unset($data['parent']);
        }

        $record->fill($data)->save();

        return $record;
    }

    /**
     * POST /admin/categories/{id}/move {parent: ulid|null, position?: int}
     */
    public function move(Request $request, string $id): CategoryResource
    {
        $category = Category::query()->where('public_id', $id)->firstOrFail();
        Gate::authorize('update', $category);

        $data = $request->validate(['parent' => ['present', 'nullable', 'string', 'exists:catalog_categories,public_id'], 'position' => ['sometimes', 'integer', 'min:0']]);

        DB::transaction(function () use ($category, $data): void {
            $category->parent_id = $data['parent'] === null ? null : Category::query()->where('public_id', $data['parent'])->value('id');
            $category->position = $data['position'] ?? $category->position;
            $category->save();
        });

        return new CategoryResource($category->refresh());
    }
}
