<?php

declare(strict_types=1);

namespace Modules\Customer\Filament\Resources\Customers\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Modules\Customer\Application\Actions\AnonymizeCustomer;
use Modules\Customer\Domain\Models\Customer;

/**
 * "Anonymize (GDPR)" header action. Irreversible, so the operator has to retype the customer's email.
 */
final class AnonymizeCustomerAction
{
    public static function make(?string $redirectTo = null): Action
    {
        return Action::make('anonymize')
            ->label(__('customer::customers.actions.anonymize'))
            ->icon(Heroicon::OutlinedShieldExclamation)
            ->color('danger')
            ->authorize('anonymize')
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedExclamationTriangle)
            ->modalHeading(fn (Customer $record): string => __('customer::customers.anonymize.modal_heading', ['name' => $record->full_name]))
            ->modalDescription(__('customer::customers.anonymize.modal_description'))
            ->modalSubmitActionLabel(__('customer::customers.anonymize.submit'))
            ->schema(fn (Customer $record): array => [
                TextInput::make('confirmation')
                    ->label(__('customer::customers.anonymize.confirm_label', ['email' => $record->email]))
                    ->required()
                    ->in([$record->email])
                    ->validationMessages(['in' => __('customer::customers.anonymize.confirm_mismatch')]),
            ])
            ->action(function (Customer $record) use ($redirectTo): mixed {
                AnonymizeCustomer::make()->handle($record);

                Notification::make()->success()->title(__('customer::customers.notifications.anonymized'))->send();

                return $redirectTo ? redirect($redirectTo) : null;
            });
    }
}
