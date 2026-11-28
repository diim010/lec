<?php

declare(strict_types=1);

namespace Modules\Marketing\Filament\Resources\Promotions;

use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Core\Filament\Clusters\MarketingCluster;
use Modules\Core\Filament\Components\TranslatableTabs;
use Modules\Marketing\Domain\Enums\PromotionActionType;
use Modules\Marketing\Domain\Enums\PromotionMatchMode;
use Modules\Marketing\Domain\Enums\PromotionStatus;
use Modules\Marketing\Domain\Models\Promotion;
use Modules\Marketing\Filament\Resources\Promotions\Pages\ManagePromotions;
use UnitEnum;

final class PromotionResource extends Resource
{
    protected static ?string $model = Promotion::class;

    protected static ?string $cluster = MarketingCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = null;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'code';

    public static function getModelLabel(): string
    {
        return __('marketing::promotions.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('marketing::promotions.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('marketing::promotions.sections.identity'))
                ->schema([
                    TextInput::make('code')->label(__('marketing::promotions.fields.code'))
                        ->required()->maxLength(64)->alphaDash()->unique(ignoreRecord: true)
                        ->disabledOn('edit'),
                    TranslatableTabs::make('name_translations')
                        ->fields(fn (string $locale, bool $isDefault) => [
                            TextInput::make("name.{$locale}")->label(__('marketing::promotions.fields.name'))
                                ->required($isDefault)->maxLength(150)->rule('string'),
                        ])
                        ->tracked(['name']),
                ]),
            Grid::make(['default' => 1, 'sm' => 2])->schema([
                Select::make('status')->label(__('marketing::promotions.fields.status'))
                    ->options(collect(PromotionStatus::cases())->mapWithKeys(fn ($c) => [$c->value => $c->getLabel()])->all())
                    ->default(PromotionStatus::Scheduled->value)->required(),
                TextInput::make('priority')->label(__('marketing::promotions.fields.priority'))
                    ->numeric()->integer()->default(0)->helperText(__('marketing::promotions.hints.priority')),
                Select::make('match_mode')->label(__('marketing::promotions.fields.match_mode'))
                    ->options(collect(PromotionMatchMode::cases())->mapWithKeys(fn ($c) => [$c->value => $c->getLabel()])->all())
                    ->default(PromotionMatchMode::All->value)->required(),
                Grid::make(2)->schema([
                    DatePicker::make('valid_from')->label(__('marketing::promotions.fields.valid_from'))->native(false),
                    DatePicker::make('valid_to')->label(__('marketing::promotions.fields.valid_to'))->native(false),
                ]),
            ]),
            Section::make(__('marketing::promotions.fields.conditions'))
                ->description(__('marketing::promotions.hints.conditions'))
                ->schema([
                    Repeater::make('conditions')
                        ->label(__('marketing::promotions.fields.conditions'))
                        ->schema([
                            Select::make('type')->label(__('marketing::promotions.condition.type'))
                                ->options([
                                    'cart_subtotal_min' => 'Cart subtotal ≥',
                                    'cart_subtotal_max' => 'Cart subtotal ≤',
                                    'customer_group_in' => 'Customer group',
                                    'customer_type_in' => 'Customer type',
                                    'accepts_marketing' => 'Marketing consent',
                                    'channel_in' => 'Channel',
                                    'segment_in' => 'Segment',
                                    'product_in' => 'Product',
                                    'category_in' => 'Category',
                                    'coupon_required' => 'Coupon code',
                                    'first_order' => 'First order',
                                    'date_window' => 'Date window',
                                ])->required(),
                            TextInput::make('value')->label(__('marketing::promotions.condition.value'))->maxLength(255),
                        ])
                        ->itemLabel(fn (array $state): ?string => isset($state['type']) ? (string) $state['type'] : null)
                        ->collapsible()->collapsed()->defaultItems(0)->columnSpanFull(),
                ]),
            Section::make(__('marketing::promotions.fields.actions'))
                ->schema([
                    Repeater::make('actions')
                        ->label(__('marketing::promotions.fields.actions'))
                        ->schema([
                            Select::make('type')->label(__('marketing::promotions.action.type'))
                                ->options(collect(PromotionActionType::cases())->mapWithKeys(fn ($c) => [$c->value => $c->getLabel()])->all())
                                ->required(),
                            TextInput::make('value')->label(__('marketing::promotions.action.value'))->maxLength(255),
                        ])
                        ->itemLabel(fn (array $state): ?string => isset($state['type']) ? (string) $state['type'] : null)
                        ->collapsible()->collapsed()->defaultItems(0)->columnSpanFull(),
                ]),
            Grid::make(2)->schema([
                Toggle::make('is_stackable')->label(__('marketing::promotions.fields.is_stackable')),
                Toggle::make('stop_further_rules')->label(__('marketing::promotions.fields.stop_further_rules'))
                    ->helperText(__('marketing::promotions.hints.stop_further_rules')),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('priority')
            ->columns([
                TextColumn::make('code')->label(__('marketing::promotions.fields.code'))->searchable()->badge(),
                TextColumn::make('name')->label(__('marketing::promotions.fields.name'))->searchable(query: fn ($query, string $search) => $query->whereRaw('name::text ILIKE ?', ["%{$search}%"])),
                TextColumn::make('status')->label(__('marketing::promotions.fields.status'))->badge(),
                TextColumn::make('priority')->label(__('marketing::promotions.fields.priority'))->sortable(),
                TextColumn::make('conditions')->label(__('marketing::promotions.fields.conditions'))->state(fn (Promotion $r): string => (string) count(is_array($r->conditions) ? $r->conditions : [])),
                TextColumn::make('actions')->label(__('marketing::promotions.fields.actions'))->state(fn (Promotion $r): string => (string) count(is_array($r->actions) ? $r->actions : [])),
                IconColumn::make('is_stackable')->label(__('marketing::promotions.fields.is_stackable'))->boolean()->alignCenter(),
                IconColumn::make('stop_further_rules')->label(__('marketing::promotions.fields.stop_further_rules'))->boolean()->alignCenter(),
            ])
            ->recordActions([
                EditAction::make()->modalWidth('3xl'),
                DeleteAction::make(),
            ])
            ->emptyStateIcon(Heroicon::OutlinedTag)
            ->emptyStateHeading(__('marketing::promotions.empty.heading'))
            ->emptyStateDescription(__('marketing::promotions.empty.description'));
    }

    public static function getPages(): array
    {
        return ['index' => ManagePromotions::route('/')];
    }
}
