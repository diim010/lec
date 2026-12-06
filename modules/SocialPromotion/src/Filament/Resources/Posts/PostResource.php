<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Filament\Resources\Posts;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Filament\Clusters\MarketingCluster;
use Modules\Core\Filament\Components\TranslatableTabs;
use Modules\SocialPromotion\Application\Actions\UpsertPostAction;
use Modules\SocialPromotion\Domain\Enums\PublicationStatus;
use Modules\SocialPromotion\Domain\Models\Audience;
use Modules\SocialPromotion\Domain\Models\Channel;
use Modules\SocialPromotion\Domain\Models\Keyword;
use Modules\SocialPromotion\Domain\Models\Post;
use Modules\SocialPromotion\Filament\Resources\Posts\Actions\PostWorkflowActions;
use Modules\SocialPromotion\Filament\Resources\Posts\Pages\ManagePosts;
use Modules\SocialPromotion\Filament\Support\NotifiesRuleViolations;
use Modules\SocialPromotion\Filament\Support\SocialLookups;
use UnitEnum;

final class PostResource extends Resource
{
    protected static ?string $model = Post::class;

    protected static ?string $cluster = MarketingCluster::class;

    protected static ?string $slug = 'social-posts';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaperAirplane;

    protected static string|UnitEnum|null $navigationGroup = null;

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'slug';

    public static function getNavigationLabel(): string
    {
        return __('social::navigation.posts');
    }

    public static function getModelLabel(): string
    {
        return __('social::labels.post');
    }

    public static function getPluralModelLabel(): string
    {
        return __('social::labels.posts');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizeData(array $data): array
    {
        $data['keyword_ids'] = array_values(array_filter(array_map('intval', (array) ($data['keyword_ids'] ?? []))));
        $data['media'] = array_values(array_filter(array_map('strval', (array) ($data['media'] ?? []))));

        if (! array_key_exists('audience_id', $data)) {
            $data['audience_id'] = null;
        }

        return $data;
    }

    /**
     * @return array<int, string>
     */
    public static function channelOptions(): array
    {
        return Channel::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get()
            ->mapWithKeys(static function (Channel $channel): array {
                $name = $channel->getTranslation('name', app()->getLocale(), false);

                return [$channel->id => is_string($name) && $name !== '' ? $name : $channel->code];
            })
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public static function audienceOptions(): array
    {
        return Audience::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get()
            ->mapWithKeys(static function (Audience $audience): array {
                $name = $audience->getTranslation('name', app()->getLocale(), false);

                return [$audience->id => is_string($name) && $name !== '' ? $name : $audience->code];
            })
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public static function keywordOptions(): array
    {
        return Keyword::query()
            ->where('is_active', true)
            ->orderBy('phrase')
            ->pluck('phrase', 'id')
            ->map(static fn (mixed $phrase): string => (string) $phrase)
            ->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('social::sections.identity'))->schema([
                Grid::make(['default' => 1, 'sm' => 3])->schema([
                    TextInput::make('slug')
                        ->label(__('social::fields.slug'))
                        ->required()
                        ->maxLength(150)
                        ->alphaDash(),
                    Select::make('channel_id')
                        ->label(__('social::fields.channel'))
                        ->options(self::channelOptions())
                        ->searchable()
                        ->required(),
                    TextInput::make('campaign_code')
                        ->label(__('social::fields.campaign_code'))
                        ->required()
                        ->maxLength(64),
                ]),
            ]),
            Section::make(__('social::sections.content'))->schema([
                TranslatableTabs::make('post_translations')
                    ->tracked(['title'])
                    ->fields(fn (string $locale, bool $isDefault): array => [
                        TextInput::make("title.{$locale}")
                            ->label(__('social::fields.title'))
                            ->required($isDefault)
                            ->maxLength(150)
                            ->rule('string'),
                        TextInput::make("caption.{$locale}")
                            ->label(__('social::fields.description'))
                            ->maxLength(500),
                    ]),
                TagsInput::make('media')
                    ->label(__('social::fields.media'))
                    ->placeholder('https://…')
                    ->columnSpanFull(),
            ]),
            Section::make(__('social::sections.targeting'))->schema([
                Grid::make(['default' => 1, 'sm' => 2])->schema([
                    Select::make('audience_id')
                        ->label(__('social::fields.audience'))
                        ->options(self::audienceOptions())
                        ->searchable()
                        ->placeholder('—'),
                    Select::make('keyword_ids')
                        ->label(__('social::fields.keywords'))
                        ->options(self::keywordOptions())
                        ->searchable()
                        ->multiple()
                        ->preload(),
                ]),
            ]),
            Section::make(__('social::sections.distribution'))->schema([
                TextInput::make('link_url')
                    ->label(__('social::fields.link_url'))
                    ->url()
                    ->maxLength(2048)
                    ->required(),
                Grid::make(['default' => 1, 'sm' => 3])->schema([
                    TextInput::make('utm_source')->label(__('social::fields.utm_source'))->maxLength(64),
                    TextInput::make('utm_medium')->label(__('social::fields.utm_medium'))->maxLength(64),
                    TextInput::make('utm_campaign')->label(__('social::fields.utm_campaign'))->maxLength(64),
                    TextInput::make('utm_term')->label(__('social::fields.utm_term'))->maxLength(64),
                    TextInput::make('utm_content')->label(__('social::fields.utm_content'))->maxLength(64),
                    TextInput::make('estimated_reach')
                        ->label(__('social::fields.estimated_reach'))
                        ->numeric()
                        ->integer()
                        ->disabled()
                        ->dehydrated(false),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['channel', 'audience']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('title')
                    ->label(__('social::fields.title'))
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereRaw('title::text ILIKE ?', ["%{$search}%"])),
                TextColumn::make('slug')->label(__('social::fields.slug'))->searchable()->badge(),
                TextColumn::make('channel.code')->label(__('social::fields.channel'))->badge()->sortable(),
                TextColumn::make('campaign_code')->label(__('social::fields.campaign_code'))->searchable(),
                TextColumn::make('status')
                    ->label(__('social::fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (mixed $state): string => self::statusEnum($state)?->getLabel() ?? (string) $state)
                    ->color(fn (mixed $state): string => self::statusEnum($state)?->getColor() ?? 'gray'),
                TextColumn::make('audience.code')->label(__('social::fields.audience'))->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('estimated_reach')->label(__('social::fields.estimated_reach'))->numeric()->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('actual_reach')->label(__('social::fields.actual_reach'))->numeric()->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('scheduled_at')->label(__('social::fields.scheduled_at'))->dateTime()->placeholder('—'),
                TextColumn::make('published_at')->label(__('social::fields.published_at'))->dateTime()->placeholder('—'),
                TextColumn::make('failure_reason')->label(__('social::fields.failure_reason'))->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('social::fields.status'))
                    ->options(SocialLookups::enumOptions(PublicationStatus::cases())),
                SelectFilter::make('channel_id')
                    ->label(__('social::fields.channel'))
                    ->options(self::channelOptions()),
                SelectFilter::make('audience_id')
                    ->label(__('social::fields.audience'))
                    ->options(self::audienceOptions()),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth('4xl')
                    ->mutateDataUsing(fn (array $data): array => self::normalizeData($data))
                    ->using(fn (?Post $record, array $data, Action $action): Model => NotifiesRuleViolations::run(
                        $action,
                        fn (): Model => app(UpsertPostAction::class)->handle($record, $data, (int) auth()->id()),
                    )),
                PostWorkflowActions::submit(),
                PostWorkflowActions::approve(),
                PostWorkflowActions::schedule(),
                PostWorkflowActions::publish(),
                DeleteAction::make(),
            ])
            ->emptyStateIcon(Heroicon::OutlinedPaperAirplane)
            ->emptyStateHeading(__('social::empty.posts.heading'))
            ->emptyStateDescription(__('social::empty.posts.description'));
    }

    public static function getPages(): array
    {
        return ['index' => ManagePosts::route('/')];
    }

    private static function statusEnum(mixed $state): ?PublicationStatus
    {
        return $state instanceof PublicationStatus ? $state : PublicationStatus::tryFrom((string) $state);
    }
}
