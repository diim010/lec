<?php

declare(strict_types=1);

namespace Modules\Customer\Filament\Resources\Customers\Actions;

use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Customer\Application\Actions\RestoreCustomer;
use Modules\Customer\Domain\Models\Customer;

/**
 * Restore actions that go through {@see RestoreCustomer}: an email collision with an active customer
 * becomes a notification instead of a database error.
 */
final class RestoreCustomerActions
{
    public static function single(): RestoreAction
    {
        return RestoreAction::make()
            ->using(function (Customer $record): bool {
                try {
                    RestoreCustomer::make()->handle($record);

                    return true;
                } catch (DomainRuleViolation $violation) {
                    Notification::make()->danger()->title($violation->getMessage())->send();

                    return false;
                }
            });
    }

    public static function bulk(): RestoreBulkAction
    {
        return RestoreBulkAction::make()
            ->using(function (Collection $records, RestoreBulkAction $action): void {
                /** @var Collection<int, Customer> $records */
                foreach ($records as $record) {
                    try {
                        RestoreCustomer::make()->handle($record);
                    } catch (DomainRuleViolation $violation) {
                        $action->reportBulkProcessingFailure('email_taken', $violation->getMessage());
                    }
                }
            });
    }
}
