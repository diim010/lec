<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Resources\Products\Tables;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ToggleButtons;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\Catalog\Domain\Enums\ProductStatus;
use Modules\Catalog\Domain\Enums\ProductType;
use Modules\Catalog\Domain\Models\Category;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Filament\Resources\Products\ProductResource;
use Modules\Catalog\Filament\Support\CatalogLookups;
use Modules\Catalog\Filament\Support\ChangesProductStatus;

final class ProductsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['categories:id,name,path', 'brand:id,name']))
            ->defaultSort('updated_at', 'desc')
            ->persistFiltersInSession()
            ->persistSortInSession()
            ->persistSearchInSession()
            ->deferFilters()
            ->filtersLayout(FiltersLayout::Dropdown)
            ->defaultPaginationPageOption(25)
            ->recordUrl(fn (Product $record): ?string => ProductResource::canEdit($record) ? ProductResource::getUrl('edit', ['record' => $record]) : null)
            ->columns([
                TextColumn::make('name')
                    ->label(__('catalog::products_ui.fields.name'))
                    ->description(fn (Product $record): string => $record->sku)
                    ->weight('medium')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->where(fn (Builder $q) => $q
                            ->whereRaw('name::text ilike ?', [CatalogLookups::contains($search)])
                            ->orWhere('sku', 'ilike', CatalogLookups::contains($search))
                            ->orWhereHas('variants', fn (Builder $v) => $v->where('sku', 'ilike', CatalogLookups::contains($search)))))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderByRaw('name->>? '.($direction === 'desc' ? 'desc' : 'asc'), [app()->getLocale()])),
                TextColumn::make('type')->label(__('catalog::products_ui.fields.type'))->badge()->visibleFrom('md'),
                TextColumn::make('status')->label(__('catalog::products_ui.fields.status'))->badge(),
                TextColumn::make('categories.name')
                    ->label(__('catalog::products_ui.fields.categories'))
                    ->badge()
                    ->color('gray')
                    ->limitList(2)
                    ->expandableLimitedList()
                    ->placeholder('—')
                    ->visibleFrom('lg'),
                TextColumn::make('brand.name')->label(__('catalog::products_ui.fields.brand'))->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('variants_count')
                    ->label(__('catalog::products_ui.fields.variants_count'))
                    ->counts('variants')
                    ->numeric()
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('sku')->label(__('catalog::products_ui.fields.sku'))->fontFamily(FontFamily::Mono)->copyable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')->label(__('catalog::products_ui.fields.updated_at'))->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')->label(__('catalog::products_ui.fields.type'))->options(CatalogLookups::enumOptions(ProductType::class))->multiple(),
                SelectFilter::make('brand_id')->label(__('catalog::products_ui.fields.brand'))->options(fn (): array => CatalogLookups::brandOptions())->searchable(),
                SelectFilter::make('categories')
                    ->label(__('catalog::products_ui.fields.categories'))
                    ->options(fn (): array => CatalogLookups::categoryOptions())
                    ->multiple()
                    ->searchable()
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['values'] ?? null),
                        fn (Builder $q) => $q->whereHas('categories', fn (Builder $c) => $c->whereIn((new Category)->qualifyColumn('id'), $data['values'])),
                    )),
                TernaryFilter::make('has_variants')
                    ->label(__('catalog::products_ui.filters.has_variants'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->has('variants'),
                        false: fn (Builder $query): Builder => $query->doesntHave('variants'),
                    ),
                SelectFilter::make('untranslated')
                    ->label(__('catalog::products_ui.filters.untranslated'))
                    ->options(fn (): array => collect(CatalogLookups::locales())
                        ->reject(fn (string $l): bool => $l === CatalogLookups::defaultLocale())
                        ->mapWithKeys(fn (string $l): array => [$l => strtoupper($l)])
                        ->all())
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['value'] ?? null),
                        fn (Builder $q) => $q->whereRaw("coalesce(name->>?, '') = ''", [$data['value']]),
                    )),
            ])
            ->recordActions([
                ActionGroup::make([
                    EditAction::make(),
                    self::statusAction(ProductStatus::Active, 'publish', Heroicon::OutlinedCheckCircle, 'success'),
                    self::statusAction(ProductStatus::Draft, 'unpublish', Heroicon::OutlinedPencilSquare, 'gray'),
                    self::statusAction(ProductStatus::Archived, 'archive', Heroicon::OutlinedArchiveBox, 'danger'),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('changeStatus')
                        ->label(__('catalog::products_ui.actions.change_status'))
                        ->icon(Heroicon::OutlinedArrowPath)
                        ->modalWidth('md')
                        ->schema([
                            ToggleButtons::make('status')
                                ->label(__('catalog::products_ui.fields.status'))
                                ->options(ProductStatus::class)
                                ->inline()
                                ->required()
                                ->default(ProductStatus::Active->value),
                        ])
                        ->action(fn (Collection $records, array $data) => ChangesProductStatus::apply($records, $data['status'] instanceof ProductStatus ? $data['status'] : ProductStatus::from($data['status'])))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('archive')
                        ->label(__('catalog::products_ui.actions.archive'))
                        ->icon(Heroicon::OutlinedArchiveBox)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading(__('catalog::products_ui.bulk.archive_heading'))
                        ->modalDescription(__('catalog::products_ui.bulk.archive_description'))
                        ->modalSubmitActionLabel(__('catalog::products_ui.actions.archive'))
                        ->action(fn (Collection $records) => ChangesProductStatus::apply($records, ProductStatus::Archived))
                        ->deselectRecordsAfterCompletion(),
                ]),
            ])
            ->emptyStateIcon(Heroicon::OutlinedCube)
            ->emptyStateHeading(__('catalog::products_ui.empty.heading'))
            ->emptyStateDescription(__('catalog::products_ui.empty.description'))
            ->emptyStateActions([CreateAction::make()]);
    }

    private static function statusAction(ProductStatus $status, string $name, Heroicon $icon, string $color): Action
    {
        return Action::make($name)
            ->label(__("catalog::products_ui.actions.{$name}"))
            ->icon($icon)
            ->color($color)
            ->authorize(fn (Product $record): bool => auth()->user()?->can($status === ProductStatus::Active ? 'publish' : 'update', $record) ?? false)
            ->visible(fn (Product $record): bool => $record->status !== $status)
            ->requiresConfirmation($status === ProductStatus::Archived)
            ->modalHeading(fn (Product $record): string => __('catalog::products_ui.confirm.archive_heading', ['name' => CatalogLookups::translated($record, 'name')]))
            ->modalDescription(__('catalog::products_ui.confirm.archive_description'))
            ->modalSubmitActionLabel(__('catalog::products_ui.actions.archive'))
            ->action(fn (Product $record) => ChangesProductStatus::apply([$record], $status));
    }
}
