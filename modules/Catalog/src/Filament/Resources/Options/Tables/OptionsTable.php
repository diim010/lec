<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Resources\Options\Tables;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Catalog\Domain\Enums\OptionType;
use Modules\Catalog\Domain\Models\Option;
use Modules\Catalog\Filament\Resources\Options\OptionResource;
use Modules\Catalog\Filament\Support\CatalogLookups;

final class OptionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount(['values', 'productOptions']))
            ->defaultSort('sort')
            ->persistFiltersInSession()
            ->persistSearchInSession()
            ->recordUrl(fn (Option $record): ?string => OptionResource::canEdit($record) ? OptionResource::getUrl('edit', ['record' => $record]) : null)
            ->columns([
                TextColumn::make('name')
                    ->label(__('catalog::options_ui.fields.name'))
                    ->weight('medium')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $q) => $q
                        ->whereRaw('name::text ilike ?', [CatalogLookups::contains($search)])
                        ->orWhere('code', 'ilike', CatalogLookups::contains($search)))),
                TextColumn::make('code')->label(__('catalog::options_ui.fields.code'))->fontFamily(FontFamily::Mono)->copyable()->color('gray'),
                TextColumn::make('type')->label(__('catalog::options_ui.fields.type'))->badge()->color('gray'),
                TextColumn::make('values_count')->label(__('catalog::options_ui.fields.values_count'))->badge()->color('gray')->alignCenter(),
                TextColumn::make('product_options_count')
                    ->label(__('catalog::options_ui.fields.products_count'))
                    ->formatStateUsing(fn (int $state): string => $state === 0 ? '—' : __('catalog::options_ui.used_in', ['count' => $state]))
                    ->alignEnd()
                    ->sortable(),
                IconColumn::make('is_active')->label(__('catalog::options_ui.fields.is_active'))->boolean()->alignCenter()->toggleable(),
                TextColumn::make('updated_at')->label(__('catalog::options_ui.fields.updated_at'))->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')->label(__('catalog::options_ui.fields.type'))->options(CatalogLookups::enumOptions(OptionType::class))->multiple(),
                TernaryFilter::make('in_use')
                    ->label(__('catalog::options_ui.filters.in_use'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->has('productOptions'),
                        false: fn (Builder $query): Builder => $query->doesntHave('productOptions'),
                    ),
            ])
            ->recordActions([
                EditAction::make(),
                self::deleteAction(DeleteAction::make()),
            ])
            ->emptyStateIcon(Heroicon::OutlinedAdjustmentsHorizontal)
            ->emptyStateHeading(__('catalog::options_ui.empty.heading'))
            ->emptyStateDescription(__('catalog::options_ui.empty.description'))
            ->emptyStateActions([CreateAction::make()]);
    }

    /**
     * Delete is blocked while products use the option: shown disabled with the reason as a tooltip,
     * and re-checked server-side.
     */
    public static function deleteAction(DeleteAction $action): DeleteAction
    {
        return $action
            ->disabled(fn (Option $record): bool => self::usage($record) > 0)
            ->tooltip(fn (Option $record): ?string => ($count = self::usage($record)) > 0 ? __('catalog::options_ui.used_in', ['count' => $count]) : null)
            ->before(function (DeleteAction $action, Option $record): void {
                if (self::usage($record) > 0) {
                    Notification::make()->danger()->title(__('catalog::options.errors.in_use'))->send();
                    $action->cancel();
                }
            });
    }

    private static function usage(Option $option): int
    {
        return $option->product_options_count ?? $option->productOptions()->count();
    }
}
