<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Filament\Resources\Channels;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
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
use Illuminate\Support\Facades\Gate;
use Modules\Core\Filament\Clusters\MarketingCluster;
use Modules\Core\Filament\Components\TranslatableTabs;
use Modules\SocialPromotion\Application\Actions\KillSwitchAction;
use Modules\SocialPromotion\Application\Actions\UpsertChannelAction;
use Modules\SocialPromotion\Domain\Enums\ChannelPlatform;
use Modules\SocialPromotion\Domain\Models\Channel;
use Modules\SocialPromotion\Filament\Resources\Channels\Pages\ManageChannels;
use Modules\SocialPromotion\Filament\Support\NotifiesRuleViolations;
use Modules\SocialPromotion\Filament\Support\SocialLookups;
use UnitEnum;

final class ChannelResource extends Resource
{
    protected static ?string $model = Channel::class;

    protected static ?string $cluster = MarketingCluster::class;

    protected static ?string $slug = 'social-channels';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRadio;

    protected static string|UnitEnum|null $navigationGroup = null;

    protected static ?int $navigationSort = 5;

    protected static ?string $recordTitleAttribute = 'code';

    public static function getNavigationLabel(): string
    {
        return __('social::navigation.channels');
    }

    public static function getModelLabel(): string
    {
        return __('social::labels.channel');
    }

    public static function getPluralModelLabel(): string
    {
        return __('social::labels.channels');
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
                Select::make('platform')
                    ->label(__('social::fields.platform'))
                    ->options(SocialLookups::platforms())
                    ->default(ChannelPlatform::Website->value)
                    ->required(),
                Select::make('status')
                    ->label(__('social::fields.status'))
                    ->options(SocialLookups::channelStatuses())
                    ->default('draft')
                    ->required(),
                Select::make('locale')
                    ->label(__('social::fields.locale'))
                    ->options(SocialLookups::locales())
                    ->default(SocialLookups::defaultLocale())
                    ->required(),
                TextInput::make('timezone')
                    ->label(__('social::fields.timezone'))
                    ->default('UTC')
                    ->required()
                    ->maxLength(64),
                TextInput::make('reach_factor')
                    ->label(__('social::fields.reach_factor'))
                    ->helperText(__('social::hints.reach_factor'))
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(1000)
                    ->default(100)
                    ->required(),
                TextInput::make('base_url')
                    ->label(__('social::fields.base_url'))
                    ->url()
                    ->maxLength(2048)
                    ->helperText(__('social::hints.no_pii')),
                Toggle::make('is_active')
                    ->label(__('social::fields.is_active'))
                    ->default(true),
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
                TextColumn::make('platform')
                    ->label(__('social::fields.platform'))
                    ->badge()
                    ->formatStateUsing(fn (mixed $state): string => ChannelPlatform::tryFrom((string) $state)?->getLabel() ?? (string) $state)
                    ->color(fn (mixed $state): string => ChannelPlatform::tryFrom((string) $state)?->getColor() ?? 'gray'),
                TextColumn::make('status')
                    ->label(__('social::fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __('social::enums.channel_status.'.$state)),
                TextColumn::make('timezone')->label(__('social::fields.timezone'))->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('reach_factor')->label(__('social::fields.reach_factor'))->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('base_url')->label(__('social::fields.base_url'))->limit(40)->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_active')->label(__('social::fields.is_active'))->boolean()->alignCenter(),
            ])
            ->filters([
                SelectFilter::make('platform')->label(__('social::fields.platform'))->options(SocialLookups::platforms()),
                SelectFilter::make('status')->label(__('social::fields.status'))->options(SocialLookups::channelStatuses()),
                TernaryFilter::make('is_active')->label(__('social::fields.is_active')),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth('2xl')
                    ->using(fn (?Channel $record, array $data, Action $action): Model => NotifiesRuleViolations::run(
                        $action,
                        fn (): Channel => app(UpsertChannelAction::class)->handle($record, $data),
                    )),
                self::killSwitchAction(),
                DeleteAction::make(),
            ])
            ->emptyStateIcon(Heroicon::OutlinedRadio)
            ->emptyStateHeading(__('social::empty.channels.heading'))
            ->emptyStateDescription(__('social::empty.channels.description'));
    }

    public static function killSwitchAction(): Action
    {
        return Action::make('killSwitch')
            ->label(__('social::actions.kill_switch'))
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->authorize(fn (): bool => Gate::allows('killSwitch', Channel::class))
            ->requiresConfirmation()
            ->modalDescription(__('social::actions.kill_switch_description'))
            ->modalSubmitActionLabel(__('social::actions.kill_switch_confirm'))
            ->action(function (Action $action): void {
                NotifiesRuleViolations::run($action, static function (): void {
                    $result = app(KillSwitchAction::class)->handle();
                    Notification::make()
                        ->success()
                        ->title(__('social::notifications.killed', ['channels' => $result['channels'], 'posts' => $result['posts']]))
                        ->send();
                });
            });
    }

    public static function getPages(): array
    {
        return ['index' => ManageChannels::route('/')];
    }
}
