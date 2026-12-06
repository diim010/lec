<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Filament\Resources\Audiences;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Filament\Clusters\MarketingCluster;
use Modules\Core\Filament\Components\TranslatableTabs;
use Modules\SocialPromotion\Application\Actions\UpsertAudienceAction;
use Modules\SocialPromotion\Domain\Models\Audience;
use Modules\SocialPromotion\Filament\Resources\Audiences\Pages\ManageAudiences;
use Modules\SocialPromotion\Filament\Support\NotifiesRuleViolations;
use Modules\SocialPromotion\Filament\Support\SocialLookups;
use UnitEnum;

final class AudienceResource extends Resource
{
    protected static ?string $model = Audience::class;

    protected static ?string $cluster = MarketingCluster::class;

    protected static ?string $slug = 'social-audiences';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = null;

    protected static ?int $navigationSort = 7;

    protected static ?string $recordTitleAttribute = 'code';

    public static function getNavigationLabel(): string
    {
        return __('social::navigation.audiences');
    }

    public static function getModelLabel(): string
    {
        return __('social::labels.audience');
    }

    public static function getPluralModelLabel(): string
    {
        return __('social::labels.audiences');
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
                        TextInput::make("description.{$locale}")
                            ->label(__('social::fields.description'))
                            ->maxLength(255)
                            ->rule('string'),
                    ])
                    ->tracked(['name']),
            ]),
            Section::make(__('social::sections.targeting'))
                ->description(__('social::hints.no_pii'))
                ->schema([
                    Grid::make(['default' => 1, 'sm' => 2])->schema([
                        Select::make('locale')
                            ->label(__('social::fields.locale'))
                            ->options(SocialLookups::locales())
                            ->default(SocialLookups::defaultLocale())
                            ->required(),
                        TextInput::make('estimated_size')
                            ->label(__('social::fields.estimated_size'))
                            ->helperText(__('social::hints.estimated_size'))
                            ->numeric()
                            ->integer()
                            ->disabled(),
                        Toggle::make('consent_required')
                            ->label(__('social::fields.consent_required'))
                            ->default(true),
                        Toggle::make('is_active')
                            ->label(__('social::fields.is_active'))
                            ->default(true),
                    ]),
                    TagsInput::make('segment_codes')
                        ->label(__('social::fields.segment_codes'))
                        ->helperText(__('social::hints.segment_codes'))
                        ->placeholder('vip')
                        ->columnSpanFull(),
                    Grid::make(2)->schema([
                        TagsInput::make('include_keywords')
                            ->label(__('social::fields.include_keywords'))
                            ->placeholder('gift'),
                        TagsInput::make('negative_keywords')
                            ->label(__('social::fields.negative_keywords'))
                            ->placeholder('used'),
                    ]),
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
                TextColumn::make('locale')->label(__('social::fields.locale'))->badge(),
                TextColumn::make('segment_codes')
                    ->label(__('social::fields.segment_codes'))
                    ->state(fn (Audience $record): string => implode(', ', array_map('strval', (array) $record->segment_codes)))
                    ->limit(40)
                    ->placeholder('—'),
                TextColumn::make('include_keywords')
                    ->label(__('social::fields.include_keywords'))
                    ->state(fn (Audience $record): string => implode(', ', array_map('strval', (array) $record->include_keywords)))
                    ->limit(40)
                    ->placeholder('—'),
                TextColumn::make('negative_keywords')
                    ->label(__('social::fields.negative_keywords'))
                    ->state(fn (Audience $record): string => implode(', ', array_map('strval', (array) $record->negative_keywords)))
                    ->limit(40)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('consent_required')->label(__('social::fields.consent_required'))->boolean()->alignCenter(),
                TextColumn::make('estimated_size')->label(__('social::fields.estimated_size'))->numeric()->sortable(),
                IconColumn::make('is_active')->label(__('social::fields.is_active'))->boolean()->alignCenter(),
            ])
            ->filters([
                TernaryFilter::make('consent_required')->label(__('social::fields.consent_required')),
                TernaryFilter::make('is_active')->label(__('social::fields.is_active')),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth('3xl')
                    ->using(fn (?Audience $record, array $data, Action $action): Model => NotifiesRuleViolations::run(
                        $action,
                        fn (): Model => app(UpsertAudienceAction::class)->handle($record, $data),
                    )),
                DeleteAction::make(),
            ])
            ->emptyStateIcon(Heroicon::OutlinedUserGroup)
            ->emptyStateHeading(__('social::empty.audiences.heading'))
            ->emptyStateDescription(__('social::empty.audiences.description'));
    }

    public static function getPages(): array
    {
        return ['index' => ManageAudiences::route('/')];
    }
}
