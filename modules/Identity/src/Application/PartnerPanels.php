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
    /** @var array<string, array{role: string, path: string}> */
    public const DEFINITIONS = [
        'dealer' => ['role' => 'dealer', 'path' => 'dealer'],
        'distributor' => ['role' => 'distributor', 'path' => 'distributor'],
        'seller' => ['role' => 'sales-rep', 'path' => 'seller'],
    ];

    /**
     * @return array<string, array{role: string, path: string}>
     */
    public static function definitions(): array
    {
        return self::DEFINITIONS;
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
            self::DEFINITIONS,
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
        return url(self::DEFINITIONS[$panelId]['path'] ?? throw new InvalidArgumentException("Unknown partner panel [{$panelId}]."));
    }

    public static function path(string $panelId): string
    {
        return self::DEFINITIONS[$panelId]['path'] ?? throw new InvalidArgumentException("Unknown partner panel [{$panelId}].");
    }

    public static function role(string $panelId): string
    {
        return self::DEFINITIONS[$panelId]['role'] ?? throw new InvalidArgumentException("Unknown partner panel [{$panelId}].");
    }

    public static function normalizePanel(?string $panelId): ?string
    {
        if ($panelId === null) {
            return null;
        }

        $normalized = strtolower(trim($panelId));

        if ($normalized === 'sales-rep') {
            return 'seller';
        }

        foreach (array_keys(self::DEFINITIONS) as $id) {
            if ($normalized === strtolower($id)) {
                return $id;
            }
        }

        return null;
    }
}
