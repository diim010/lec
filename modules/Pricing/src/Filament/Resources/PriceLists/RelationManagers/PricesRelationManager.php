<?php

declare(strict_types=1);

namespace Modules\Pricing\Filament\Resources\PriceLists\RelationManagers;

use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Pricing\Application\Actions\ImportPrices;
use Modules\Pricing\Application\Actions\SavePrice;
use Modules\Pricing\Domain\Models\Price;
use Modules\Pricing\Domain\Models\PriceList;
use Modules\Pricing\Filament\Support\PriceColumns;
use Modules\Pricing\Filament\Support\PriceForm;
use Modules\Pricing\Infrastructure\VariantLookup;

/**
 * Price grid of a list (docs/ux/admin-ia.md §3.2): inline-editable prices and compare-at prices per
 * variant and quantity tier, add/edit in a modal, spreadsheet paste import and a bulk percentage change.
 */
final class PricesRelationManager extends RelationManager
{
    protected static string $relationship = 'prices';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedCurrencyDollar;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('pricing::prices.title');
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return $ownerRecord instanceof PriceList ? (string) $ownerRecord->prices()->count() : null;
    }

    /**
     * Prices are edited from the list card itself; each action still authorizes against PricePolicy.
     */
    public function isReadOnly(): bool
    {
        return false;
    }

    /**
     * Variant labels of the whole page are loaded in one batch instead of per row.
     *
     * @return Collection<int, Price>|Paginator<int, Price>|CursorPaginator<int, Price>
     */
    public function getTableRecords(): Collection|Paginator|CursorPaginator
    {
        $records = parent::getTableRecords();
        $items = $records instanceof Paginator || $records instanceof CursorPaginator ? $records->items() : $records->all();

        app(VariantLookup::class)->prime(array_map(fn (mixed $price): int => (int) $price->variant_id, $items));

        return $records;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(PriceForm::components(
            currency: fn (): string => $this->priceList()->currency,
        ));
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('variant_id')
            ->modelLabel(__('pricing::prices.label'))
            ->pluralModelLabel(__('pricing::prices.plural'))
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('priceList'))
            ->defaultSort('id')
            ->defaultPaginationPageOption(25)
            ->filtersLayout(FiltersLayout::Dropdown)
            ->columns(PriceColumns::make())
            ->filters([
                Filter::make('tiers')->label(__('pricing::prices.filters.tiers'))->toggle()
                    ->query(fn (Builder $query): Builder => $query->where('min_quantity', '>', 1)),
                SelectFilter::make('validity')
                    ->label(__('pricing::prices.filters.validity'))
                    ->options([
                        'current' => __('pricing::prices.filters.current'),
                        'scheduled' => __('pricing::prices.filters.scheduled'),
                        'expired' => __('pricing::prices.filters.expired'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value'] ?? null) {
                            'current' => tap($query, static function (Builder $builder): void {
                                (new Price)->scopeEffective($builder);
                            }),
                            'scheduled' => $query->where('valid_from', '>', now()),
                            'expired' => $query->where('valid_to', '<=', now()),
                            default => $query,
                        };
                    }),
            ])
            ->headerActions([
                $this->createAction(),
                $this->importAction(),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth('2xl')
                    ->fillForm(fn (Price $record): array => [
                        'variant_id' => $record->variant_id,
                        'min_quantity' => rtrim(rtrim((string) $record->min_quantity, '0'), '.'),
                        'amount' => $record->price?->minor,
                        'compare_at_amount' => $record->compare_at?->minor,
                        'valid_from' => $record->valid_from,
                        'valid_to' => $record->valid_to,
                    ])
                    ->using(fn (Price $record, array $data, EditAction $action): Model => $this->save($action, $record, $data)),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    $this->adjustAction(),
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateIcon(Heroicon::OutlinedCurrencyDollar)
            ->emptyStateHeading(__('pricing::prices.empty.heading'))
            ->emptyStateDescription(__('pricing::prices.empty.description'))
            ->emptyStateActions([$this->createAction(), $this->importAction()]);
    }

    private function createAction(): CreateAction
    {
        return CreateAction::make()
            ->label(__('pricing::prices.actions.add'))
            ->modalWidth('2xl')
            ->using(fn (array $data, CreateAction $action): Model => $this->save($action, null, $data));
    }

    private function importAction(): Action
    {
        return Action::make('import')
            ->label(__('pricing::prices.actions.import'))
            ->icon(Heroicon::OutlinedClipboardDocumentList)
            ->color('gray')
            ->modalWidth('3xl')
            ->modalHeading(__('pricing::prices.import.heading'))
            ->modalDescription(__('pricing::prices.import.description'))
            ->modalSubmitActionLabel(__('pricing::prices.import.submit'))
            ->authorize(fn (): bool => Gate::allows('create', Price::class) && Gate::allows('update', new Price))
            ->schema([
                Textarea::make('data')
                    ->label(__('pricing::prices.import.field'))
                    ->required()
                    ->rows(10)
                    ->maxLength(200000)
                    ->placeholder("SKU-100;1;1999.00;2499.00\nSKU-100;10;1799.00\nSKU-200;1;499.90")
                    ->helperText(__('pricing::prices.import.hint', ['max' => 1000])),
            ])
            ->action(function (array $data, Action $action): void {
                try {
                    $result = ImportPrices::make()->handle($this->priceList(), (string) $data['data']);
                } catch (DomainRuleViolation $violation) {
                    Notification::make()->danger()->title(__('pricing::prices.import.failed'))->body($violation->getMessage())->persistent()->send();
                    $action->halt();

                    return;
                }

                Notification::make()->success()->title(__('pricing::prices.import.done', $result))->send();
            });
    }

    private function adjustAction(): BulkAction
    {
        return BulkAction::make('adjust')
            ->label(__('pricing::prices.bulk.adjust'))
            ->icon(Heroicon::OutlinedArrowTrendingUp)
            ->modalHeading(__('pricing::prices.bulk.adjust_heading'))
            ->modalDescription(__('pricing::prices.bulk.adjust_description'))
            ->deselectRecordsAfterCompletion()
            ->authorize(fn (): bool => Gate::allows('update', new Price))
            ->schema([
                TextInput::make('percent')
                    ->label(__('pricing::prices.bulk.percent'))
                    ->required()
                    ->numeric()
                    ->minValue(-90)
                    ->maxValue(1000)
                    ->suffix('%')
                    ->helperText(__('pricing::prices.bulk.percent_hint')),
            ])
            ->action(function (Collection $records, array $data): void {
                $changed = 0;
                $skipped = 0;

                foreach ($records as $price) {
                    /** @var Price $price */
                    if (! Gate::allows('update', $price) || $price->price === null) {
                        $skipped++;

                        continue;
                    }

                    try {
                        $new = $price->price->plus($price->price->percentage((string) $data['percent']));
                        SavePrice::make()->handle($this->priceList(), $price, [
                            'amount' => max(0, $new->minor),
                            'compare_at_amount' => $price->compare_at?->minor,
                        ]);
                        $changed++;
                    } catch (DomainRuleViolation) {
                        $skipped++;
                    }
                }

                Notification::make()
                    ->title(__('pricing::prices.bulk.adjusted', ['count' => $changed]))
                    ->body($skipped > 0 ? __('pricing::prices.bulk.skipped', ['count' => $skipped]) : null)
                    ->color($skipped > 0 ? 'warning' : 'success')
                    ->send();
            });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function save(Action $action, ?Price $price, array $data): Model
    {
        try {
            return SavePrice::make()->handle($this->priceList(), $price, [
                'variant_id' => (int) ($data['variant_id'] ?? $price?->variant_id),
                'min_quantity' => (string) ($data['min_quantity'] ?? '1'),
                'amount' => $data['amount'],
                'compare_at_amount' => $data['compare_at_amount'] ?? null,
                'valid_from' => $data['valid_from'] ?? null,
                'valid_to' => $data['valid_to'] ?? null,
            ]);
        } catch (DomainRuleViolation $violation) {
            Notification::make()->danger()->title($violation->getMessage())->send();
            $action->halt();

            throw $violation;
        }
    }

    private function priceList(): PriceList
    {
        /** @var PriceList */
        return $this->getOwnerRecord();
    }
}
