<?php

declare(strict_types=1);

namespace Modules\Pricing\Filament\Resources\PriceRules;

use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Modules\Core\Filament\Clusters\CatalogCluster;
use Modules\Core\Filament\Components\MoneyInput;
use Modules\Pricing\Domain\Enums\PriceRuleActionType;
use Modules\Pricing\Domain\Models\PriceRule;
use Modules\Pricing\Filament\Resources\PriceRules\Pages\CreatePriceRule;
use Modules\Pricing\Filament\Resources\PriceRules\Pages\EditPriceRule;
use Modules\Pricing\Filament\Resources\PriceRules\Pages\ListPriceRules;
use Modules\Pricing\Filament\Support\PriceRuleFormState;
use Modules\Pricing\Filament\Support\PricingLookups;
use Modules\Pricing\Filament\Support\RuleSummary;

/**
 * Conditional price adjustments (docs/ux/admin-ia.md §2.2, sub-group "Prices"). Conditions and
 * actions are structured fields — selects, repeaters, toggles — never raw JSON.
 */
final class PriceRuleResource extends Resource
{
    protected static ?string $model = PriceRule::class;

    protected static ?string $cluster = CatalogCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::ReceiptPercent;

    protected static ?int $navigationSort = 8;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationGroup(): string
    {
        return __('pricing::navigation.group');
    }

    public static function getModelLabel(): string
    {
        return __('pricing::rules.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('pricing::rules.plural');
    }

    public static function form(Schema $schema): Schema
    {
        $isType = fn (Get $get, PriceRuleActionType ...$types): bool => in_array(PriceRuleActionType::tryFrom(PriceRuleFormState::value($get('action_type'))), $types, true);

        return $schema->columns(['default' => 1, 'lg' => 3])->components([
            Grid::make(1)->columnSpan(['lg' => 2])->schema([
                Section::make(__('pricing::rules.sections.rule'))->schema([
                    TextInput::make('name')->label(__('pricing::rules.fields.name'))->required()->maxLength(255),
                    Select::make('price_list_id')
                        ->label(__('pricing::rules.fields.price_list'))
                        ->options(fn (): array => PricingLookups::priceListOptions())
                        ->searchable()
                        ->placeholder(__('pricing::rules.placeholders.all_lists'))
                        ->helperText(__('pricing::rules.hints.price_list')),
                ]),
                Section::make(__('pricing::rules.sections.conditions'))
                    ->description(__('pricing::rules.hints.conditions'))
                    ->schema([
                        Grid::make(['default' => 1, 'md' => 2])->schema([
                            Select::make('conditions.customer_group_ids')->label(__('pricing::rules.fields.groups'))->multiple()->searchable()
                                ->options(fn (): array => PricingLookups::customerGroupOptions())->placeholder(__('pricing::rules.placeholders.any')),
                            Select::make('conditions.channel_ids')->label(__('pricing::rules.fields.channels'))->multiple()->searchable()
                                ->options(fn (): array => PricingLookups::channelOptions())->placeholder(__('pricing::rules.placeholders.any')),
                            Select::make('conditions.category_ids')->label(__('pricing::rules.fields.categories'))->multiple()->searchable()
                                ->options(fn (): array => PricingLookups::categoryOptions())->placeholder(__('pricing::rules.placeholders.any'))
                                ->helperText(__('pricing::rules.hints.categories')),
                            Select::make('conditions.brand_ids')->label(__('pricing::rules.fields.brands'))->multiple()->searchable()
                                ->options(fn (): array => PricingLookups::brandOptions())->placeholder(__('pricing::rules.placeholders.any')),
                            TextInput::make('conditions.min_quantity')->label(__('pricing::rules.fields.min_quantity'))
                                ->numeric()->minValue(0.0001)->maxValue(99999999999999)->rule('regex:/^\d{1,14}(\.\d{1,4})?$/')
                                ->helperText(__('pricing::rules.hints.min_quantity')),
                        ]),
                    ]),
                Section::make(__('pricing::rules.sections.action'))->schema([
                    ToggleButtons::make('action_type')
                        ->label(__('pricing::rules.fields.action'))
                        ->options(PriceRuleActionType::class)
                        ->default(PriceRuleActionType::PercentOff->value)
                        ->inline()
                        ->required()
                        ->live(),
                    TextInput::make('action_value')
                        ->label(__('pricing::rules.fields.percent'))
                        ->numeric()->minValue(0)->maxValue(100)->suffix('%')
                        ->required(fn (Get $get): bool => $isType($get, PriceRuleActionType::PercentOff))
                        ->visible(fn (Get $get): bool => $isType($get, PriceRuleActionType::PercentOff)),
                    Repeater::make('action_amounts')
                        ->label(__('pricing::rules.fields.amounts'))
                        ->helperText(__('pricing::rules.hints.amounts'))
                        ->table([
                            TableColumn::make(__('pricing::rules.fields.currency')),
                            TableColumn::make(__('pricing::rules.fields.amount')),
                        ])
                        ->schema([
                            Select::make('currency')->options(fn (): array => PricingLookups::currencyOptions())->required()->live()->distinct(),
                            MoneyInput::make('amount')->required()->currency(fn (Get $get): ?string => $get('currency') ?: null),
                        ])
                        ->minItems(1)
                        ->maxItems(20)
                        ->addActionLabel(__('pricing::rules.actions.add_currency'))
                        ->visible(fn (Get $get): bool => $isType($get, PriceRuleActionType::FixedOff, PriceRuleActionType::FixedPrice))
                        ->required(fn (Get $get): bool => $isType($get, PriceRuleActionType::FixedOff, PriceRuleActionType::FixedPrice)),
                    Repeater::make('action_tiers')
                        ->label(__('pricing::rules.fields.tiers'))
                        ->helperText(__('pricing::rules.hints.tiers'))
                        ->table([
                            TableColumn::make(__('pricing::rules.fields.tier_quantity')),
                            TableColumn::make(__('pricing::rules.fields.tier_percent')),
                        ])
                        ->schema([
                            TextInput::make('min_qty')->numeric()->required()->minValue(0.0001)->maxValue(99999999999999)->rule('regex:/^\d{1,14}(\.\d{1,4})?$/')->distinct(),
                            TextInput::make('percent')->numeric()->required()->minValue(0)->maxValue(100)->suffix('%'),
                        ])
                        ->minItems(1)
                        ->maxItems(50)
                        ->addActionLabel(__('pricing::rules.actions.add_tier'))
                        ->visible(fn (Get $get): bool => $isType($get, PriceRuleActionType::TierTable))
                        ->required(fn (Get $get): bool => $isType($get, PriceRuleActionType::TierTable)),
                ]),
            ]),
            Grid::make(1)->columnSpan(['lg' => 1])->schema([
                Section::make(__('pricing::rules.sections.status'))->schema([
                    Toggle::make('is_active')->label(__('pricing::rules.fields.is_active'))->default(true),
                    TextInput::make('priority')->label(__('pricing::rules.fields.priority'))->numeric()->integer()->default(0)->minValue(-32768)->maxValue(32767)
                        ->helperText(__('pricing::rules.hints.priority')),
                    Toggle::make('stop_processing')->label(__('pricing::rules.fields.stop_processing'))
                        ->helperText(__('pricing::rules.hints.stop_processing')),
                ]),
                Section::make(__('pricing::rules.sections.period'))->schema([
                    DateTimePicker::make('valid_from')->label(__('pricing::rules.fields.valid_from'))->native(false),
                    DateTimePicker::make('valid_to')->label(__('pricing::rules.fields.valid_to'))->native(false)->after('valid_from')
                        ->helperText(__('pricing::rules.hints.valid_to')),
                ]),
                Callout::make(__('pricing::rules.callout.heading'))->description(__('pricing::rules.callout.description'))->info(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $summary = RuleSummary::load();

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('priceList'))
            ->defaultSort('priority')
            ->columns([
                TextColumn::make('name')->label(__('pricing::rules.fields.name'))->searchable()->weight('medium')->wrap(),
                TextColumn::make('priceList.code')->label(__('pricing::rules.fields.price_list'))->badge()->color('gray')->placeholder(__('pricing::rules.placeholders.all_lists')),
                TextColumn::make('action_summary')
                    ->label(__('pricing::rules.fields.action'))
                    ->state(fn (PriceRule $record): string => $summary->action($record))
                    ->badge()
                    ->color('success'),
                TextColumn::make('conditions_summary')
                    ->label(__('pricing::rules.sections.conditions'))
                    ->state(fn (PriceRule $record): array => $summary->conditions($record))
                    ->badge()
                    ->color('gray')
                    ->limitList(3)
                    ->expandableLimitedList()
                    ->placeholder(__('pricing::rules.placeholders.always')),
                TextColumn::make('priority')->label(__('pricing::rules.fields.priority'))->alignCenter()->sortable(),
                TextColumn::make('validity')
                    ->label(__('pricing::rules.fields.validity'))
                    ->state(fn (PriceRule $record): string => $record->valid_from === null && $record->valid_to === null
                        ? __('pricing::prices.always')
                        : ($record->valid_from?->format('d.m.Y') ?? '…').' → '.($record->valid_to?->format('d.m.Y') ?? '…'))
                    ->toggleable(),
                ToggleColumn::make('is_active')
                    ->label(__('pricing::rules.fields.is_active'))
                    ->disabled(fn (PriceRule $record): bool => ! Gate::allows('update', $record)),
            ])
            ->filters([
                SelectFilter::make('action_type')
                    ->label(__('pricing::rules.fields.action'))
                    ->options(PriceRuleActionType::class)
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null) ? $query->whereRaw("action->>'type' = ?", [(string) $data['value']]) : $query),
                SelectFilter::make('price_list_id')->label(__('pricing::rules.fields.price_list'))->options(fn (): array => PricingLookups::priceListOptions()),
                TernaryFilter::make('is_active')->label(__('pricing::rules.fields.is_active')),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([DeleteAction::make()]),
            ])
            ->emptyStateIcon(Heroicon::OutlinedReceiptPercent)
            ->emptyStateHeading(__('pricing::rules.empty.heading'))
            ->emptyStateDescription(__('pricing::rules.empty.description'))
            ->emptyStateActions([CreateAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPriceRules::route('/'),
            'create' => CreatePriceRule::route('/create'),
            'edit' => EditPriceRule::route('/{record}/edit'),
        ];
    }
}
