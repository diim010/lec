<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Modules\Inventory\Application\Actions\UpdateStockItemSettings;
use Modules\Inventory\Domain\Enums\BackorderPolicy;
use Modules\Inventory\Domain\Models\StockItem;
use Modules\Inventory\Domain\ValueObjects\Quantity;
use Modules\Inventory\Filament\Support\NotifiesRuleViolations;
use Modules\Inventory\Infrastructure\ValidQuantity;

/**
 * Reorder point, replenishment quantity and backorder policy of one stock item.
 */
final class StockSettingsAction
{
    public static function make(): Action
    {
        return Action::make('settings')
            ->label(__('inventory::stock.actions.settings'))
            ->icon(Heroicon::OutlinedCog6Tooth)
            ->modalWidth('lg')
            ->modalHeading(fn (StockItem $record): string => __('inventory::stock.settings.heading', ['sku' => $record->sku]))
            ->authorize(fn (StockItem $record): bool => Gate::allows('update', $record))
            ->fillForm(fn (StockItem $record): array => [
                'low_stock_threshold' => $record->low_stock_threshold === null ? null : Quantity::format($record->low_stock_threshold),
                'reorder_quantity' => $record->reorder_quantity === null ? null : Quantity::format($record->reorder_quantity),
                'backorder_policy' => $record->backorder_policy->value,
            ])
            ->schema(self::fields())
            ->action(function (array $data, StockItem $record, Action $action): void {
                NotifiesRuleViolations::run($action, function () use ($record, $data): void {
                    UpdateStockItemSettings::make()->handle($record, self::clean($data));
                });

                Notification::make()->success()->title(__('inventory::stock.notifications.settings_saved'))->send();
            });
    }

    /**
     * @return list<TextInput|Select>
     */
    public static function fields(): array
    {
        return [
            TextInput::make('low_stock_threshold')
                ->label(__('inventory::stock.fields.reorder_point'))
                ->inputMode('decimal')
                ->rules([new ValidQuantity(allowZero: true)])
                ->helperText(__('inventory::stock.hints.reorder_point')),
            TextInput::make('reorder_quantity')
                ->label(__('inventory::stock.fields.reorder_quantity'))
                ->inputMode('decimal')
                ->rules([new ValidQuantity(allowZero: true)])
                ->helperText(__('inventory::stock.hints.reorder_quantity')),
            Select::make('backorder_policy')
                ->label(__('inventory::stock.fields.backorder_policy'))
                ->options(BackorderPolicy::class)
                ->required()
                ->helperText(__('inventory::stock.hints.backorder_policy')),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function clean(array $data): array
    {
        foreach (['low_stock_threshold', 'reorder_quantity'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = filled($data[$field]) ? Quantity::of((string) $data[$field]) : null;
            }
        }

        return $data;
    }
}
