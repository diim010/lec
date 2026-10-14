<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Api\V1\Controllers\Store;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;
use Modules\Catalog\Application\Data\ConfigurationInput;
use Modules\Catalog\Domain\Contracts\ConfigurationResolver;
use Modules\Catalog\Domain\Enums\ProductStatus;
use Modules\Catalog\Domain\Models\Attribute;
use Modules\Catalog\Domain\Models\Category;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Http\Api\V1\Resources\ProductResource;
use Modules\Catalog\Http\Api\V1\Sorts\TranslatedSort;
use Modules\Catalog\Http\Api\V1\Support\LikeEscape;
use Modules\Core\Domain\Context\ContextResolver;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedInclude;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * Public storefront catalog. Only active, visible, published products are exposed.
 * Locale/currency/channel come from the commerce.context middleware.
 */
final class StoreProductController
{
    public function __construct(
        private readonly ConfigurationResolver $resolver,
        private readonly ContextResolver $context,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filterable = Attribute::query()->where('is_filterable', true)->pluck('code')->all();

        $products = QueryBuilder::for($this->published(), $request)
            ->allowedFilters(
                AllowedFilter::callback('category', function (Builder $q, mixed $value): void {
                    $category = Category::query()->where('public_id', (string) $value)->orWhereRaw('slug->>? = ?', [app()->getLocale(), (string) $value])->first();
                    $q->whereHas('categories', fn (Builder $c) => $c->when(
                        $category,
                        fn ($cc) => $cc->where('catalog_categories.path', 'like', $category->path.'%')->where('catalog_categories.is_active', true),
                        fn ($cc) => $cc->whereRaw('false'),
                    ));
                }),
                AllowedFilter::callback('brand', fn (Builder $q, mixed $value) => $q->whereHas('brand', fn (Builder $b) => $b->where('public_id', (string) $value)->orWhere('code', (string) $value))),
                AllowedFilter::callback('search', fn (Builder $q, mixed $term) => $q->where(fn (Builder $w) => $w
                    ->whereRaw('coalesce(name->>?, name->>?) ILIKE ?', [app()->getLocale(), config('app.fallback_locale', 'en'), LikeEscape::contains((string) $term)])
                    ->orWhere('sku', 'ilike', LikeEscape::contains((string) $term)))),
                AllowedFilter::callback('attributes', function (Builder $q, mixed $value) use ($filterable): void {
                    foreach ((array) $value as $code => $expected) {
                        if (is_string($code) && is_scalar($expected) && in_array($code, $filterable, true)) {
                            $q->whereRaw('attributes ->> ? = ?', [$code, (string) $expected]);
                        }
                    }
                }),
            )
            ->allowedSorts('published_at', 'sku', AllowedSort::custom('name', new TranslatedSort))
            ->defaultSort('-published_at')
            ->allowedIncludes(
                AllowedInclude::callback('variants', fn ($v) => $v->where('is_active', true)->with('optionValues')),
                AllowedInclude::callback('categories', fn ($c) => $c->where('catalog_categories.is_active', true)),
                'brand',
            )
            ->paginate(min(max((int) $request->integer('per_page', 24), 1), 100))
            ->withQueryString();

        return ProductResource::collection($products);
    }

    public function show(Request $request, string $idOrSlug): JsonResponse
    {
        $product = $this->find($idOrSlug);
        $product->load([
            'brand',
            'categories' => fn ($c) => $c->where('catalog_categories.is_active', true),
            'productOptions.option.values',
            'productOptions.allowedValues.optionValue',
            'optionRules',
        ]);

        if (str_contains((string) $request->query('include'), 'variants')) {
            $product->load(['variants' => fn ($q) => $q->where('is_active', true)->with('optionValues')]);
        }

        return (new ProductResource($product))->response();
    }

    /**
     * POST /store/products/{idOrSlug}/configure {selections: {color: red, size: m}, quantity: 1}
     */
    public function configure(Request $request, string $idOrSlug): JsonResponse
    {
        $product = $this->find($idOrSlug);
        $payload = $request->validate([
            'selections' => ['sometimes', 'array', 'max:50'],
            'selections.*' => ['nullable'],
            'selections.*.*' => ['string', 'max:500'],
            'quantity' => ['sometimes', 'regex:/^\d{1,6}(\.\d{1,4})?$/', 'gt:0'],
        ]);
        foreach ((array) ($payload['selections'] ?? []) as $code => $value) {
            abort_unless(is_string($code) && strlen($code) <= 64, 422, 'Invalid selection key.');
            abort_if(is_array($value) && count($value) > 50, 422, 'Too many values.');
            abort_if(is_string($value) && strlen($value) > 500, 422, 'Value too long.');
        }

        $result = $this->resolver->resolve($product->id, ConfigurationInput::fromArray($payload), $this->context->current());

        return response()->json(['data' => $result]);
    }

    /**
     * @return Builder<Product>
     */
    private function published(): Builder
    {
        return Product::query()
            ->where('status', ProductStatus::Active->value)
            ->where('is_visible', true)
            ->where(fn (Builder $q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    private function find(string $idOrSlug): Product
    {
        return $this->published()
            ->where(fn (Builder $q) => Str::isUlid($idOrSlug)
                ? $q->where('public_id', $idOrSlug)
                : $q->whereRaw('slug->>? = ?', [app()->getLocale(), $idOrSlug])->orWhere('sku', $idOrSlug))
            ->firstOrFail();
    }
}
