<?php

declare(strict_types=1);

namespace Modules\Identity\Providers;

use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Modules\Core\Authorization\Permissions;
use Modules\Core\Modules\ModuleServiceProvider;
use Modules\Identity\Console\SyncPermissionsCommand;
use Modules\Identity\Domain\Models\User;
use Modules\Identity\Domain\Policies\ActivityPolicy;
use Modules\Identity\Domain\Policies\RolePolicy;
use Modules\Identity\Domain\Policies\TokenPolicy;
use Modules\Identity\Domain\Policies\UserPolicy;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

final class IdentityServiceProvider extends ModuleServiceProvider
{
    public function moduleName(): string
    {
        return 'Identity';
    }

    public function permissions(): array
    {
        return [
            ...Permissions::crud('identity.users'),
            ...Permissions::crud('identity.roles'),
            ...Permissions::crud('identity.tokens'),
            'identity.activity.view',
        ];
    }

    protected function bootModule(): void
    {
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(Activity::class, ActivityPolicy::class);
        Gate::policy(PersonalAccessToken::class, TokenPolicy::class);

        // Tokens of inactive or deleted users stop working immediately (no Gate::before
        // super-admin bypass either: ResourcePolicy handles super-admin explicitly so
        // safety rules such as "no self-delete" cannot be skipped).
        Sanctum::authenticateAccessTokensUsing(function (PersonalAccessToken $token, bool $isValid): bool {
            $user = $token->tokenable;

            return $isValid && $user instanceof User && $user->is_active && ! $user->trashed();
        });

        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });

        if ($this->app->runningInConsole()) {
            $this->commands([SyncPermissionsCommand::class]);
        }
    }
}
