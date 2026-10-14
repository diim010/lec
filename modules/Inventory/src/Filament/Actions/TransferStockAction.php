<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Modules\Inventory\Application\Data\StockTransferData;
use Modules\Inventory\Domain\Contracts\StockLedger;
use Modules\Inventory\Domain\Models\StockItem;
use Modules\Inventory\Domain\ValueObjects\Quantity;
use Modules\Inventory\Filament\Support\NotifiesRuleViolations;
use Modules\Inventory\Filament\Support\StockLookups;
use Modules\Inventory\Infrastructure\ValidQuantity;

final class TransferStockAction
{
    public static function make(): Action
    {
        return Action::make('transfer')
            ->label(__('inventory::stock.actions.transfer'))
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->modalWidth('lg')
            ->modalHeading(fn (StockItem $record): string => __('inventory::stock.transfer.heading', ['sku' => $record->sku]))
            ->modalDescription(fn (StockItem $record): string => __('inventory::stock.transfer.description', ['available' => Quantity::format($record->available)]))
            ->modalSubmitActionLabel(__('inventory::stock.actions.transfer'))
            ->authorize(fn (StockItem $record): bool => Gate::allows('transfer', $record))
            ->schema(fn (StockItem $record): array => [
                Select::make('to_warehouse_id')
                    ->label(__('inventory::stock.fields.to_warehouse'))
                    ->options(fn (): array => array_diff_key(StockLookups::warehouses(activeOnly: true), [$record->warehouse_id => true]))
                    ->required(),
                TextInput::make('quantity')
                    ->label(__('inventory::stock.fields.quantity'))
                    ->required()
                    ->inputMode('decimal')
                    ->rules([new ValidQuantity]),
                TextInput::make('reason')
                    ->label(__('inventory::stock.fields.reason'))
                    ->maxLength(255),
            ])
            ->action(function (array $data, StockItem $record, Action $action): void {
                NotifiesRuleViolations::run($action, function () use ($data, $record): void {
                    app(StockLedger::class)->transfer(new StockTransferData(
                        fromWarehouseId: $record->warehouse_id,
                        toWarehouseId: (int) $data['to_warehouse_id'],
                        variantId: $record->variant_id,
                        quantity: Quantity::of((string) $data['quantity']),
                        reason: filled($data['reason'] ?? null) ? (string) $data['reason'] : null,
                        createdBy: auth()->id() === null ? null : (int) auth()->id(),
                    ));
                });

                Notification::make()->success()->title(__('inventory::stock.notifications.transferred'))->send();
            });
    }
}
