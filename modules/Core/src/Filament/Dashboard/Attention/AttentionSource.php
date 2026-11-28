<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Dashboard\Attention;

use Modules\Core\Filament\Dashboard\DashboardPeriod;

/**
 * A module's contribution to the "needs attention" feed. Register implementations through
 * ModuleServiceProvider::attentionSources(); the feed only reads sources the current user
 * may see, so a source can never leak another module's data.
 */
interface AttentionSource
{
    /**
     * Mirrors the module's "viewAny" gate: sources are the permission boundary of the feed.
     */
    public function canView(): bool;

    /**
     * @return iterable<AttentionItem>
     */
    public function items(DashboardPeriod $period): iterable;
}
