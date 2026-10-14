<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Actions;

use Filament\Actions\Action;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Modules\Inventory\Domain\Models\StockItem;
use Modules\Inventory\Domain\Models\StockMovement;
use Modules\Inventory\Filament\Support\StockLookups;

/**
 * Slide-over with the latest ledger rows of one stock item.
 */
final class MovementsSlideOverAction
{
    public static function make(): Action
    {
        return Action::make('movements')
            ->label(__('inventory::stock.actions.movements'))
            ->icon(Heroicon::OutlinedClipboardDocumentList)
            ->slideOver()
            ->modalWidth(Width::TwoExtraLarge)
            ->modalHeading(fn (StockItem $record): string => __('inventory::stock.movements_panel.heading', ['sku' => $record->sku, 'warehouse' => $record->warehouse->code]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('inventory::stock.actions.close'))
            ->authorize(fn (): bool => (bool) auth()->user()?->can('viewAny', StockMovement::class))
            ->modalContent(function (StockItem $record): View {
                $movements = $record->movements()->latest('id')->limit(25)->get();

                StockLookups::preloadUserNames($movements->pluck('created_by')->all());

                return view('inventory::filament.item-movements', ['movements' => $movements]);
            });
    }
}
