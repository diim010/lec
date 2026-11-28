<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Identity\Application\PartnerPanels;
use Modules\Identity\Application\Services\ImpersonationSession;
use Modules\Identity\Domain\Models\User;
use Modules\Identity\Http\Requests\StartImpersonationRequest;
use RuntimeException;

final class ImpersonationController
{
    public function start(StartImpersonationRequest $request, ImpersonationSession $sessions): RedirectResponse
    {
        $actor = $request->user();

        abort_unless($actor instanceof User, 403);

        $target = User::findByPublicId($request->string('target')->toString());

        abort_if($target === null, 404);

        try {
            $grant = $sessions->start($actor, $target, $request->string('panel')->toString(), 'admin');
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([
                'panel' => __('identity::impersonation.invalid_target_panel'),
            ]);
        } catch (AuthorizationException $exception) {
            activity('identity')
                ->performedOn($target)
                ->causedBy($actor)
                ->event('impersonation.denied')
                ->withProperties(['reason' => 'authorization_failed', 'target' => $target->public_id])
                ->log('Impersonation denied');

            throw $exception;
        }

        return redirect()->to(PartnerPanels::url($grant->target_panel));
    }

    public function end(ImpersonationSession $sessions): RedirectResponse
    {
        try {
            $sessions->end();
        } catch (RuntimeException) {
            return redirect()->to(url('admin'))->with('error', __('identity::impersonation.denied'));
        }

        return redirect()->to(url('admin'));
    }
}
