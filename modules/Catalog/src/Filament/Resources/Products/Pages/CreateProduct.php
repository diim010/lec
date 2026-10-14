<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Resources\Products\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Catalog\Application\Actions\SaveProduct;
use Modules\Catalog\Filament\Resources\Products\ProductResource;
use Modules\Catalog\Filament\Support\ProductFormData;

/**
 * Short create form (type, name, SKU, brand, categories); the product then opens on its edit page.
 */
final class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $split = ProductFormData::split($data);

        return SaveProduct::make()->handle(null, $split['attributes'], $split['categories']);
    }

    protected function getRedirectUrl(): string
    {
        return ProductResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
