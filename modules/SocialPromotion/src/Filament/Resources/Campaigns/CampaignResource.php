<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Filament\Resources\Campaigns;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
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
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Filament\Clusters\MarketingCluster;
use Modules\Core\Filament\Components\TranslatableTabs;
use Modules\SocialPromotion\Application\Actions\UpsertCampaignAction;
use Modules\SocialPromotion\Domain\Enums\CampaignGoal;
use Modules\SocialPromotion\Domain\Models\Campaign;
use Modules\SocialPromotion\Filament\Resources\Campaigns\Pages\ManageCampaigns;
use Modules\SocialPromotion\Filament\Support\NotifiesRuleViolations;
use Modules\SocialPromotion\Filament\Support\SocialLookups;
use UnitEnum;

final class CampaignResource extends Resource
{
    protected static ?string $model = Campaign::class;

    protected static ?string $cluster = MarketingCluster::class;

    protected static ?string $slug = 'social-campaigns';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|UnitEnum|null $navigationGroup = null;

    protected static ?int $navigationSort = 6;

    protected static ?string $recordTitleAttribute = 'code';

    public static function getNavigationLabel(): string
    {
        return __('social::navigation.campaigns');
    }

    public static function getModelLabel(): string
    {
        return __('social::labels.campaign');
    }

    public static function getPluralModelLabel(): string
    {
        return __('social::labels.campaigns');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('social::sections.identity'))->schema([
                TextInput::make('code')
                    ->label(__('social::fields.code'))
                    ->required()
                    ->maxLength(64)
                    ->alphaDash()
                    ->unique(ignoreRecord: true)
                    ->disabledOn('edit'),
                TranslatableTabs::make('name_translations')
                    ->fields(fn (string $locale, bool $isDefault): array => [
                        TextInput::make("name.{$locale}")
                            ->label(__('social::fields.name'))
                            ->required($isDefault)
                            ->maxLength(150)
                            ->rule('string'),
                    ])
                    ->tracked(['name']),
            ]),
            Grid::make(['default' => 1, 'sm' => 2])->schema([
                Select::make('goal')
                    ->label(__('social::fields.goal'))
                    ->options(SocialLookups::goals())
                    ->default(CampaignGoal::Awareness->value)
                    ->required(),
                Toggle::make('is_active')
                    ->label(__('social::fields.is_active'))
                    ->default(true),
                DateTimePicker::make('starts_at')
                    ->label(__('social::fields.starts_at'))
                    ->native(false)
                    ->seconds(false),
                DateTimePicker::make('ends_at')
                    ->label(__('social::fields.ends_at'))
                    ->native(false)
                    ->seconds(false)
                    ->afterOrEqual('starts_at'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->label(__('social::fields.code'))->searchable()->badge(),
                TextColumn::make('name')->label(__('social::fields.name'))->searchable(query: fn ($query, string $search) => $query->whereRaw('name::text ILIKE ?', ["%{$search}%"])),
                TextColumn::make('goal')
                    ->label(__('social::fields.goal'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => CampaignGoal::tryFrom($state)?->getLabel() ?? $state),
                TextColumn::make('starts_at')->label(__('social::fields.starts_at'))->dateTime()->placeholder('—')->sortable(),
                TextColumn::make('ends_at')->label(__('social::fields.ends_at'))->dateTime()->placeholder('—')->sortable(),
                IconColumn::make('is_active')->label(__('social::fields.is_active'))->boolean()->alignCenter(),
            ])
            ->filters([
                SelectFilter::make('goal')->label(__('social::fields.goal'))->options(SocialLookups::goals()),
                TernaryFilter::make('is_active')->label(__('social::fields.is_active')),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth('2xl')
                    ->using(fn (?Campaign $record, array $data, Action $action): Model => NotifiesRuleViolations::run(
                        $action,
                        fn (): Model => app(UpsertCampaignAction::class)->handle($record, $data),
                    )),
                DeleteAction::make(),
            ])
            ->emptyStateIcon(Heroicon::OutlinedMegaphone)
            ->emptyStateHeading(__('social::empty.campaigns.heading'))
            ->emptyStateDescription(__('social::empty.campaigns.description'));
    }

    public static function getPages(): array
    {
        return ['index' => ManageCampaigns::route('/')];
    }
}
