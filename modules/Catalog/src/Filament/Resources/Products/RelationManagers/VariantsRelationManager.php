<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Resources\Products\RelationManagers;

use Closure;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Modules\Catalog\Domain\Enums\ProductType;
use Modules\Catalog\Domain\Models\OptionValue;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Domain\Models\ProductVariant;
use Modules\Catalog\Filament\Actions\GenerateVariantsAction;
use Modules\Catalog\Filament\Support\CatalogLookups;

/**
 * Variants of a configurable product (docs/ux/admin-ia.md §5.3): inline editing of the activity
 * flag, weight and barcode, bulk (de)activation and the "Generate variants" wizard.
 * Prices belong to Pricing, stock to Inventory — they add their own columns, not Catalog.
 */
final class VariantsRelationManager extends RelationManager
{
    protected static string $relationship = 'variants';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedSquares2x2;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('catalog::variants_ui.title');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Product && $ownerRecord->type === ProductType::Configurable && parent::canViewForRecord($ownerRecord, $pageClass);
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return $ownerRecord instanceof Product ? (string) $ownerRecord->variants()->count() : null;
    }

    /**
     * Variants are edited right from the product card, also on pages that are read-only by default.
     */
    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('sku')
                ->label(__('catalog::variants_ui.fields.sku'))
                ->required()
                ->maxLength(64)
                ->alphaDash()
                ->rules([fn (?ProductVariant $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    $taken = ProductVariant::query()
                        ->whereRaw('upper(sku) = ?', [mb_strtoupper((string) $value)])
                        ->when($record !== null, fn (Builder $q) => $q->whereKeyNot($record->getKey()))
                        ->exists();

                    if ($taken) {
                        $fail(__('catalog::variants.errors.sku_taken', ['sku' => $value]));
                    }
                }]),
            TextInput::make('barcode')->label(__('catalog::variants_ui.fields.barcode'))->maxLength(64),
            TextInput::make('weight_grams')->label(__('catalog::variants_ui.fields.weight'))->numeric()->integer()->minValue(0)->suffix(__('catalog::ui.units.grams')),
            Toggle::make('is_active')->label(__('catalog::variants_ui.fields.is_active')),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('sku')
            ->modelLabel(__('catalog::variants_ui.label'))
            ->pluralModelLabel(__('catalog::variants_ui.plural'))
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('optionValues'))
            ->defaultSort('position')
            ->reorderable('position')
            ->defaultPaginationPageOption(25)
            ->filtersLayout(FiltersLayout::Dropdown)
            ->columns([
                TextColumn::make('sku')
                    ->label(__('catalog::variants_ui.fields.sku'))
                    ->fontFamily(FontFamily::Mono)
                    ->copyable()
                    ->searchable()
                    ->weight('medium'),
                TextColumn::make('combination')
                    ->label(__('catalog::variants_ui.fields.combination'))
                    ->state(fn (ProductVariant $record): array => $record->optionValues
                        ->map(fn (OptionValue $value): string => CatalogLookups::translated($value, 'label'))
                        ->values()
                        ->all())
                    ->badge()
                    ->color('gray')
                    ->placeholder('—'),
                ToggleColumn::make('is_active')
                    ->label(__('catalog::variants_ui.fields.is_active'))
                    ->disabled(fn (ProductVariant $record): bool => ! Gate::allows('update', $record)),
                TextInputColumn::make('weight_grams')
                    ->label(__('catalog::variants_ui.fields.weight'))
                    ->type('number')
                    ->rules(['nullable', 'integer', 'min:0'])
                    ->placeholder(fn (): string => (string) ($this->getOwnerRecord()->weight_grams ?? ''))
                    ->disabled(fn (ProductVariant $record): bool => ! Gate::allows('update', $record))
                    ->toggleable(),
                TextInputColumn::make('barcode')
                    ->label(__('catalog::variants_ui.fields.barcode'))
                    ->rules(['nullable', 'string', 'max:64'])
                    ->disabled(fn (ProductVariant $record): bool => ! Gate::allows('update', $record))
                    ->toggleable(),
                TextColumn::make('combination_hash')
                    ->label(__('catalog::variants_ui.fields.hash'))
                    ->fontFamily(FontFamily::Mono)
                    ->limit(12)
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label(__('catalog::variants_ui.fields.is_active')),
            ])
            ->headerActions([GenerateVariantsAction::make()])
            ->recordActions([
                ActionGroup::make([
                    EditAction::make()->modalWidth('lg'),
                    DeleteAction::make()->modalDescription(__('catalog::variants_ui.delete_description')),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('activate')
                        ->label(__('catalog::variants_ui.bulk.activate'))
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->color('success')
                        ->authorize(fn (): bool => Gate::allows('update', new ProductVariant))
                        ->action(fn (Collection $records) => $records->each(fn (Model $variant): bool => $variant->update(['is_active' => true])))
                        ->successNotificationTitle(__('catalog::variants_ui.bulk.activated'))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('deactivate')
                        ->label(__('catalog::variants_ui.bulk.deactivate'))
                        ->icon(Heroicon::OutlinedPause)
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalDescription(__('catalog::variants_ui.bulk.deactivate_description'))
                        ->authorize(fn (): bool => Gate::allows('update', new ProductVariant))
                        ->action(fn (Collection $records) => $records->each(fn (Model $variant): bool => $variant->update(['is_active' => false])))
                        ->successNotificationTitle(__('catalog::variants_ui.bulk.deactivated'))
                        ->deselectRecordsAfterCompletion(),
                ]),
            ])
            ->emptyStateIcon(Heroicon::OutlinedSquares2x2)
            ->emptyStateHeading(__('catalog::variants_ui.empty.heading'))
            ->emptyStateDescription(__('catalog::variants_ui.empty.description'))
            ->emptyStateActions([GenerateVariantsAction::make()]);
    }
}
