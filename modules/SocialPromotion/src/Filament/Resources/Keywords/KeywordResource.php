<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Filament\Resources\Keywords;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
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
use Modules\SocialPromotion\Application\Actions\UpsertKeywordAction;
use Modules\SocialPromotion\Domain\Enums\KeywordIntent;
use Modules\SocialPromotion\Domain\Enums\KeywordMatchType;
use Modules\SocialPromotion\Domain\Models\Keyword;
use Modules\SocialPromotion\Filament\Resources\Keywords\Pages\ManageKeywords;
use Modules\SocialPromotion\Filament\Support\NotifiesRuleViolations;
use Modules\SocialPromotion\Filament\Support\SocialLookups;
use UnitEnum;

final class KeywordResource extends Resource
{
    protected static ?string $model = Keyword::class;

    protected static ?string $cluster = MarketingCluster::class;

    protected static ?string $slug = 'social-keywords';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = null;

    protected static ?int $navigationSort = 8;

    protected static ?string $recordTitleAttribute = 'phrase';

    public static function getNavigationLabel(): string
    {
        return __('social::navigation.keywords');
    }

    public static function getModelLabel(): string
    {
        return __('social::labels.keyword');
    }

    public static function getPluralModelLabel(): string
    {
        return __('social::labels.keywords');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('social::sections.identity'))->schema([
                TextInput::make('phrase')
                    ->label(__('social::fields.phrase'))
                    ->required()
                    ->maxLength(150)
                    ->rule('string'),
                TextInput::make('normalized')
                    ->label(__('social::fields.normalized'))
                    ->helperText(__('social::hints.normalized'))
                    ->maxLength(150)
                    ->disabled(),
            ]),
            Grid::make(['default' => 1, 'sm' => 2])->schema([
                Select::make('locale')
                    ->label(__('social::fields.locale'))
                    ->options(SocialLookups::locales())
                    ->default(SocialLookups::defaultLocale())
                    ->required(),
                Select::make('match_type')
                    ->label(__('social::fields.match_type'))
                    ->options(SocialLookups::enumOptions(KeywordMatchType::cases()))
                    ->default(KeywordMatchType::Broad->value)
                    ->required(),
                Select::make('intent')
                    ->label(__('social::fields.intent'))
                    ->options(SocialLookups::enumOptions(KeywordIntent::cases()))
                    ->default(KeywordIntent::Include->value)
                    ->required(),
                TextInput::make('topic')
                    ->label(__('social::fields.topic'))
                    ->maxLength(64),
                TextInput::make('weight')
                    ->label(__('social::fields.weight'))
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(1000)
                    ->default(100)
                    ->required(),
                Toggle::make('is_active')
                    ->label(__('social::fields.is_active'))
                    ->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('phrase')
            ->columns([
                TextColumn::make('phrase')->label(__('social::fields.phrase'))->searchable()->sortable(),
                TextColumn::make('normalized')->label(__('social::fields.normalized'))->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('locale')->label(__('social::fields.locale'))->badge(),
                TextColumn::make('match_type')->label(__('social::fields.match_type'))->badge(),
                TextColumn::make('intent')->label(__('social::fields.intent'))->badge(),
                TextColumn::make('topic')->label(__('social::fields.topic'))->searchable()->placeholder('—'),
                TextColumn::make('weight')->label(__('social::fields.weight'))->numeric()->sortable(),
                TextColumn::make('usage_count')->label(__('social::fields.usage_count'))->numeric()->sortable()->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_active')->label(__('social::fields.is_active'))->boolean()->alignCenter(),
            ])
            ->filters([
                SelectFilter::make('locale')->label(__('social::fields.locale'))->options(SocialLookups::locales()),
                SelectFilter::make('match_type')->label(__('social::fields.match_type'))->options(SocialLookups::enumOptions(KeywordMatchType::cases())),
                SelectFilter::make('intent')->label(__('social::fields.intent'))->options(SocialLookups::enumOptions(KeywordIntent::cases())),
                TernaryFilter::make('is_active')->label(__('social::fields.is_active')),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth('2xl')
                    ->using(fn (?Keyword $record, array $data, Action $action): Model => NotifiesRuleViolations::run(
                        $action,
                        fn (): Model => app(UpsertKeywordAction::class)->handle($record, $data),
                    )),
                DeleteAction::make(),
            ])
            ->emptyStateIcon(Heroicon::OutlinedTag)
            ->emptyStateHeading(__('social::empty.keywords.heading'))
            ->emptyStateDescription(__('social::empty.keywords.description'));
    }

    public static function getPages(): array
    {
        return ['index' => ManageKeywords::route('/')];
    }
}
