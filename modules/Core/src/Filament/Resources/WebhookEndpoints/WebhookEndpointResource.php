<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Resources\WebhookEndpoints;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use Modules\Core\Filament\NavigationGroup;
use Modules\Core\Filament\Resources\WebhookEndpoints\Pages\CreateWebhookEndpoint;
use Modules\Core\Filament\Resources\WebhookEndpoints\Pages\EditWebhookEndpoint;
use Modules\Core\Filament\Resources\WebhookEndpoints\Pages\ListWebhookEndpoints;
use Modules\Core\Filament\Resources\WebhookEndpoints\RelationManagers\DeliveriesRelationManager;
use Modules\Core\Infrastructure\Outbox\EventCatalog;
use Modules\Core\Infrastructure\Webhooks\OutboundUrlGuard;
use Modules\Core\Infrastructure\Webhooks\PingWebhook;
use Modules\Core\Infrastructure\Webhooks\WebhookEndpoint;
use UnitEnum;

final class WebhookEndpointResource extends Resource
{
    protected static ?string $model = WebhookEndpoint::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLink;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::System;

    protected static ?int $navigationSort = 5;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('core::webhooks.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('core::webhooks.plural');
    }

    public static function getNavigationBadge(): ?string
    {
        $failing = WebhookEndpoint::query()->where('consecutive_failures', '>=', 3)->count();

        return $failing > 0 ? (string) $failing : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return __('core::webhooks.badge_tooltip');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make(__('core::webhooks.sections.endpoint'))
                ->columnSpan(['lg' => 2])
                ->schema([
                    TextInput::make('name')->label(__('core::webhooks.fields.name'))->required()->maxLength(150),
                    TextInput::make('url')->label('URL')->required()->url()->maxLength(2048)
                        ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                            if (is_string($value) && ($error = OutboundUrlGuard::check($value)) !== null) {
                                $fail($error);
                            }
                        }),
                    TextInput::make('secret')
                        ->label(__('core::webhooks.fields.secret'))
                        ->helperText(__('core::webhooks.hints.secret'))
                        ->password()->revealable()
                        ->default(fn (): string => 'whsec_'.Str::random(40))
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->dehydrated(fn (?string $state): bool => filled($state)),
                ]),
            Section::make(__('core::webhooks.sections.subscription'))
                ->columnSpan(['lg' => 1])
                ->schema([
                    Toggle::make('is_active')->label(__('core::webhooks.fields.is_active'))->default(true),
                    CheckboxList::make('events')
                        ->label(__('core::webhooks.fields.events'))
                        ->options(fn (): array => ['*' => __('core::webhooks.all_events')] + array_combine(
                            array_keys(app(EventCatalog::class)->webhookAliases()),
                            array_keys(app(EventCatalog::class)->webhookAliases()),
                        ))
                        ->default(['*'])
                        ->required()
                        ->bulkToggleable(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('core::webhooks.fields.name'))->description(fn (WebhookEndpoint $r): string => Str::limit($r->url, 60))->searchable(),
                TextColumn::make('events')->label(__('core::webhooks.fields.events'))->badge()->limitList(3)->expandableLimitedList(),
                IconColumn::make('is_active')->label(__('core::webhooks.fields.is_active'))->boolean()->alignCenter(),
                TextColumn::make('consecutive_failures')->label(__('core::webhooks.fields.failures'))->alignCenter()
                    ->badge()->color(fn (int $state): string => $state === 0 ? 'success' : ($state < 3 ? 'warning' : 'danger')),
                TextColumn::make('last_success_at')->label(__('core::webhooks.fields.last_success_at'))->since()->placeholder('—'),
            ])
            ->recordActions([
                Action::make('ping')
                    ->label(__('core::webhooks.actions.ping'))
                    ->icon(Heroicon::OutlinedPaperAirplane)
                    ->authorize('update')
                    ->action(function (WebhookEndpoint $record): void {
                        app(PingWebhook::class)->handle($record);
                        Notification::make()->title(__('core::webhooks.notifications.ping_queued'))->success()->send();
                    }),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->emptyStateHeading(__('core::webhooks.empty.heading'))
            ->emptyStateDescription(__('core::webhooks.empty.description'))
            ->emptyStateIcon(Heroicon::OutlinedLink);
    }

    public static function getRelations(): array
    {
        return [DeliveriesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWebhookEndpoints::route('/'),
            'create' => CreateWebhookEndpoint::route('/create'),
            'edit' => EditWebhookEndpoint::route('/{record}/edit'),
        ];
    }
}
