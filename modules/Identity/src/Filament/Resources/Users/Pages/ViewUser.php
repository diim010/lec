<?php

declare(strict_types=1);

namespace Modules\Identity\Filament\Resources\Users\Pages;

use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Modules\Identity\Application\PartnerPanels;
use Modules\Identity\Application\Services\ImpersonationSession;
use Modules\Identity\Domain\Models\User;
use Modules\Identity\Filament\Resources\Users\UserResource;

final class ViewUser extends ViewRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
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
        ];
    }
}
