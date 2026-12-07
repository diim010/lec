<?php

declare(strict_types=1);

namespace Modules\Core\Filament;

use Filament\Support\Contracts\Collapsible;
use Filament\Support\Contracts\HasLabel;

/**
 * Top-level navigation groups, in order (docs/ux/admin-ia.md §2.1). Domains with many
 * screens live in Clusters inside these groups (Catalog, Customers & B2B, Marketing,
 * Warehouse & Procurement, Settings) to keep the menu short.
 * Groups have no icons on purpose: items carry icons, and Filament forbids both.
 */
enum NavigationGroup: string implements Collapsible, HasLabel
{
    case Sales = 'sales';
    case Commerce = 'commerce';
    case Erp = 'erp';
    case System = 'system';
    case KnowledgeBase = 'knowledge_base';

    public function getLabel(): string
    {
        return __('core::navigation.groups.'.$this->value);
    }

    public function isCollapsible(): bool
    {
        return true;
    }

    public function isCollapsed(): bool
    {
        return $this === self::System;
    }
}
