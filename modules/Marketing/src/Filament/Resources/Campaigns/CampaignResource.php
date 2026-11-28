<?php

declare(strict_types=1);

namespace Modules\Marketing\Filament\Resources\Campaigns;

use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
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
use Modules\Marketing\Domain\Models\Campaign;
use Modules\Marketing\Filament\Resources\Campaigns\Pages\ManageCampaigns;
use UnitEnum;

final class CampaignResource extends Resource
{
    protected static ?string $model = Campaign::class;

    protected static ?string $cluster = MarketingCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|UnitEnum|null $navigationGroup = null;

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'code';

    public static function getModelLabel(): string
    {
        return __('marketing::campaigns.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('marketing::campaigns.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('marketing::campaigns.fields.name'))->schema([
                TextInput::make('code')->label(__('marketing::campaigns.fields.code'))
                    ->required()->maxLength(64)->alphaDash()->unique(ignoreRecord: true)->disabledOn('edit'),
                TranslatableTabs::make('name_translations')
                    ->fields(fn (string $locale, bool $isDefault) => [
                        TextInput::make("name.{$locale}")->label(__('marketing::campaigns.fields.name'))
                            ->required($isDefault)->maxLength(150)->rule('string'),
                    ])
                    ->tracked(['name']),
            ]),
            Grid::make(['default' => 1, 'sm' => 2])->schema([
                TextInput::make('channel')->label(__('marketing::campaigns.fields.channel'))->maxLength(32)->default('onsite'),
                Select::make('promotions')
                    ->label(__('marketing::campaigns.fields.promotions'))
                    ->relationship('promotions', 'code')->multiple()->searchable()->preload(),
                DatePicker::make('starts_at')->label(__('marketing::campaigns.fields.starts_at'))->native(false),
                DatePicker::make('ends_at')->label(__('marketing::campaigns.fields.ends_at'))->native(false),
                Toggle::make('is_active')->label(__('marketing::campaigns.fields.is_active'))->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->label(__('marketing::campaigns.fields.code'))->searchable()->badge(),
                TextColumn::make('name')->label(__('marketing::campaigns.fields.name'))->searchable(query: fn ($query, string $search) => $query->whereRaw('name::text ILIKE ?', ["%{$search}%"])),
                TextColumn::make('channel')->label(__('marketing::campaigns.fields.channel'))->badge(),
                TextColumn::make('starts_at')->label(__('marketing::campaigns.fields.starts_at'))->date()->placeholder('—'),
                TextColumn::make('ends_at')->label(__('marketing::campaigns.fields.ends_at'))->date()->placeholder('—'),
                IconColumn::make('is_active')->label(__('marketing::campaigns.fields.is_active'))->boolean()->alignCenter(),
            ])
            ->recordActions([
                EditAction::make()->modalWidth('2xl'),
                DeleteAction::make(),
            ])
            ->emptyStateIcon(Heroicon::OutlinedMegaphone)
            ->emptyStateHeading(__('marketing::campaigns.empty.heading'))
            ->emptyStateDescription(__('marketing::campaigns.empty.description'));
    }

    public static function getPages(): array
    {
        return ['index' => ManageCampaigns::route('/')];
    }
}
