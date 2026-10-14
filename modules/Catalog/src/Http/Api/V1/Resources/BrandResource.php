<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Api\V1\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Catalog\Domain\Models\Brand;

/** @mixin Brand */
final class BrandResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'code' => $this->code,
            'name' => $this->getTranslation('name', app()->getLocale()),
            'names' => $this->when($request->input('locales') === 'all', fn () => $this->getTranslations('name')),
            'slug' => $this->getTranslation('slug', app()->getLocale(), true),
            'description' => $this->getTranslation('description', app()->getLocale(), true),
            'is_active' => $this->is_active,
        ];
    }
}
