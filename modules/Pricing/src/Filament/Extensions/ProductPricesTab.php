<?php

declare(strict_types=1);

namespace Modules\Pricing\Filament\Extensions;

use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Modules\Pricing\Domain\Models\Price;
use Modules\Pricing\Filament\Livewire\ProductPricesPanel;

/**
 * Self-contained "Prices" tab for a product edit form (docs/ux/admin-ia.md §5.1). It hosts a Livewire
 * panel that reads and saves prices on its own, so the host form needs no field wiring. Register it from
 * the application (Catalog's ProductFormExtensions registry is not a public API of the Pricing module):
 *
 *   ProductFormExtensions::tab(fn (): Tab => ProductPricesTab::make(), sort: 20, key: 'pricing');
 */
final class ProductPricesTab
{
    public static function make(): Tab
    {
        return Tab::make(__('pricing::product_tab.title'))
            ->key('pricing-prices')
            ->icon(Heroicon::OutlinedCurrencyDollar)
            ->visible(fn (): bool => Gate::allows('viewAny', Price::class))
            ->schema([
                Livewire::make(ProductPricesPanel::class, fn (?Model $record): array => ['productId' => (int) $record?->getKey()])
                    ->key('pricing-product-prices'),
            ]);
    }
}
