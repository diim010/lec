<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Modules\Inventory\Application\Data\StockReceiptData;
use Modules\Inventory\Domain\Contracts\StockLedger;
use Modules\Inventory\Domain\Models\StockItem;
use Modules\Inventory\Domain\ValueObjects\Quantity;
use Modules\Inventory\Filament\Support\NotifiesRuleViolations;
use Modules\Inventory\Filament\Support\StockLookups;
use Modules\Inventory\Infrastructure\ValidQuantity;

/**
 * Manual goods receipt from the stock list (the first stock of a SKU in a warehouse is created here too).
 */
final class ReceiveStockAction
{
    public static function make(): Action
    {
        return Action::make('receive')
            ->label(__('inventory::stock.actions.receive'))
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->modalWidth('lg')
            ->modalHeading(__('inventory::stock.receive.heading'))
            ->modalDescription(__('inventory::stock.receive.description'))
            ->modalSubmitActionLabel(__('inventory::stock.actions.receive'))
            ->authorize(fn (): bool => Gate::allows('receive', StockItem::class))
            ->schema([
                Select::make('warehouse_id')
                    ->label(__('inventory::stock.fields.warehouse'))
                    ->options(fn (): array => StockLookups::warehouses(activeOnly: true))
                    ->required(),
                Select::make('variant_id')
                    ->label(__('inventory::stock.fields.variant'))
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => StockLookups::searchVariants($search))
                    ->getOptionLabelUsing(fn (mixed $value): ?string => StockLookups::variantLabel(is_numeric($value) ? (int) $value : null))
                    ->required()
                    ->helperText(__('inventory::stock.receive.variant_hint')),
                TextInput::make('quantity')
                    ->label(__('inventory::stock.fields.quantity'))
                    ->required()
                    ->inputMode('decimal')
                    ->rules([new ValidQuantity]),
                TextInput::make('reason')
                    ->label(__('inventory::stock.fields.note'))
                    ->maxLength(255),
            ])
            ->action(function (array $data, Action $action): void {
                NotifiesRuleViolations::run($action, function () use ($data): void {
                    app(StockLedger::class)->receive(new StockReceiptData(
                        warehouseId: (int) $data['warehouse_id'],
                        variantId: (int) $data['variant_id'],
                        quantity: Quantity::of((string) $data['quantity']),
                        reason: filled($data['reason'] ?? null) ? (string) $data['reason'] : null,
                        createdBy: auth()->id() === null ? null : (int) auth()->id(),
                    ));
                });

                Notification::make()->success()->title(__('inventory::stock.notifications.received'))->send();
            });
    }
}
