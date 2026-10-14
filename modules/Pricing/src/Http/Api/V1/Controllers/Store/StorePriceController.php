<?php

declare(strict_types=1);

namespace Modules\Pricing\Http\Api\V1\Controllers\Store;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Catalog\Domain\Contracts\ProductCatalog;
use Modules\Core\Domain\Context\ContextResolver;
use Modules\Pricing\Application\Data\PriceRequest;
use Modules\Pricing\Application\Data\PriceResult;
use Modules\Pricing\Domain\Contracts\PriceResolver;
use Modules\Pricing\Infrastructure\VariantLookup;

/**
 * GET /store/prices?variants=ulid1,ulid2&quantity=1 — unit prices in the request context
 * (channel, currency, customer) for up to 100 variants. Only sellable variants are priced:
 * unpublished or inactive ones are indistinguishable from unknown ids.
 */
final class StorePriceController
{
    public const MAX_VARIANTS = 100;

    public function index(Request $request, ContextResolver $context, PriceResolver $prices, ProductCatalog $catalog, VariantLookup $lookup): JsonResponse
    {
        $input = $request->validate([
            'variants' => ['required', 'string', 'max:'.(self::MAX_VARIANTS * 27)],
            'quantity' => ['sometimes', 'regex:/^\d{1,6}(\.\d{1,4})?$/', 'gt:0'],
        ]);

        $publicIds = array_values(array_unique(array_filter(array_map('trim', explode(',', $input['variants'])), fn (string $id): bool => $id !== '')));

        abort_if($publicIds === [] || count($publicIds) > self::MAX_VARIANTS, 422, 'Provide between 1 and '.self::MAX_VARIANTS.' variant ids.');
        foreach ($publicIds as $id) {
            abort_unless(preg_match('/^[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}$/', $id) === 1, 422, 'Invalid variant id.');
        }

        $ids = $lookup->idsByPublicId(array_map('strtoupper', $publicIds));
        $variants = $catalog->findVariants(array_values($ids));
        $quantity = (string) ($input['quantity'] ?? '1');

        $requests = [];
        foreach ($variants as $variant) {
            if ($variant->isSellable) {
                $requests[] = new PriceRequest($variant->publicId, $variant->id, $quantity);
            }
        }

        $results = $prices->priceMany($requests, $context->current());

        return response()->json([
            'data' => array_map(fn (PriceResult $r): array => [
                'unit_price' => $r->unitPrice,
                'original_unit_price' => $r->originalUnitPrice,
                'compare_at_price' => $r->compareAtPrice,
                'tax_mode' => $r->taxMode->value,
            ], $results),
        ]);
    }
}
