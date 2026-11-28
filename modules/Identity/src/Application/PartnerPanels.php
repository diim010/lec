<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use InvalidArgumentException;
use Modules\Identity\Domain\Enums\PartnerType;
use Modules\Identity\Domain\Models\User;
use Modules\Identity\Domain\Services\Authority;

/**
 * Canonical mapping between partner roles and their Filament panels. Panel ids never come
 * from user input without passing through normalizePanel() first.
 */
final class PartnerPanels
{
    /**
     * Config is the single source of truth for panel ids, roles and paths. This must stay
     * aligned with User::canAccessPanel() and the panel providers.
     *
     * @return array<string, array{role: string, path: string}>
     */
    public static function definitions(): array
    {
        /** @var array<string, array{role: string, path: string}> $panels */
        $panels = config('identity.impersonation.panels', []);

        return $panels;
    }

    /**
     * The single partner panel a user may be impersonated into. Users with no role, more
     * than one partner role, or any administrative role never resolve to a panel.
     */
    public static function panelFor(User $user): ?string
    {
        if (! $user->is_active || $user->isSoftDeleted() || app(Authority::class)->isSuperAdmin($user)) {
            return null;
        }

        $matching = array_filter(
            self::definitions(),
            static fn (array $definition): bool => $user->hasRole($definition['role']),
        );

        if (count($matching) !== 1) {
            return null;
        }

        $panelId = array_key_first($matching);

        return is_string($panelId) ? $panelId : null;
    }

    public static function typeFor(User $user): ?PartnerType
    {
        $panelId = self::panelFor($user);

        if ($panelId === null) {
            return null;
        }

        return PartnerType::tryFrom(self::role($panelId));
    }

    /**
     * Target eligibility mirrors the Domain-layer rule in Authority::canImpersonate(); the
     * duplicated check keeps this Application class free of any authority mutation path.
     */
    public static function isEligible(User $user): bool
    {
        return self::panelFor($user) !== null;
    }

    public static function url(string $panelId): string
    {
        return url(self::definitions()[$panelId]['path'] ?? throw new InvalidArgumentException("Unknown partner panel [{$panelId}]."));
    }

    public static function path(string $panelId): string
    {
        return self::definitions()[$panelId]['path'] ?? throw new InvalidArgumentException("Unknown partner panel [{$panelId}].");
    }

    public static function role(string $panelId): string
    {
        return self::definitions()[$panelId]['role'] ?? throw new InvalidArgumentException("Unknown partner panel [{$panelId}].");
    }

    /**
     * Non-throwing variant for display code: a panel removed from config while grants are
     * still active must not turn every partner page into a 500.
     */
    public static function tryRole(string $panelId): ?string
    {
        $role = self::definitions()[$panelId]['role'] ?? null;

        return is_string($role) ? $role : null;
    }

    public static function normalizePanel(?string $panelId): ?string
    {
        if ($panelId === null) {
            return null;
        }

        $normalized = strtolower(trim($panelId));

        foreach (self::definitions() as $id => $definition) {
            // Accept both the panel id and its configured role name (e.g. sales-rep → seller).
            if ($normalized === strtolower($id) || $normalized === strtolower((string) $definition['role'])) {
                return $id;
            }
        }

        return null;
    }
}
