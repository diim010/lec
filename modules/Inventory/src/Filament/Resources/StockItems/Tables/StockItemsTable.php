<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\StockItems\Tables;

use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Inventory\Application\Actions\UpdateStockItemSettings;
use Modules\Inventory\Domain\Enums\BackorderPolicy;
use Modules\Inventory\Domain\Models\StockItem;
use Modules\Inventory\Domain\ValueObjects\Quantity;
use Modules\Inventory\Filament\Actions\AdjustStockAction;
use Modules\Inventory\Filament\Actions\MovementsSlideOverAction;
use Modules\Inventory\Filament\Actions\ReceiveStockAction;
use Modules\Inventory\Filament\Actions\StockSettingsAction;
use Modules\Inventory\Filament\Actions\TransferStockAction;
use Modules\Inventory\Filament\Support\StockLookups;
use Modules\Inventory\Infrastructure\ValidQuantity;

final class StockItemsTable
{
    public static function configure(Table $table): Table
    {
        $quantity = fn (TextColumn $column): TextColumn => $column
            ->alignEnd()
            ->formatStateUsing(fn (mixed $state): string => Quantity::format(is_scalar($state) ? (string) $state : null));

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('warehouse'))
            ->defaultSort('sku')
            ->persistFiltersInSession()
            ->persistSortInSession()
            ->persistSearchInSession()
            ->defaultPaginationPageOption(25)
            ->columns([
                TextColumn::make('sku')
                    ->label(__('inventory::stock.fields.sku'))
                    ->weight('semibold')
                    ->fontFamily(FontFamily::Mono)
                    ->searchable()
                    ->sortable()
                    ->copyable()
                    ->description(fn (StockItem $record): string => StockLookups::variantName($record->variant_id)),
                TextColumn::make('warehouse.code')
                    ->label(__('inventory::stock.fields.warehouse'))
                    ->badge()
                    ->color('gray')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('warehouse_id', $direction)),
                $quantity(TextColumn::make('on_hand')->label(__('inventory::stock.fields.on_hand'))->sortable()),
                $quantity(TextColumn::make('reserved')->label(__('inventory::stock.fields.reserved'))->sortable()),
                $quantity(TextColumn::make('available')
                    ->label(__('inventory::stock.fields.available'))
                    ->weight('bold')
                    ->sortable()
                    ->color(fn (StockItem $record): ?string => match (true) {
                        Quantity::compare((string) $record->available, '0') <= 0 => 'danger',
                        $record->isLowStock() => 'warning',
                        default => null,
                    })
                    ->icon(fn (StockItem $record): ?Heroicon => $record->isLowStock() ? Heroicon::OutlinedExclamationTriangle : null)
                    ->tooltip(fn (StockItem $record): ?string => $record->isLowStock() ? __('inventory::stock.low_tooltip', ['point' => Quantity::format($record->low_stock_threshold)]) : null)),
                $quantity(TextColumn::make('low_stock_threshold')->label(__('inventory::stock.fields.reorder_point'))->placeholder('—')->toggleable()),
                TextColumn::make('backorder_policy')->label(__('inventory::stock.fields.backorder_policy'))->badge()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('last_movement_at')->label(__('inventory::stock.fields.last_movement'))->since()->dateTimeTooltip()->placeholder('—')->sortable()->toggleable(),
            ])
            ->groups([
                Group::make('warehouse_id')
                    ->label(__('inventory::stock.fields.warehouse'))
                    ->getTitleFromRecordUsing(fn (StockItem $record): string => $record->warehouse->code)
                    ->collapsible(),
                Group::make('sku')
                    ->label(__('inventory::stock.fields.sku'))
                    ->collapsible(),
            ])
            ->filters([
                SelectFilter::make('warehouse_id')
                    ->label(__('inventory::stock.fields.warehouse'))
                    ->options(fn (): array => StockLookups::warehouses())
                    ->multiple(),
                SelectFilter::make('backorder_policy')->label(__('inventory::stock.fields.backorder_policy'))->options(BackorderPolicy::class),
                TernaryFilter::make('low_stock')
                    ->label(__('inventory::stock.filters.low_stock'))
                    ->queries(
                        true: self::lowStock(...),
                        false: fn (Builder $query): Builder => $query->where(fn (Builder $q) => $q->whereNull('low_stock_threshold')->orWhereColumn('available', '>', 'low_stock_threshold')),
                        blank: fn (Builder $query): Builder => $query,
                    ),
            ])
            // Stock is scanned rather than browsed: the filter form stays visible above
            // the table and applies only on demand, so a low-stock hunt is not slowed
            // by a round-trip per picked value (docs/ux/admin-ia.md §3.5).
            ->filtersLayout(FiltersLayout::AboveContentCollapsible)
            ->deferFilters()
            ->recordActions([
                AdjustStockAction::make()->iconButton(),
                ActionGroup::make([
                    TransferStockAction::make(),
                    StockSettingsAction::make(),
                    MovementsSlideOverAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('setReorderPoint')
                        ->label(__('inventory::stock.actions.set_reorder_point'))
                        ->icon(Heroicon::OutlinedCog6Tooth)
                        ->modalWidth('md')
                        ->authorizeIndividualRecords('update')
                        ->schema([
                            TextInput::make('low_stock_threshold')
                                ->label(__('inventory::stock.fields.reorder_point'))
                                ->required()
                                ->inputMode('decimal')
                                ->rules([new ValidQuantity(allowZero: true)]),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            $threshold = Quantity::of((string) $data['low_stock_threshold']);
                            $updated = 0;

                            /** @var Collection<int, StockItem> $records */
                            foreach ($records as $item) {
                                // Filament filters unauthorised records out; re-check so the domain never relies on the UI alone.
                                if (! Gate::allows('update', $item)) {
                                    continue;
                                }

                                try {
                                    UpdateStockItemSettings::make()->handle($item, ['low_stock_threshold' => $threshold]);
                                    $updated++;
                                } catch (DomainRuleViolation) {
                                    continue;
                                }
                            }

                            Notification::make()->success()->title(__('inventory::stock.notifications.reorder_point_set', ['count' => $updated]))->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ])
            ->emptyStateIcon(Heroicon::OutlinedSquare3Stack3d)
            ->emptyStateHeading(__('inventory::stock.empty.heading'))
            ->emptyStateDescription(__('inventory::stock.empty.description'))
            ->emptyStateActions([ReceiveStockAction::make()]);
    }

    /**
     * @param  Builder<StockItem>  $query
     * @return Builder<StockItem>
     */
    private static function lowStock(Builder $query): Builder
    {
        return $query->lowStock();
    }
}
