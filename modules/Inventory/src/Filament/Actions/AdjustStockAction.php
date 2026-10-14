<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Modules\Inventory\Application\Data\StockAdjustmentData;
use Modules\Inventory\Domain\Contracts\StockLedger;
use Modules\Inventory\Domain\Models\StockItem;
use Modules\Inventory\Domain\ValueObjects\Quantity;
use Modules\Inventory\Filament\Support\NotifiesRuleViolations;
use Modules\Inventory\Infrastructure\ValidQuantity;

/**
 * "Adjust" on a stock item: posts an adjustment movement (never edits on-hand directly). The reason is mandatory
 * and ends up in the ledger.
 */
final class AdjustStockAction
{
    public const REASONS = ['count_correction', 'damaged', 'lost', 'found', 'expired', 'other'];

    public static function make(): Action
    {
        return Action::make('adjust')
            ->label(__('inventory::stock.actions.adjust'))
            ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
            ->modalWidth('lg')
            ->modalHeading(fn (StockItem $record): string => __('inventory::stock.adjust.heading', ['sku' => $record->sku]))
            ->modalDescription(fn (StockItem $record): string => __('inventory::stock.adjust.description', ['on_hand' => Quantity::format($record->on_hand), 'reserved' => Quantity::format($record->reserved)]))
            ->modalSubmitActionLabel(__('inventory::stock.actions.adjust'))
            ->authorize(fn (StockItem $record): bool => Gate::allows('adjust', $record))
            ->schema([
                ToggleButtons::make('direction')
                    ->label(__('inventory::stock.fields.direction'))
                    ->options(['increase' => __('inventory::stock.adjust.increase'), 'decrease' => __('inventory::stock.adjust.decrease')])
                    ->colors(['increase' => 'success', 'decrease' => 'danger'])
                    ->icons(['increase' => Heroicon::OutlinedPlus, 'decrease' => Heroicon::OutlinedMinus])
                    ->default('increase')
                    ->inline()
                    ->required(),
                TextInput::make('quantity')
                    ->label(__('inventory::stock.fields.quantity'))
                    ->required()
                    ->inputMode('decimal')
                    ->rules([new ValidQuantity])
                    ->helperText(__('inventory::stock.adjust.quantity_hint')),
                Select::make('reason')
                    ->label(__('inventory::stock.fields.reason'))
                    ->options(array_combine(self::REASONS, array_map(fn (string $reason): string => __("inventory::stock.reasons.{$reason}"), self::REASONS)))
                    ->required()
                    ->live(),
                Textarea::make('comment')
                    ->label(__('inventory::stock.fields.comment'))
                    ->rows(2)
                    ->maxLength(200)
                    ->required(fn (Get $get): bool => $get('reason') === 'other'),
            ])
            ->action(function (array $data, StockItem $record, Action $action): void {
                $quantity = Quantity::of((string) $data['quantity']);
                $reason = __("inventory::stock.reasons.{$data['reason']}").(filled($data['comment'] ?? null) ? ': '.trim((string) $data['comment']) : '');

                NotifiesRuleViolations::run($action, function () use ($data, $record, $quantity, $reason): void {
                    app(StockLedger::class)->adjust(new StockAdjustmentData(
                        warehouseId: $record->warehouse_id,
                        variantId: $record->variant_id,
                        quantity: $data['direction'] === 'decrease' ? Quantity::negate($quantity) : $quantity,
                        reason: $reason,
                        createdBy: auth()->id() === null ? null : (int) auth()->id(),
                    ));
                });

                Notification::make()->success()->title(__('inventory::stock.notifications.adjusted'))->send();
            });
    }
}
