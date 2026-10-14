<?php

declare(strict_types=1);

namespace Modules\Pricing\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Support\Collection;
use Modules\Pricing\Domain\Models\Price;
use Modules\Pricing\Infrastructure\PriceListIndex;
use Modules\Pricing\Infrastructure\VariantLookup;

/** @mixin Price */
final class PriceResource extends JsonResource
{
    /**
     * Variant read models of the whole page are loaded in one batch, not per row.
     */
    public static function collection($resource)
    {
        $items = match (true) {
            $resource instanceof AbstractPaginator => $resource->getCollection(),
            $resource instanceof Collection => $resource,
            default => null,
        };

        $items?->isNotEmpty() && app(VariantLookup::class)->prime($items->pluck('variant_id')->map(fn (mixed $id): int => (int) $id)->all());

        return parent::collection($resource);
    }

    public function toArray(Request $request): array
    {
        $variant = app(VariantLookup::class)->find($this->variant_id);

        return [
            'id' => $this->public_id,
            'price_list_id' => app(PriceListIndex::class)->reference($this->price_list_id)['id'] ?? null,
            'variant' => $variant === null ? null : ['id' => $variant->publicId, 'sku' => $variant->sku, 'name' => $variant->name],
            'min_quantity' => rtrim(rtrim((string) $this->min_quantity, '0'), '.'),
            'currency' => $this->currency,
            'amount' => $this->price,
            'compare_at_amount' => $this->compare_at,
            'valid_from' => $this->valid_from?->toIso8601String(),
            'valid_to' => $this->valid_to?->toIso8601String(),
        ];
    }
}
