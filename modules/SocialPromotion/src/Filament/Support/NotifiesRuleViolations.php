<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Filament\Support;

use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use LogicException;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;

/**
 * Domain refusals (invalid workflow transitions, disallowed hosts, immutable
 * published slugs) become a danger notification and halt the Filament action
 * instead of surfacing as an unhandled server error.
 */
final class NotifiesRuleViolations
{
    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public static function run(Action $action, Closure $work): mixed
    {
        try {
            return $work();
        } catch (DomainRuleViolation $violation) {
            Notification::make()
                ->danger()
                ->persistent()
                ->title(__('social::notifications.refused'))
                ->body($violation->getMessage())
                ->send();

            $action->halt();

            throw new LogicException('Unreachable: the Filament action was halted.');
        }
    }
}
