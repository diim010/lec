<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Services;

use Illuminate\Session\Store;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Modules\Identity\Application\PartnerPanels;
use Modules\Identity\Domain\Models\ImpersonationGrant;
use Modules\Identity\Domain\Models\User;
use Modules\Identity\Domain\Services\Authority;
use RuntimeException;

/**
 * Owns the full lifecycle of a support impersonation. The session pointer alone is never
 * trusted: every lookup is bound to both the current session id hash and the grant's expiry.
 */
final class ImpersonationSession
{
    public static bool $suppressLoginEvent = false;

    private const ID_KEY = 'identity.impersonation.id';

    private const ORIGINAL_USER_KEY = 'identity.impersonation.original_user_id';

    private const ORIGINAL_PANEL_KEY = 'identity.impersonation.original_panel_id';

    public static function make(): self
    {
        return app(self::class);
    }

    public function current(): ?ImpersonationGrant
    {
        $publicId = session(self::ID_KEY);

        if (! is_string($publicId) || $publicId === '') {
            return null;
        }

        $grant = ImpersonationGrant::findByPublicId($publicId);

        if ($grant === null || ! $grant->isActiveAt(now())) {
            return null;
        }

        if (! hash_equals($grant->session_id_hash, hash('sha256', session()->getId()))) {
            return null;
        }

        return $grant;
    }

    public function start(User $actor, User $target, string $panelId, string $sourcePanel): ImpersonationGrant
    {
        // Session state is checked before authorization so a second attempt always fails
        // with a specific error, regardless of which identity currently owns the session.
        if ($this->current() !== null) {
            throw new RuntimeException('already impersonating');
        }

        Gate::authorize('impersonate', $target);

        $targetPanel = PartnerPanels::normalizePanel($panelId);

        if ($targetPanel === null) {
            throw new InvalidArgumentException("Unknown partner panel [{$panelId}].");
        }

        // The panel belongs to the target's canonical partner role. Without this check a
        // mismatched grant would strand the session outside every panel it can access.
        $expectedPanel = PartnerPanels::panelFor($target);

        if ($expectedPanel === null || $expectedPanel !== $targetPanel) {
            throw new InvalidArgumentException("Target [{$target->public_id}] does not belong to panel [{$panelId}].");
        }

        $originalUserId = $actor->getKey();
        $originalPanelId = $sourcePanel;

        /** @var Store $requestSession */
        $requestSession = app('session.store');
        $requestSession->invalidate();

        self::$suppressLoginEvent = true;

        try {
            Auth::guard('web')->login($target);
        } finally {
            self::$suppressLoginEvent = false;
        }

        $sessionHash = hash('sha256', $requestSession->getId());
        $startedAt = now();
        $ttlMinutes = (int) config('identity.impersonation.ttl_minutes', 30);

        $grant = ImpersonationGrant::create([
            'actor_id' => $originalUserId,
            'target_id' => $target->getKey(),
            'source_panel' => $originalPanelId,
            'target_panel' => $targetPanel,
            'guard' => 'web',
            'session_id_hash' => $sessionHash,
            'started_at' => $startedAt,
            'expires_at' => $startedAt->copy()->addMinutes($ttlMinutes),
            'ip' => request()->ip(),
            'user_agent' => (string) request()->userAgent(),
        ]);

        session([
            self::ID_KEY => $grant->public_id,
            self::ORIGINAL_USER_KEY => $originalUserId,
            self::ORIGINAL_PANEL_KEY => $originalPanelId,
        ]);

        activity('identity')
            ->performedOn($target)
            ->causedBy($actor)
            ->event('impersonation.started')
            ->withProperties([
                'grant' => $grant->public_id,
                'actor_id' => $originalUserId,
                'target_id' => $target->getKey(),
                'source_panel' => $originalPanelId,
                'target_panel' => $targetPanel,
                'expires_at' => $grant->expires_at?->toIso8601String(),
            ])
            ->log('Impersonation started');

        return $grant;
    }

    public function end(): User
    {
        return $this->restoreActor($this->requireGrant(), 'manual');
    }

    /**
     * An expired grant must never log the original super-admin back into the same browser
     * session: a stolen partner session could otherwise be replayed after the TTL to gain
     * full admin. Expiry always logs out and forces a fresh, password-authenticated login.
     */
    public function expire(ImpersonationGrant $grant): void
    {
        $this->terminate($grant, 'expired');
        app('session.store')->invalidate();
    }

    public function terminate(ImpersonationGrant $grant, string $reason): void
    {
        $actor = User::withTrashed()->find($grant->actor_id);

        $this->closeGrant($grant, $reason);
        $this->clearSessionKeys();
        Auth::guard('web')->logout();

        activity('identity')
            ->performedOn($grant->target ?? $grant)
            ->causedBy($actor)
            ->event('impersonation.ended')
            ->withProperties(['grant' => $grant->public_id, 'reason' => $reason])
            ->log('Impersonation ended');
    }

    public function logoutEnd(): void
    {
        $grant = $this->current();

        if ($grant === null) {
            return;
        }

        $actor = User::withTrashed()->find($grant->actor_id);

        $this->closeGrant($grant, 'logout');
        $this->clearSessionKeys();

        activity('identity')
            ->performedOn($grant->target ?? $grant)
            ->causedBy($actor)
            ->event('impersonation.ended')
            ->withProperties(['grant' => $grant->public_id, 'reason' => 'logout'])
            ->log('Impersonation ended');
    }

    private function requireGrant(): ImpersonationGrant
    {
        return $this->current() ?? throw new RuntimeException('no active impersonation');
    }

    /**
     * Restores the original super-admin session in a fresh, rotated session. The grant is
     * closed before logout so the Logout listener cannot close it a second time; login is
     * performed after rotation or invalidate() would flush the new auth key.
     */
    private function restoreActor(ImpersonationGrant $grant, string $reason): User
    {
        if ((string) Auth::id() !== (string) $grant->target_id) {
            $this->terminate($grant, 'context_mismatch');

            throw new RuntimeException('impersonation context mismatch');
        }

        $actor = User::withTrashed()->find($grant->actor_id);

        if (! $actor instanceof User
            || ! $actor->is_active
            || $actor->isSoftDeleted()
            || ! app(Authority::class)->isSuperAdmin($actor)
        ) {
            $this->closeGrant($grant, 'actor_unavailable');
            $this->clearSessionKeys();
            Auth::guard('web')->logout();

            throw new RuntimeException('actor unavailable');
        }

        $this->closeGrant($grant, $reason);
        Auth::guard('web')->logout();

        /** @var Store $requestSession */
        $requestSession = app('session.store');
        $requestSession->invalidate();

        self::$suppressLoginEvent = true;

        try {
            Auth::guard('web')->login($actor);
        } finally {
            self::$suppressLoginEvent = false;
        }

        $this->clearSessionKeys();

        activity('identity')
            ->performedOn($actor)
            ->causedBy($actor)
            ->event('impersonation.ended')
            ->withProperties([
                'grant' => $grant->public_id,
                'reason' => $reason,
                'actor_id' => $actor->getKey(),
                'target_id' => $grant->target_id,
            ])
            ->log('Impersonation ended');

        return $actor;
    }

    private function closeGrant(ImpersonationGrant $grant, string $reason): void
    {
        if ($grant->ended_at !== null) {
            return;
        }

        $grant->forceFill(['ended_at' => now(), 'end_reason' => $reason])->save();
    }

    public function forgetPointer(): void
    {
        $this->clearSessionKeys();
    }

    private function clearSessionKeys(): void
    {
        session()->forget([
            self::ID_KEY,
            self::ORIGINAL_USER_KEY,
            self::ORIGINAL_PANEL_KEY,
        ]);
    }
}
