<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;
use Modules\Catalog\Application\Actions\ChangeProductStatus;
use Modules\Catalog\Application\Actions\SaveProduct;
use Modules\Catalog\Domain\Enums\ProductStatus;
use Modules\Catalog\Domain\Models\Category;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Http\Api\V1\Resources\ProductResource;
use Modules\Catalog\Http\Api\V1\Sorts\TranslatedSort;
use Modules\Catalog\Http\Api\V1\Support\LikeEscape;
use Modules\Catalog\Http\Api\V1\Support\ProductPayload;
use Modules\Core\Http\Api\CrudController;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Symfony\Component\HttpKernel\Exception\PreconditionFailedHttpException;

/** @extends CrudController<Product> */
final class ProductController extends CrudController
{
    protected string $model = Product::class;

    protected string $resource = ProductResource::class;

    protected function filters(): array
    {
        return [
            AllowedFilter::exact('status'),
            AllowedFilter::exact('type'),
            AllowedFilter::partial('sku'),
            AllowedFilter::callback('search', fn (Builder $q, mixed $term) => $q->where(fn (Builder $w) => $w
                ->whereRaw('name::text ILIKE ?', [LikeEscape::contains((string) $term)])
                ->orWhere('sku', 'ilike', LikeEscape::contains((string) $term))
                ->orWhereHas('variants', fn (Builder $v) => $v->where('sku', 'ilike', LikeEscape::contains((string) $term))))),
            AllowedFilter::callback('category', function (Builder $q, mixed $value): void {
                $category = Category::query()->where('public_id', (string) $value)->first();
                $q->whereHas('categories', fn (Builder $c) => $c->when($category, fn ($cc) => $cc->where('catalog_categories.path', 'like', $category->path.'%'), fn ($cc) => $cc->whereRaw('false')));
            }),
            AllowedFilter::callback('brand', fn (Builder $q, mixed $value) => $q->whereHas('brand', fn (Builder $b) => $b->where('public_id', (string) $value))),
            AllowedFilter::callback('untranslated', fn (Builder $q, mixed $locale) => $q->whereRaw('(name->>?) is null', [(string) $locale])),
        ];
    }

    protected function sorts(): array
    {
        return ['sku', 'created_at', 'updated_at', 'published_at', AllowedSort::custom('name', new TranslatedSort)];
    }

    protected function includes(): array
    {
        return ['variants', 'categories', 'brand'];
    }

    protected function rules(?Model $record): array
    {
        return ProductPayload::rules($record, $record?->getKey());
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $product = $this->find($id, $request);
        Gate::authorize('view', $product);

        return (new ProductResource($product->load('brand', 'categories', 'productOptions.option.values', 'productOptions.allowedValues.optionValue', 'optionRules')))
            ->response()
            ->header('ETag', '"v'.$product->lock_version.'"');
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $product = $this->find($id, $request);
        Gate::authorize('update', $product);

        if (($ifMatch = $request->header('If-Match')) !== null && trim($ifMatch, '"') !== 'v'.$product->lock_version) {
            throw new PreconditionFailedHttpException('The product was modified by someone else. Reload and retry.');
        }

        $response = parent::update($request, $id);

        return $response instanceof JsonResource ? $response->response()->header('ETag', '"v'.Product::query()->whereKey($product->id)->value('lock_version').'"') : $response;
    }

    protected function persist(Model $record, array $data, Request $request): Model
    {
        if (array_key_exists('is_visible', $data) && $record->exists && (bool) $data['is_visible'] !== $record->is_visible) {
            Gate::authorize('publish', $record);
        }

        [$attributes, $categories] = ProductPayload::map($data);

        $product = SaveProduct::make()->handle($record->exists ? $record : null, $attributes, $categories);

        if ($record->exists) {
            $product->increment('lock_version');
        }

        return $product;
    }

    public function publish(Request $request, string $id): ProductResource
    {
        return $this->transition($request, $id, ProductStatus::Active);
    }

    public function archive(Request $request, string $id): ProductResource
    {
        return $this->transition($request, $id, ProductStatus::Archived);
    }

    private function transition(Request $request, string $id, ProductStatus $status): ProductResource
    {
        $product = $this->find($id, $request);
        Gate::authorize('publish', $product);

        return new ProductResource(ChangeProductStatus::make()->handle($product, $status));
    }
}
