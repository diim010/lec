<?php

declare(strict_types=1);

namespace Modules\Identity\Providers;

use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Modules\Core\Authorization\Permissions;
use Modules\Core\Modules\ModuleServiceProvider;
use Modules\Identity\Application\Services\ImpersonationSession;
use Modules\Identity\Console\SyncPermissionsCommand;
use Modules\Identity\Domain\Models\User;
use Modules\Identity\Domain\Policies\ActivityPolicy;
use Modules\Identity\Domain\Policies\RolePolicy;
use Modules\Identity\Domain\Policies\TokenPolicy;
use Modules\Identity\Domain\Policies\UserPolicy;
use Modules\Identity\Http\Controllers\ImpersonationController;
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

    public function register(): void
    {
        $this->mergeConfigFrom($this->manifest()->path('config/identity.php'), 'identity');

        // This must be registered before Spatie Permission's own Gate::before, which
        // otherwise grants permission-named abilities before our denial can run.
        Gate::before(function (?Authenticatable $user, string $ability): ?bool {
            if ($user === null || ImpersonationSession::make()->current() === null) {
                return null;
            }

            // Filament calls policies with short abilities (update/delete/...), while
            // direct Gate checks use the permission-style names. Deny both forms.
            $denied = str_starts_with($ability, 'identity.roles.')
                || str_starts_with($ability, 'identity.tokens.')
                || in_array($ability, [
                    'impersonate',
                    'identity.users.create',
                    'identity.users.delete',
                    'identity.users.restore',
                    'identity.users.update',
                    'create',
                    'replicate',
                    'update',
                    'reorder',
                    'delete',
                    'deleteAny',
                    'restore',
                    'restoreAny',
                    'forceDelete',
                    'forceDeleteAny',
                ], true);

            return $denied ? false : null;
        });
    }

    protected function bootModule(): void
    {
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(Activity::class, ActivityPolicy::class);
        Gate::policy(PersonalAccessToken::class, TokenPolicy::class);

        $this->loadViewsFrom($this->manifest()->path('resources/views'), 'identity');

        // Tokens of inactive or deleted users stop working immediately (no Gate::before
        // super-admin bypass either: ResourcePolicy handles super-admin explicitly so
        // safety rules such as "no self-delete" cannot be skipped).
        Sanctum::authenticateAccessTokensUsing(function (PersonalAccessToken $token, bool $isValid): bool {
            $user = $token->tokenable;

            return $isValid && $user instanceof User && $user->is_active && ! $user->trashed();
        });

        Event::listen(Login::class, function (Login $event): void {
            if (ImpersonationSession::$suppressLoginEvent || $event->guard !== 'web') {
                return;
            }

            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });

        Event::listen(Logout::class, function (Logout $event): void {
            if ($event->guard === 'web') {
                ImpersonationSession::make()->logoutEnd();
            }
        });

        if (! $this->app->routesAreCached()) {
            Route::post('identity/impersonation/start', [ImpersonationController::class, 'start'])
                ->middleware(['web', 'auth', 'throttle:6,1'])
                ->name('identity.impersonation.start');

            Route::post('identity/impersonation/end', [ImpersonationController::class, 'end'])
                ->middleware(['web', 'auth'])
                ->name('identity.impersonation.end');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([SyncPermissionsCommand::class]);
        }
    }
}
