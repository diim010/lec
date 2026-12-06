<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Filament\Resources\Articles;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Filament\Clusters\MarketingCluster;
use Modules\Core\Filament\Components\TranslatableTabs;
use Modules\SocialPromotion\Application\Actions\UpsertArticleAction;
use Modules\SocialPromotion\Domain\Enums\ArticleStatus;
use Modules\SocialPromotion\Domain\Models\Article;
use Modules\SocialPromotion\Filament\Resources\Articles\Actions\ArticleWorkflowActions;
use Modules\SocialPromotion\Filament\Resources\Articles\Pages\ManageArticles;
use Modules\SocialPromotion\Filament\Support\NotifiesRuleViolations;
use Modules\SocialPromotion\Filament\Support\SocialLookups;
use UnitEnum;

final class ArticleResource extends Resource
{
    protected static ?string $model = Article::class;

    protected static ?string $cluster = MarketingCluster::class;

    protected static ?string $slug = 'social-articles';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = null;

    protected static ?int $navigationSort = 9;

    protected static ?string $recordTitleAttribute = 'slug';

    public static function getNavigationLabel(): string
    {
        return __('social::navigation.articles');
    }

    public static function getModelLabel(): string
    {
        return __('social::labels.article');
    }

    public static function getPluralModelLabel(): string
    {
        return __('social::labels.articles');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizeData(array $data): array
    {
        $data['related_product_ids'] = array_values(array_map(
            static fn (mixed $id): int => (int) $id,
            (array) ($data['related_product_ids'] ?? []),
        ));

        return $data;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('social::sections.identity'))->schema([
                Grid::make(['default' => 1, 'sm' => 3])->schema([
                    Select::make('locale')
                        ->label(__('social::fields.locale'))
                        ->options(SocialLookups::locales())
                        ->default(SocialLookups::defaultLocale())
                        ->required(),
                    TextInput::make('slug')
                        ->label(__('social::fields.slug'))
                        ->helperText(__('social::hints.slug_immutable'))
                        ->required()
                        ->maxLength(150)
                        ->alphaDash(),
                    TextInput::make('status')
                        ->label(__('social::fields.status'))
                        ->disabled()
                        ->dehydrated(false)
                        ->formatStateUsing(fn (mixed $state): string => self::statusLabel($state)),
                ]),
            ]),
            Section::make(__('social::sections.content'))->schema([
                TranslatableTabs::make('content_translations')
                    ->tracked(['title'])
                    ->fields(fn (string $locale, bool $isDefault): array => [
                        TextInput::make("title.{$locale}")
                            ->label(__('social::fields.title'))
                            ->required($isDefault)
                            ->maxLength(150)
                            ->rule('string'),
                        Textarea::make("excerpt.{$locale}")
                            ->label(__('social::fields.excerpt'))
                            ->rows(2)
                            ->maxLength(500),
                        MarkdownEditor::make("body.{$locale}")
                            ->label(__('social::fields.body'))
                            ->minHeight('18rem')
                            ->columnSpanFull(),
                    ]),
            ]),
            Section::make(__('social::sections.seo'))->schema([
                TranslatableTabs::make('seo_translations')
                    ->fields(fn (string $locale, bool $isDefault): array => [
                        TextInput::make("seo_title.{$locale}")
                            ->label(__('social::fields.seo_title'))
                            ->maxLength(150),
                        Textarea::make("seo_description.{$locale}")
                            ->label(__('social::fields.seo_description'))
                            ->rows(2)
                            ->maxLength(500),
                    ]),
                Grid::make(['default' => 1, 'sm' => 2])->schema([
                    TextInput::make('canonical_url')->label(__('social::fields.canonical_url'))->url()->maxLength(2048),
                    TextInput::make('cover_url')->label(__('social::fields.cover_url'))->url()->maxLength(2048),
                ]),
            ]),
            Section::make(__('social::sections.publishing'))->schema([
                Grid::make(['default' => 1, 'sm' => 2])->schema([
                    Select::make('content_format')
                        ->label(__('social::fields.content_format'))
                        ->options(SocialLookups::contentFormats())
                        ->default('markdown')
                        ->required(),
                    TagsInput::make('related_product_ids')
                        ->label(__('social::fields.related_product_ids'))
                        ->placeholder('123')
                        ->columnSpanFull(),
                    Toggle::make('is_featured')->label(__('social::fields.is_featured')),
                    Toggle::make('allow_comments')->label(__('social::fields.allow_comments')),
                    TextInput::make('reading_minutes')
                        ->label(__('social::fields.reading_minutes'))
                        ->numeric()
                        ->integer()
                        ->disabled()
                        ->dehydrated(false),
                    TextInput::make('version')
                        ->label(__('social::fields.version'))
                        ->numeric()
                        ->integer()
                        ->disabled()
                        ->dehydrated(false),
                    TextInput::make('published_at')
                        ->label(__('social::fields.published_at'))
                        ->disabled()
                        ->dehydrated(false),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('revisions'))
            ->defaultSort('published_at', 'desc')
            ->columns([
                TextColumn::make('title')
                    ->label(__('social::fields.title'))
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereRaw('title::text ILIKE ?', ["%{$search}%"])),
                TextColumn::make('slug')->label(__('social::fields.slug'))->searchable()->badge(),
                TextColumn::make('locale')->label(__('social::fields.locale'))->badge(),
                TextColumn::make('status')
                    ->label(__('social::fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (mixed $state): string => self::statusLabel($state))
                    ->color(fn (mixed $state): string => self::statusEnum($state)?->getColor() ?? 'gray'),
                TextColumn::make('reading_minutes')->label(__('social::fields.reading_minutes'))->numeric()->alignCenter()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('version')->label(__('social::fields.version'))->numeric()->alignCenter(),
                TextColumn::make('revisions_count')->label(__('social::fields.revisions'))->numeric()->alignCenter(),
                IconColumn::make('is_featured')->label(__('social::fields.is_featured'))->boolean()->alignCenter(),
                TextColumn::make('scheduled_at')->label(__('social::fields.scheduled_at'))->dateTime()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('published_at')->label(__('social::fields.published_at'))->dateTime()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('social::fields.status'))
                    ->options(SocialLookups::enumOptions(ArticleStatus::cases())),
                SelectFilter::make('locale')->label(__('social::fields.locale'))->options(SocialLookups::locales()),
                TernaryFilter::make('is_featured')->label(__('social::fields.is_featured')),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth('5xl')
                    ->mutateDataUsing(fn (array $data): array => self::normalizeData($data))
                    ->using(fn (?Article $record, array $data, Action $action): Model => NotifiesRuleViolations::run(
                        $action,
                        fn (): Model => app(UpsertArticleAction::class)->handle($record, $data, (int) auth()->id()),
                    )),
                ArticleWorkflowActions::submit(),
                ArticleWorkflowActions::approve(),
                ArticleWorkflowActions::schedule(),
                ArticleWorkflowActions::publish(),
                DeleteAction::make(),
            ])
            ->emptyStateIcon(Heroicon::OutlinedDocumentText)
            ->emptyStateHeading(__('social::empty.articles.heading'))
            ->emptyStateDescription(__('social::empty.articles.description'));
    }

    public static function getPages(): array
    {
        return ['index' => ManageArticles::route('/')];
    }

    private static function statusLabel(mixed $state): string
    {
        return self::statusEnum($state)?->getLabel() ?? (string) $state;
    }

    private static function statusEnum(mixed $state): ?ArticleStatus
    {
        return $state instanceof ArticleStatus ? $state : ArticleStatus::tryFrom((string) $state);
    }
}
