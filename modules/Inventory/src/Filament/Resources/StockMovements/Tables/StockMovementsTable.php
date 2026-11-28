<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\StockMovements\Tables;

use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Enums\PaginationMode;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Inventory\Application\Actions\ReverseMovement;
use Modules\Inventory\Domain\Enums\StockMovementType;
use Modules\Inventory\Domain\Models\StockItem;
use Modules\Inventory\Domain\Models\StockMovement;
use Modules\Inventory\Domain\ValueObjects\Quantity;
use Modules\Inventory\Filament\Support\StockLookups;

final class StockMovementsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['warehouse', 'stockItem']))
            ->defaultSort('id', 'desc')
            ->paginationMode(PaginationMode::Cursor)
            ->persistFiltersInSession()
            ->persistSearchInSession()
            ->columns([
                TextColumn::make('occurred_at')->label(__('inventory::movements.fields.occurred_at'))->dateTime()->description(fn (StockMovement $record): string => $record->occurred_at->diffForHumans()),
                TextColumn::make('type')->label(__('inventory::movements.fields.type'))->badge(),
                TextColumn::make('stockItem.sku')
                    ->label(__('inventory::movements.fields.sku'))
                    ->weight('semibold')
                    ->fontFamily(FontFamily::Mono)
                    ->searchable()
                    ->description(fn (StockMovement $record): string => StockLookups::variantName($record->variant_id)),
                TextColumn::make('warehouse.code')->label(__('inventory::movements.fields.warehouse'))->badge()->color('gray'),
                TextColumn::make('quantity')
                    ->label(__('inventory::movements.fields.quantity'))
                    ->alignEnd()
                    ->weight('bold')
                    ->color(fn (StockMovement $record): string => Quantity::isNegative((string) $record->quantity) ? 'danger' : 'success')
                    ->formatStateUsing(fn (mixed $state): string => (Quantity::isPositive((string) $state) ? '+' : '').Quantity::format((string) $state)),
                TextColumn::make('balance_after')->label(__('inventory::movements.fields.balance_after'))->alignEnd()->formatStateUsing(fn (mixed $state): string => Quantity::format((string) $state)),
                TextColumn::make('reference_type')
                    ->label(__('inventory::movements.fields.document'))
                    ->placeholder('—')
                    ->formatStateUsing(fn (StockMovement $record): string => $record->reference_type === null ? '—' : $record->reference_type.($record->reference_id === null ? '' : ' #'.$record->reference_id))
                    ->description(fn (StockMovement $record): ?string => $record->reason),
                TextColumn::make('created_by')
                    ->label(__('inventory::movements.fields.author'))
                    ->placeholder(__('inventory::movements.system'))
                    ->formatStateUsing(fn (mixed $state): string => StockLookups::userName(is_numeric($state) ? (int) $state : null) ?: '#'.$state)
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('type')->label(__('inventory::movements.fields.type'))->options(StockMovementType::class)->multiple(),
                SelectFilter::make('warehouse_id')->label(__('inventory::movements.fields.warehouse'))->options(fn (): array => StockLookups::warehouses()),
                Filter::make('occurred')
                    ->label(__('inventory::movements.fields.occurred_at'))
                    ->schema([
                        DatePicker::make('from')->label(__('inventory::movements.filters.from')),
                        DatePicker::make('until')->label(__('inventory::movements.filters.until')),
                    ])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(filled($data['from'] ?? null), fn (Builder $q) => $q->where('occurred_at', '>=', $data['from']))
                        ->when(filled($data['until'] ?? null), fn (Builder $q) => $q->where('occurred_at', '<', Carbon::parse((string) $data['until'])->addDay()))),
                Filter::make('document')
                    ->label(__('inventory::movements.fields.document'))
                    ->schema([TextInput::make('reference_type')->label(__('inventory::movements.filters.document_type'))->maxLength(64)])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(filled($data['reference_type'] ?? null), fn (Builder $q) => $q->where('reference_type', 'ilike', '%'.addcslashes((string) $data['reference_type'], '%_\\').'%'))),
            ])
            // The journal is audited by hunting, not paging: filters sit above the
            // table and are applied on demand (docs/ux/admin-ia.md §3.5).
            ->filtersLayout(FiltersLayout::AboveContentCollapsible)
            ->deferFilters()
            ->recordActions([
                self::reverseAction(),
            ])
            ->emptyStateIcon(Heroicon::OutlinedArrowsRightLeft)
            ->emptyStateHeading(__('inventory::movements.empty.heading'))
            ->emptyStateDescription(__('inventory::movements.empty.description'));
    }

    private static function reverseAction(): Action
    {
        return Action::make('reverse')
            ->label(__('inventory::movements.actions.reverse'))
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('warning')
            ->iconButton()
            ->tooltip(__('inventory::movements.actions.reverse'))
            ->visible(fn (StockMovement $record): bool => $record->type->isReversible())
            ->authorize(fn (): bool => Gate::allows('adjust', StockItem::class))
            ->modalWidth('lg')
            ->modalHeading(fn (StockMovement $record): string => __('inventory::movements.reverse.heading', ['quantity' => Quantity::format((string) $record->quantity)]))
            ->modalDescription(__('inventory::movements.reverse.description'))
            ->modalSubmitActionLabel(__('inventory::movements.actions.reverse'))
            ->schema([Textarea::make('reason')->label(__('inventory::movements.fields.reason'))->required()->minLength(3)->maxLength(255)->rows(2)])
            ->action(function (array $data, StockMovement $record, Action $action): void {
                try {
                    ReverseMovement::make()->handle($record, (string) $data['reason'], auth()->id() === null ? null : (int) auth()->id());
                } catch (DomainRuleViolation $e) {
                    Notification::make()->danger()->persistent()->title(__('inventory::stock.notifications.refused'))->body($e->getMessage())->send();
                    $action->halt();
                }

                Notification::make()->success()->title(__('inventory::movements.notifications.reversed'))->send();
            });
    }
}
