<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Filament\Resources\ReachSnapshots;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Modules\Core\Filament\Clusters\MarketingCluster;
use Modules\SocialPromotion\Application\Actions\IngestReachSnapshotAction;
use Modules\SocialPromotion\Domain\Models\Article;
use Modules\SocialPromotion\Domain\Models\Campaign;
use Modules\SocialPromotion\Domain\Models\Channel;
use Modules\SocialPromotion\Domain\Models\Keyword;
use Modules\SocialPromotion\Domain\Models\Post;
use Modules\SocialPromotion\Domain\Models\ReachSnapshot;
use Modules\SocialPromotion\Filament\Resources\ReachSnapshots\Pages\ManageReachSnapshots;
use Modules\SocialPromotion\Filament\Support\NotifiesRuleViolations;
use Modules\SocialPromotion\Filament\Support\SocialLookups;
use UnitEnum;

final class ReachSnapshotResource extends Resource
{
    protected static ?string $model = ReachSnapshot::class;

    protected static ?string $cluster = MarketingCluster::class;

    protected static ?string $slug = 'social-reach-snapshots';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = null;

    protected static ?int $navigationSort = 11;

    public static function getNavigationLabel(): string
    {
        return __('social::navigation.snapshots');
    }

    public static function getModelLabel(): string
    {
        return __('social::labels.snapshot');
    }

    public static function getPluralModelLabel(): string
    {
        return __('social::labels.snapshots');
    }

    /**
     * @return array<int, string>
     */
    public static function scopeOptions(string $scopeType): array
    {
        return match ($scopeType) {
            'channel' => Channel::query()->orderBy('code')->pluck('code', 'id')->all(),
            'campaign' => Campaign::query()->orderBy('code')->pluck('code', 'id')->all(),
            'post' => Post::query()->orderBy('slug')->pluck('slug', 'id')->all(),
            'article' => Article::query()->orderBy('slug')->pluck('slug', 'id')->all(),
            'keyword' => Keyword::query()->orderBy('phrase')->pluck('phrase', 'id')->all(),
            default => [],
        };
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('social::sections.metrics'))
                ->description(__('social::hints.no_pii'))
                ->schema([
                    Grid::make(['default' => 1, 'sm' => 2])->schema([
                        Select::make('scope_type')
                            ->label(__('social::fields.scope_type'))
                            ->options(SocialLookups::scopeTypes())
                            ->default('channel')
                            ->live()
                            ->required(),
                        Select::make('scope_id')
                            ->label(__('social::fields.scope_id'))
                            ->options(fn (Get $get): array => self::scopeOptions((string) $get('scope_type')))
                            ->searchable()
                            ->required(),
                        DatePicker::make('date')
                            ->label(__('social::fields.date'))
                            ->native(false)
                            ->maxDate(now())
                            ->default(today())
                            ->required(),
                        TextInput::make('source')
                            ->label(__('social::fields.source'))
                            ->default('manual')
                            ->maxLength(64),
                        TextInput::make('source_ref')
                            ->label(__('social::fields.source_ref'))
                            ->maxLength(128),
                    ]),
                    Grid::make(['default' => 2, 'sm' => 4])->schema([
                        TextInput::make('reach')->label(__('social::fields.reach'))->numeric()->integer()->minValue(0),
                        TextInput::make('impressions')->label(__('social::fields.impressions'))->numeric()->integer()->minValue(0),
                        TextInput::make('clicks')->label(__('social::fields.clicks'))->numeric()->integer()->minValue(0)->default(0),
                        TextInput::make('engagements')->label(__('social::fields.engagements'))->numeric()->integer()->minValue(0),
                    ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('date', 'desc')
            ->columns([
                TextColumn::make('scope_type')->label(__('social::fields.scope_type'))->badge()->sortable(),
                TextColumn::make('scope_id')->label(__('social::fields.scope_id'))->numeric()->sortable(),
                TextColumn::make('date')->label(__('social::fields.date'))->date()->sortable(),
                TextColumn::make('reach')->label(__('social::fields.reach'))->numeric()->sortable()->placeholder(__('social::insights.not_measured')),
                TextColumn::make('impressions')->label(__('social::fields.impressions'))->numeric()->sortable()->placeholder(__('social::insights.not_measured')),
                TextColumn::make('clicks')->label(__('social::fields.clicks'))->numeric()->sortable(),
                TextColumn::make('engagements')->label(__('social::fields.engagements'))->numeric()->sortable()->placeholder(__('social::insights.not_measured')),
                TextColumn::make('source')->label(__('social::fields.source'))->badge(),
                TextColumn::make('source_ref')->label(__('social::fields.source_ref'))->limit(40)->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('scope_type')->label(__('social::fields.scope_type'))->options(SocialLookups::scopeTypes()),
            ])
            ->recordActions([
                DeleteAction::make(),
            ])
            ->emptyStateIcon(Heroicon::OutlinedChartBar)
            ->emptyStateHeading(__('social::empty.snapshots.heading'))
            ->emptyStateDescription(__('social::empty.snapshots.description'));
    }

    public static function getPages(): array
    {
        return ['index' => ManageReachSnapshots::route('/')];
    }

    public static function importAction(): Action
    {
        return CreateAction::make('import')
            ->label(__('social::actions.import'))
            ->modalWidth('2xl')
            ->authorize(fn (): bool => Gate::allows('import', ReachSnapshot::class))
            ->using(fn (array $data, Action $action): Model => NotifiesRuleViolations::run(
                $action,
                fn (): Model => app(IngestReachSnapshotAction::class)->handle($data),
            ));
    }
}
