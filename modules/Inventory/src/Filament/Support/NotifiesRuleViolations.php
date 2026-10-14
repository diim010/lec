<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Support;

use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;

/**
 * Domain refusals (not enough stock, stock still on hand...) become a persistent danger notification and halt
 * the action instead of surfacing as a server error.
 */
final class NotifiesRuleViolations
{
    /**
     * @param  Closure(): void  $work
     */
    public static function run(Action $action, Closure $work): void
    {
        try {
            $work();
        } catch (DomainRuleViolation $e) {
            Notification::make()->danger()->persistent()->title(__('inventory::stock.notifications.refused'))->body($e->getMessage())->send();

            $action->halt();
        }
    }
}
