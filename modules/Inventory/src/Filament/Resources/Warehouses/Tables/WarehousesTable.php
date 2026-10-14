<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\Warehouses\Tables;

use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Inventory\Application\Actions\DeleteWarehouse;
use Modules\Inventory\Domain\Models\Warehouse;
use Modules\Inventory\Filament\Resources\Warehouses\WarehouseResource;
use Modules\Inventory\Filament\Support\StockLookups;

final class WarehousesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount(['stockItems', 'channelAssignments']))
            ->defaultSort('priority')
            ->columns([
                TextColumn::make('code')->label(__('inventory::warehouses.fields.code'))->fontFamily(FontFamily::Mono)->weight('semibold')->searchable()->sortable()->copyable(),
                TextColumn::make('name')
                    ->label(__('inventory::warehouses.fields.name'))
                    ->formatStateUsing(fn (Warehouse $record): string => StockLookups::translated($record->getTranslations('name')))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereRaw('name::text ilike ?', ['%'.addcslashes($search, '%_\\').'%'])),
                TextColumn::make('country_code')->label(__('inventory::warehouses.fields.country'))->badge()->color('gray'),
                TextColumn::make('priority')->label(__('inventory::warehouses.fields.priority'))->numeric()->alignEnd()->sortable(),
                TextColumn::make('stock_items_count')->label(__('inventory::warehouses.fields.stock_items'))->badge()->color('gray')->alignCenter()->sortable(),
                TextColumn::make('channel_assignments_count')->label(__('inventory::warehouses.fields.channels'))->badge()->color('gray')->alignCenter()->toggleable(),
                IconColumn::make('is_default')->label(__('inventory::warehouses.fields.is_default'))->boolean()->trueIcon(Heroicon::Star)->falseIcon(Heroicon::OutlinedMinus)->falseColor('gray')->alignCenter(),
                IconColumn::make('is_active')->label(__('inventory::warehouses.fields.is_active'))->boolean()->alignCenter(),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label(__('inventory::warehouses.fields.is_active')),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('delete')
                    ->label(__('filament-actions::delete.single.label'))
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->authorize('delete')
                    ->requiresConfirmation()
                    ->modalHeading(fn (Warehouse $record): string => __('inventory::warehouses.delete.heading', ['code' => $record->code]))
                    ->modalDescription(__('inventory::warehouses.delete.description'))
                    ->action(function (Warehouse $record, Action $action): void {
                        try {
                            DeleteWarehouse::make()->handle($record);
                        } catch (DomainRuleViolation $e) {
                            Notification::make()->danger()->persistent()->title(__('inventory::warehouses.delete.refused'))->body($e->getMessage())->send();
                            $action->halt();
                        }

                        Notification::make()->success()->title(__('inventory::warehouses.delete.done'))->send();
                    }),
            ])
            ->recordUrl(fn (Warehouse $record): string => WarehouseResource::getUrl('edit', ['record' => $record]))
            ->emptyStateIcon(Heroicon::OutlinedBuildingStorefront)
            ->emptyStateHeading(__('inventory::warehouses.empty.heading'))
            ->emptyStateDescription(__('inventory::warehouses.empty.description'))
            ->emptyStateActions([
                Action::make('create')->label(__('inventory::warehouses.actions.create'))->icon(Heroicon::OutlinedPlus)
                    ->url(fn (): string => WarehouseResource::getUrl('create'))
                    ->visible(fn (): bool => (bool) auth()->user()?->can('create', Warehouse::class)),
            ]);
    }
}
