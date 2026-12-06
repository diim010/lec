<?php

declare(strict_types=1);

namespace Modules\Pricing\Filament\Resources\PriceLists;

use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Unique;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Core\Filament\Clusters\CatalogCluster;
use Modules\Core\Filament\Components\TranslatableTabs;
use Modules\Localization\Domain\Enums\TaxMode;
use Modules\Pricing\Domain\Enums\PriceListType;
use Modules\Pricing\Domain\Enums\RoundingStrategy;
use Modules\Pricing\Domain\Models\PriceList;
use Modules\Pricing\Filament\Resources\PriceLists\Pages\CreatePriceList;
use Modules\Pricing\Filament\Resources\PriceLists\Pages\EditPriceList;
use Modules\Pricing\Filament\Resources\PriceLists\Pages\ListPriceLists;
use Modules\Pricing\Filament\Resources\PriceLists\RelationManagers\AssignmentsRelationManager;
use Modules\Pricing\Filament\Resources\PriceLists\RelationManagers\PricesRelationManager;
use Modules\Pricing\Filament\Support\PricingLookups;

/**
 * Price lists live in the Catalog cluster, sub-group "Prices" (docs/ux/admin-ia.md §2.2).
 * The edit page carries the price grid and the assignments as relation managers.
 */
final class PriceListResource extends Resource
{
    protected static ?string $model = PriceList::class;

    protected static ?string $cluster = CatalogCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCurrencyDollar;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::CurrencyDollar;

    protected static ?int $navigationSort = 7;

    protected static ?string $recordTitleAttribute = 'code';

    public static function getNavigationGroup(): string
    {
        return __('pricing::navigation.group');
    }

    public static function getModelLabel(): string
    {
        return __('pricing::price_lists.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('pricing::price_lists.plural');
    }

    public static function getRecordTitle(?Model $record): ?string
    {
        return $record instanceof PriceList ? $record->code : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'lg' => 3])->components([
            Grid::make(1)->columnSpan(['lg' => 2])->schema([
                Section::make(__('pricing::price_lists.sections.main'))->schema([
                    TranslatableTabs::make('name_translations')->fields(fn (string $locale, bool $isDefault): array => [
                        TextInput::make("name.{$locale}")->label(__('pricing::price_lists.fields.name'))->required($isDefault)->maxLength(150),
                    ]),
                    Grid::make(['default' => 1, 'md' => 2])->schema([
                        TextInput::make('code')
                            ->label(__('pricing::price_lists.fields.code'))
                            ->required()
                            ->maxLength(64)
                            ->regex('/^[a-z0-9][a-z0-9_-]*$/')
                            ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule): Unique => $rule->whereNull('deleted_at'))
                            ->helperText(__('pricing::price_lists.hints.code')),
                        Select::make('currency')
                            ->label(__('pricing::price_lists.fields.currency'))
                            ->options(fn (): array => PricingLookups::currencyOptions())
                            ->required()
                            ->live()
                            ->disabled(fn (?PriceList $record): bool => $record?->prices()->exists() ?? false)
                            ->helperText(fn (?PriceList $record): string => $record?->prices()->exists()
                                ? __('pricing::price_lists.hints.currency_locked')
                                : __('pricing::price_lists.hints.currency')),
                    ]),
                    ToggleButtons::make('type')
                        ->label(__('pricing::price_lists.fields.type'))
                        ->options(PriceListType::class)
                        ->default(PriceListType::Retail->value)
                        ->inline()
                        ->required(),
                    ToggleButtons::make('tax_mode')
                        ->label(__('pricing::price_lists.fields.tax_mode'))
                        ->options(TaxMode::class)
                        ->default(TaxMode::Inclusive->value)
                        ->inline()
                        ->required(),
                    Select::make('parent_id')
                        ->label(__('pricing::price_lists.fields.parent'))
                        ->options(fn (Get $get, ?PriceList $record): array => PricingLookups::priceListOptions(self::currency($get('currency')), $record?->id))
                        ->searchable()
                        ->placeholder(__('pricing::price_lists.placeholders.no_parent'))
                        ->helperText(__('pricing::price_lists.hints.parent')),
                ]),
                Section::make(__('pricing::price_lists.sections.conversion'))
                    ->description(__('pricing::price_lists.hints.conversion'))
                    ->collapsible()
                    ->schema([
                        Toggle::make('auto_convert')->label(__('pricing::price_lists.fields.auto_convert'))->live(),
                        Grid::make(['default' => 1, 'md' => 2])
                            ->visible(fn (Get $get): bool => (bool) $get('auto_convert'))
                            ->schema([
                                Select::make('conversion.source_price_list_id')
                                    ->label(__('pricing::price_lists.fields.source_list'))
                                    ->options(fn (Get $get, ?PriceList $record): array => PricingLookups::priceListOptions(self::currency($get('currency')), $record?->id, sameCurrency: false))
                                    ->searchable()
                                    ->required(fn (Get $get): bool => (bool) $get('auto_convert'))
                                    ->helperText(__('pricing::price_lists.hints.source_list')),
                                TextInput::make('conversion.markup_percent')
                                    ->label(__('pricing::price_lists.fields.markup'))
                                    ->numeric()
                                    ->minValue(-90)
                                    ->maxValue(1000)
                                    ->suffix('%')
                                    ->default('0')
                                    ->helperText(__('pricing::price_lists.hints.markup')),
                                Select::make('conversion.rounding.strategy')
                                    ->label(__('pricing::price_lists.fields.rounding'))
                                    ->options(RoundingStrategy::class)
                                    ->default(RoundingStrategy::None->value)
                                    ->selectablePlaceholder(false)
                                    ->live(),
                                TextInput::make('conversion.rounding.ending')
                                    ->label(__('pricing::price_lists.fields.ending'))
                                    ->numeric()->integer()->minValue(0)->maxValue(99)
                                    ->default(99)
                                    ->visible(fn (Get $get): bool => self::strategy($get('conversion.rounding.strategy')) === RoundingStrategy::Ending)
                                    ->helperText(__('pricing::price_lists.hints.ending')),
                                TextInput::make('conversion.rounding.step')
                                    ->label(__('pricing::price_lists.fields.step'))
                                    ->numeric()->integer()->minValue(1)->maxValue(1000000)
                                    ->default(50)
                                    ->visible(fn (Get $get): bool => self::strategy($get('conversion.rounding.strategy')) === RoundingStrategy::Step)
                                    ->helperText(__('pricing::price_lists.hints.step')),
                            ]),
                    ]),
            ]),
            Grid::make(1)->columnSpan(['lg' => 1])->schema([
                Section::make(__('pricing::price_lists.sections.status'))->schema([
                    Toggle::make('is_active')->label(__('pricing::price_lists.fields.is_active'))->default(true),
                    TextInput::make('priority')
                        ->label(__('pricing::price_lists.fields.priority'))
                        ->numeric()->integer()->default(0)->minValue(-32768)->maxValue(32767)
                        ->helperText(__('pricing::price_lists.hints.priority')),
                    DateTimePicker::make('valid_from')->label(__('pricing::price_lists.fields.valid_from'))->native(false),
                    DateTimePicker::make('valid_to')->label(__('pricing::price_lists.fields.valid_to'))->native(false)->after('valid_from')
                        ->helperText(__('pricing::price_lists.hints.valid_to')),
                ]),
                Callout::make(__('pricing::price_lists.callout.heading'))->description(__('pricing::price_lists.callout.description'))->info(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('parent')->withCount(['prices', 'assignments']))
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->label(__('pricing::price_lists.fields.code'))->fontFamily(FontFamily::Mono)->weight('medium')->searchable()->sortable()->copyable(),
                TextColumn::make('name')
                    ->label(__('pricing::price_lists.fields.name'))
                    ->state(fn (PriceList $record): string => (string) $record->getTranslation('name', app()->getLocale()))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereRaw('lower(name::text) like ?', ['%'.addcslashes(mb_strtolower($search), '\\%_').'%']))
                    ->wrap(),
                TextColumn::make('type')->label(__('pricing::price_lists.fields.type'))->badge(),
                TextColumn::make('currency')->label(__('pricing::price_lists.fields.currency'))->badge()->color('gray'),
                TextColumn::make('tax_mode')->label(__('pricing::price_lists.fields.tax_mode'))->badge()->color('gray')->toggleable(),
                TextColumn::make('parent.code')->label(__('pricing::price_lists.fields.parent'))->placeholder('—')->fontFamily(FontFamily::Mono)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('prices_count')->label(__('pricing::price_lists.fields.prices_count'))->numeric()->alignEnd()->sortable(),
                TextColumn::make('assignments_count')->label(__('pricing::price_lists.fields.assignments_count'))->numeric()->alignEnd()->sortable()->toggleable(),
                ToggleColumn::make('is_active')
                    ->label(__('pricing::price_lists.fields.is_active'))
                    ->disabled(fn (PriceList $record): bool => ! Gate::allows('update', $record)),
            ])
            ->filters([
                SelectFilter::make('type')->label(__('pricing::price_lists.fields.type'))->options(PriceListType::class),
                SelectFilter::make('currency')->label(__('pricing::price_lists.fields.currency'))->options(fn (): array => PricingLookups::currencyOptions()),
                TernaryFilter::make('is_active')->label(__('pricing::price_lists.fields.is_active')),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([self::deleteAction()]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([self::bulkDeleteAction()]),
            ])
            ->emptyStateIcon(Heroicon::OutlinedCurrencyDollar)
            ->emptyStateHeading(__('pricing::price_lists.empty.heading'))
            ->emptyStateDescription(__('pricing::price_lists.empty.description'))
            ->emptyStateActions([CreateAction::make()]);
    }

    /**
     * Delete that reports a blocked list (parent / conversion source of another list) instead of failing.
     */
    public static function deleteAction(): DeleteAction
    {
        return DeleteAction::make()
            ->modalDescription(__('pricing::price_lists.delete_description'))
            ->using(function (PriceList $record, DeleteAction $action): bool {
                try {
                    /** @throws DomainRuleViolation */
                    return (bool) $record->delete();
                } catch (DomainRuleViolation $violation) {
                    $action->failureNotificationTitle($violation->getMessage());

                    return false;
                }
            });
    }

    /**
     * Per-record authorization and blocker handling: lists the user cannot delete, or that other lists
     * depend on, are skipped and reported.
     */
    private static function bulkDeleteAction(): BulkAction
    {
        return BulkAction::make('delete')
            ->label(__('pricing::price_lists.bulk.delete'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription(__('pricing::price_lists.delete_description'))
            ->deselectRecordsAfterCompletion()
            ->authorize(fn (): bool => Gate::allows('deleteAny', PriceList::class))
            ->action(function (Collection $records): void {
                $deleted = 0;

                foreach ($records as $record) {
                    if (! Gate::allows('delete', $record)) {
                        continue;
                    }

                    try {
                        /** @throws DomainRuleViolation */
                        $deleted += $record->delete() ? 1 : 0;
                    } catch (DomainRuleViolation) {
                        // reported through the skipped count below
                    }
                }

                $skipped = $records->count() - $deleted;
                Notification::make()
                    ->title(__('pricing::price_lists.bulk.deleted', ['count' => $deleted]))
                    ->body($skipped > 0 ? __('pricing::price_lists.bulk.skipped', ['count' => $skipped]) : null)
                    ->color($skipped > 0 ? 'warning' : 'success')
                    ->send();
            });
    }

    private static function strategy(mixed $value): RoundingStrategy
    {
        return $value instanceof RoundingStrategy ? $value : (RoundingStrategy::tryFrom((string) $value) ?? RoundingStrategy::None);
    }

    private static function currency(mixed $value): ?string
    {
        return filled($value) ? (string) $value : null;
    }

    public static function getRelations(): array
    {
        return [PricesRelationManager::class, AssignmentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPriceLists::route('/'),
            'create' => CreatePriceList::route('/create'),
            'edit' => EditPriceList::route('/{record}/edit'),
        ];
    }
}
