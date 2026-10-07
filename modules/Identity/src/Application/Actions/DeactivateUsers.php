<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Action;
use Modules\Identity\Domain\Models\User;

/**
 * Deactivates users the actor is allowed to update (never themselves). Deactivation
 * revokes API tokens (User model hook). Returns the number of users deactivated.
 */
final class DeactivateUsers extends Action
{
    /**
     * @param  iterable<User>  $users
     */
    public function handle(User $actor, iterable $users): int
    {
        return DB::transaction(function () use ($actor, $users): int {
            $count = 0;

            foreach ($users as $user) {
                if ($user->is($actor) || ! $user->is_active || ! $actor->can('update', $user)) {
                    continue;
                }

                $user->update(['is_active' => false]);
                $count++;
            }

            return $count;
        });
    }
}
