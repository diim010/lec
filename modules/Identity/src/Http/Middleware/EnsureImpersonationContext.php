<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Modules\Identity\Application\PartnerPanels;
use Modules\Identity\Application\Services\ImpersonationSession;
use Modules\Identity\Domain\Models\ImpersonationGrant;
use Modules\Identity\Domain\Models\User;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps an impersonation session inside its partner panel. Any divergence between the
 * session pointer, the authenticated user, the grant hash and the requested path is treated
 * as tampering: the grant is terminated and the request is denied.
 */
final class EnsureImpersonationContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $publicId = $request->session()->get('identity.impersonation.id');

        if (! is_string($publicId) || $publicId === '' || $request->is('identity/impersonation/*')) {
            return $next($request);
        }

        $sessions = ImpersonationSession::make();
        $grant = ImpersonationGrant::findByPublicId($publicId);
        $causer = $this->resolveCauser($request, $grant);

        if ($grant === null) {
            // A stale pointer has no recoverable grant: clear it and log out so the
            // request cannot fall into a permanent 403 loop with no visible exit.
            $sessions->forgetPointer();
            Auth::guard('web')->logout();
            $this->deny(null, 'grant_missing', $causer);
        }

        $active = $sessions->current();

        if ($active === null) {
            if ($grant->ended_at === null && ! $grant->isActiveAt(now())) {
                if (! hash_equals($grant->session_id_hash, hash('sha256', $request->session()->getId()))) {
                    $sessions->terminate($grant, 'context_mismatch');
                    $this->deny($grant, 'expired_context_mismatch', $causer);
                }

                // Expiry logs out rather than restoring the actor; replaying a stolen
                // partner session must never silently promote it back to super-admin.
                $sessions->expire($grant);

                return redirect()->to(url('admin'))->with('error', __('identity::impersonation.expired'));
            }

            $sessions->terminate($grant, 'context_mismatch');
            $this->deny($grant, 'session_mismatch', $causer);
        }

        $target = User::withTrashed()->find($active->target_id);

        if (! hash_equals($active->session_id_hash, hash('sha256', $request->session()->getId()))
            || (string) Auth::id() !== (string) $active->target_id
            || $target === null
            || ! PartnerPanels::isEligible($target)
            || ! $this->isAllowedPath($request, $active->target_panel)
        ) {
            $sessions->terminate($active, 'context_mismatch');
            $this->deny($active, 'context_mismatch', $causer);
        }

        return $next($request);
    }

    /**
     * Attribution is captured before terminate()/logout(), otherwise the denial would be
     * logged against the impersonated partner instead of the super-admin who started it.
     */
    private function resolveCauser(Request $request, ?ImpersonationGrant $grant): ?User
    {
        if ($grant !== null) {
            $actor = User::withTrashed()->find($grant->actor_id);

            if ($actor instanceof User) {
                return $actor;
            }
        }

        $user = $request->user();

        return $user instanceof User ? $user : null;
    }

    private function isAllowedPath(Request $request, string $panelId): bool
    {
        try {
            $path = PartnerPanels::path($panelId);
        } catch (InvalidArgumentException) {
            return false;
        }

        return $request->is($path) || $request->is($path.'/*');
    }

    private function deny(?ImpersonationGrant $grant, string $reason, ?User $causer): never
    {
        $logger = activity('identity')
            ->causedBy($causer)
            ->event('impersonation.denied')
            ->withProperties(['reason' => $reason, 'grant' => $grant?->public_id]);

        if ($grant !== null) {
            $logger->performedOn($grant);
        }

        $logger->log('Impersonation denied');

        abort(403, __('identity::impersonation.denied'));
    }
}
