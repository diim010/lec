<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Clusters;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;
use Modules\Core\Filament\NavigationGroup;
use UnitEnum;

/**
 * Shared cluster: resources from several modules join it via `protected static ?string $cluster`.
 * Hidden automatically when the user cannot access any clustered resource.
 */
final class CustomersCluster extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Commerce;

    protected static ?int $navigationSort = 2;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Start;

    /**
     * An empty cluster (no enabled module contributes, or no permission) is not reachable by URL.
     */
    public static function canAccess(): bool
    {
        return parent::canAccess() && self::canAccessClusteredComponents();
    }

    public static function getNavigationLabel(): string
    {
        return __('core::navigation.clusters.customers');
    }

    public static function getClusterBreadcrumb(): string
    {
        return self::getNavigationLabel();
    }
}
