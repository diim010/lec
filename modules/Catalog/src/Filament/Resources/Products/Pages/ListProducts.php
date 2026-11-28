<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Resources\Products\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Modules\Catalog\Domain\Enums\ProductStatus;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Filament\Resources\Products\ProductResource;
use Modules\Core\Filament\Concerns\LinksListStateFromQuery;

final class ListProducts extends ListRecords
{
    use LinksListStateFromQuery;

    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $tabs = ['all' => Tab::make(__('catalog::products_ui.tabs.all'))->badge(fn (): int => Product::query()->count())->deferBadge()];

        foreach (ProductStatus::cases() as $status) {
            $tabs[$status->value] = Tab::make(match ($status) {
                ProductStatus::Active => __('catalog::products_ui.tabs.active'),
                ProductStatus::Draft => __('catalog::products_ui.tabs.draft'),
                ProductStatus::Archived => __('catalog::products_ui.tabs.archived'),
            })
                ->icon($status->getIcon())
                ->badge(fn (): int => Product::query()->where('status', $status->value)->count())
                ->badgeColor($status->getColor())
                ->deferBadge()
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', $status->value));
        }

        return $tabs;
    }

    public function getDefaultActiveTab(): string
    {
        return 'all';
    }
}
