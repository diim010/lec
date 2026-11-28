<?php

declare(strict_types=1);

namespace Modules\Identity\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Authorization\Roles;
use Modules\Core\Filament\NavigationGroup;
use Modules\Identity\Application\PartnerPanels as PartnerPanelRegistry;
use Modules\Identity\Application\Services\ImpersonationSession;
use Modules\Identity\Domain\Enums\PartnerType;
use Modules\Identity\Domain\Models\User;
use UnitEnum;

final class PartnerPanels extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::System;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleGroup;

    protected static ?int $navigationSort = 0;

    protected static ?string $slug = 'partner-panels';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRole(Roles::SUPER_ADMIN) === true
            && ImpersonationSession::make()->current() === null;
    }

    public static function getNavigationLabel(): string
    {
        return __('identity::panels.nav_label');
    }

    public function getTitle(): string
    {
        return __('identity::panels.title');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => User::query()->with('roles'))
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->whereHas('roles', fn (Builder $query): Builder => $query->whereIn('name', array_column(PartnerPanelRegistry::definitions(), 'role')))
                ->where('is_active', true)
                ->whereNull('deleted_at'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('partner_type')
                    ->label(__('identity::panels.fields.type'))
                    ->state(fn (User $record): ?string => PartnerPanelRegistry::typeFor($record)?->getLabel())
                    ->badge()
                    ->color(fn (User $record) => PartnerPanelRegistry::typeFor($record)?->getColor())
                    ->icon(fn (User $record) => PartnerPanelRegistry::typeFor($record)?->getIcon()),
                TextColumn::make('name')
                    ->label(__('identity::panels.fields.name'))
                    ->description(fn (User $record): string => $record->email)
                    ->searchable(['name', 'email'])
                    ->sortable(),
                TextColumn::make('panel')
                    ->label(__('identity::panels.fields.panel'))
                    ->state(fn (User $record) => parse_url(PartnerPanelRegistry::url(PartnerPanelRegistry::panelFor($record) ?? 'dealer'), PHP_URL_HOST))
                    ->copyable()
                    ->placeholder('—'),
                IconColumn::make('is_active')
                    ->label(__('identity::panels.fields.status'))
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('partner_type')
                    ->label(__('identity::panels.fields.type'))
                    ->options(collect(PartnerType::cases())->mapWithKeys(fn (PartnerType $type): array => [$type->value => $type->getLabel()])->all())
                    ->query(function (Builder $query, array $state): Builder {
                        $type = isset($state['value']) ? PartnerType::tryFrom((string) $state['value']) : null;

                        if ($type === null) {
                            return $query;
                        }

                        return $query->whereHas('roles', fn (Builder $query): Builder => $query->where('name', self::roleFor($type)));
                    }),
                TernaryFilter::make('is_active')
                    ->label(__('identity::panels.fields.status')),
            ])
            ->recordActions([
                Action::make('open_panel')
                    ->label(fn (User $record): string => __('identity::impersonation.open_panel', [
                        'panel' => (string) parse_url(PartnerPanelRegistry::url(PartnerPanelRegistry::panelFor($record) ?? 'dealer'), PHP_URL_HOST),
                    ]))
                    ->icon(Heroicon::OutlinedArrowRightOnRectangle)
                    ->color('primary')
                    ->authorize('impersonate')
                    ->requiresConfirmation()
                    ->modalHeading(fn (User $record): string => __('identity::impersonation.confirm_heading', ['name' => $record->name]))
                    ->modalDescription(fn (User $record): string => __('identity::impersonation.confirm_description', [
                        'name' => $record->name,
                        'role' => PartnerPanelRegistry::typeFor($record)?->getLabel() ?? '—',
                        'panel' => parse_url(PartnerPanelRegistry::url(PartnerPanelRegistry::panelFor($record) ?? 'dealer'), PHP_URL_HOST),
                        'minutes' => (int) config('identity.impersonation.ttl_minutes', 30),
                    ]))
                    ->action(function (User $record, Action $action): void {
                        $panel = PartnerPanelRegistry::panelFor($record);

                        if ($panel === null) {
                            Notification::make()->title(__('identity::impersonation.denied'))->danger()->send();

                            return;
                        }

                        /** @var User $actor */
                        $actor = auth()->user();
                        ImpersonationSession::make()->start($actor, $record, $panel, 'admin');

                        // A full page load is required: the session identity and cookie change.
                        $action->redirect(PartnerPanelRegistry::url($panel), navigate: false);
                    }),
            ])
            ->emptyStateIcon(Heroicon::OutlinedUsers)
            ->emptyStateHeading(__('identity::panels.empty.heading'))
            ->emptyStateDescription(__('identity::panels.empty.description'));
    }

    private static function roleFor(PartnerType $type): string
    {
        return match ($type) {
            PartnerType::Dealer => PartnerPanelRegistry::role('dealer'),
            PartnerType::Distributor => PartnerPanelRegistry::role('distributor'),
            PartnerType::SalesRep => PartnerPanelRegistry::role('seller'),
        };
    }
}
