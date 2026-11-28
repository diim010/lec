<?php

declare(strict_types=1);

namespace Modules\Identity\Filament\Resources\Users\Tables;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Modules\Identity\Application\Actions\DeactivateUsers;
use Modules\Identity\Application\PartnerPanels;
use Modules\Identity\Application\Services\ImpersonationSession;
use Modules\Identity\Domain\Models\User;

final class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['roles.permissions', 'permissions']))
            ->defaultSort('name')
            ->persistFiltersInSession()
            ->persistSortInSession()
            ->persistSearchInSession()
            ->defaultPaginationPageOption(25)
            ->columns([
                TextColumn::make('name')
                    ->label(__('identity::users.fields.name'))
                    ->description(fn (User $record): string => $record->email)
                    ->searchable(['name', 'email'])
                    ->sortable(),
                TextColumn::make('roles.name')
                    ->label(__('identity::users.fields.roles'))
                    ->badge()
                    ->color('gray'),
                IconColumn::make('is_active')
                    ->label(__('identity::users.fields.is_active'))
                    ->boolean()
                    ->alignCenter(),
                TextColumn::make('last_login_at')
                    ->label(__('identity::users.fields.last_login_at'))
                    ->since()
                    ->dateTimeTooltip()
                    ->placeholder(__('identity::users.placeholders.never'))
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label(__('identity::users.fields.created_at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('roles')
                    ->label(__('identity::users.fields.roles'))
                    ->relationship('roles', 'name')
                    ->multiple()
                    ->preload(),
                TernaryFilter::make('is_active')->label(__('identity::users.fields.is_active')),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make([
                    Action::make('open_panel')
                        ->label(fn (User $record): string => __('identity::impersonation.open_panel', [
                            'panel' => (string) parse_url(PartnerPanels::url(PartnerPanels::panelFor($record) ?? 'dealer'), PHP_URL_HOST),
                        ]))
                        ->icon(Heroicon::OutlinedArrowRightOnRectangle)
                        ->color('primary')
                        ->authorize('impersonate')
                        ->visible(fn (User $record): bool => Gate::allows('impersonate', $record))
                        ->requiresConfirmation()
                        ->modalHeading(fn (User $record): string => __('identity::impersonation.confirm_heading', ['name' => $record->name]))
                        ->modalDescription(fn (User $record): string => __('identity::impersonation.confirm_description', [
                            'name' => $record->name,
                            'role' => PartnerPanels::typeFor($record)?->getLabel() ?? '—',
                            'panel' => parse_url(PartnerPanels::url(PartnerPanels::panelFor($record) ?? 'dealer'), PHP_URL_HOST),
                            'minutes' => (int) config('identity.impersonation.ttl_minutes', 30),
                        ]))
                        ->action(function (User $record, Action $action): void {
                            $panel = PartnerPanels::panelFor($record);

                            if ($panel === null) {
                                Notification::make()->title(__('identity::impersonation.denied'))->danger()->send();

                                return;
                            }

                            /** @var User $actor */
                            $actor = auth()->user();
                            ImpersonationSession::make()->start($actor, $record, $panel, 'admin');

                            $action->redirect(PartnerPanels::url($panel), navigate: false);
                        }),
                    EditAction::make(),
                    DeleteAction::make(),
                    RestoreAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('deactivate')
                        ->label(__('identity::users.actions.deactivate'))
                        ->icon('heroicon-o-no-symbol')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->authorize('deleteAny')
                        ->authorizeIndividualRecords('update')
                        ->action(function (Collection $records): void {
                            /** @var User $actor */
                            $actor = auth()->user();
                            $count = DeactivateUsers::make()->handle($actor, $records);
                            Notification::make()
                                ->title(__('identity::users.notifications.deactivated', ['count' => $count]))
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    RestoreBulkAction::make()->authorizeIndividualRecords('restore'),
                ]),
            ])
            ->emptyStateIcon(Heroicon::OutlinedUserPlus)
            ->emptyStateHeading(__('identity::users.empty.heading'))
            ->emptyStateDescription(__('identity::users.empty.description'))
            ->emptyStateActions([
                CreateAction::make(),
            ]);
    }
}
