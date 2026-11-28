<?php

use Filament\Facades\Filament;
use Illuminate\Foundation\Configuration\Middleware as MiddlewareConfiguration;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Mechanisms\PersistentMiddleware\PersistentMiddleware;
use Modules\Identity\Application\Actions\SyncPermissions;
use Modules\Identity\Application\PartnerPanels;
use Modules\Identity\Application\Services\ImpersonationSession;
use Modules\Identity\Domain\Enums\PartnerType;
use Modules\Identity\Domain\Models\ImpersonationGrant;
use Modules\Identity\Domain\Models\User;
use Modules\Identity\Http\Middleware\EnsureImpersonationContext;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

beforeEach(fn () => Filament::setCurrentPanel('admin'));

/**
 * @param  array<string, mixed>  $attributes
 */
function makeImpersonationTarget(string $role, array $attributes = []): User
{
    SyncPermissions::make()->handle();

    return tap(User::factory()->create($attributes), fn (User $user) => $user->assignRole(Role::findByName($role, 'web')));
}

function impersonateOverHttp(TestCase $test, User $actor, User $target, string $panel = 'dealer'): void
{
    $test->actingAs($actor)->post(route('identity.impersonation.start'), [
        'target' => $target->public_id,
        'panel' => $panel,
    ])->assertRedirect(PartnerPanels::url($panel));

    // Laravel's test client does not carry response cookies automatically; a browser does.
    // Without this, the next request gets a new session id and correctly trips tamper checks.
    $test->withCookie(config('session.cookie'), session()->getId());
}

it('starts an audited impersonation and redirects to the partner panel', function () {
    $admin = $this->superAdmin();
    $dealer = makeImpersonationTarget('dealer');

    $this->actingAs($admin)
        ->post(route('identity.impersonation.start'), [
            'target' => $dealer->public_id,
            'panel' => 'dealer',
        ])
        ->assertRedirect(url('dealer'));

    $grant = ImpersonationGrant::firstOrFail();

    $started = Activity::query()->where('event', 'impersonation.started')->firstOrFail();

    expect($grant->actor_id)->toBe($admin->id)
        ->and($grant->target_id)->toBe($dealer->id)
        ->and($grant->target_panel)->toBe('dealer')
        ->and($grant->source_panel)->toBe('admin')
        ->and($grant->guard)->toBe('web')
        ->and($grant->ended_at)->toBeNull()
        ->and($grant->started_at->diffInMinutes($grant->expires_at))->toBe((float) config('identity.impersonation.ttl_minutes', 30))
        ->and((int) Auth::id())->toBe($dealer->id)
        ->and(session('identity.impersonation.id'))->toBe($grant->public_id)
        ->and($started->log_name)->toBe('identity')
        ->and($started->causer_id)->toBe($admin->id)
        ->and($started->subject_id)->toBe($dealer->id)
        ->and($started->properties->get('target_panel'))->toBe('dealer')
        ->and($started->properties->get('source_panel'))->toBe('admin');
});

it('rotates the session and refuses a grant pointer whose hash does not match the session', function () {
    $admin = $this->superAdmin();
    $dealer = makeImpersonationTarget('dealer');
    $oldSessionId = session()->getId();

    $this->actingAs($admin)->post(route('identity.impersonation.start'), [
        'target' => $dealer->public_id,
        'panel' => 'dealer',
    ])->assertRedirect(url('dealer'));

    $grant = ImpersonationGrant::firstOrFail();
    $newSessionId = session()->getId();

    expect($newSessionId)->not->toBe($oldSessionId)
        ->and($grant->session_id_hash)->toBe(hash('sha256', $newSessionId))
        ->and(ImpersonationSession::make()->current()?->public_id)->toBe($grant->public_id);

    $grant->forceFill(['session_id_hash' => hash('sha256', $oldSessionId)])->save();

    expect(ImpersonationSession::make()->current())->toBeNull();
});

it('forbids a non super-admin from starting an impersonation', function () {
    $manager = $this->userWithPermissions(['identity.users.view', 'identity.users.update']);
    $dealer = makeImpersonationTarget('dealer');

    $this->actingAs($manager)->post(route('identity.impersonation.start'), [
        'target' => $dealer->public_id,
        'panel' => 'dealer',
    ])->assertForbidden();

    $denial = Activity::query()->where('event', 'impersonation.denied')->firstOrFail();

    expect(ImpersonationGrant::query()->count())->toBe(0)
        ->and($denial->causer_id)->toBe($manager->id)
        ->and($denial->subject_id)->toBe($dealer->id);
});

it('requires authentication to start an impersonation', function () {
    $dealer = makeImpersonationTarget('dealer');

    $this->post(route('identity.impersonation.start'), [
        'target' => $dealer->public_id,
        'panel' => 'dealer',
    ])->assertRedirect(route('filament.admin.auth.login'));

    expect(ImpersonationGrant::query()->count())->toBe(0);
});

it('rejects a request without a target or panel', function () {
    $this->actingAs($this->superAdmin())
        ->post(route('identity.impersonation.start'), [])
        ->assertSessionHasErrors(['target', 'panel']);

    expect(ImpersonationGrant::query()->count())->toBe(0);
});

it('rejects a target that is not a valid ulid', function () {
    $this->actingAs($this->superAdmin())
        ->post(route('identity.impersonation.start'), [
            'target' => 'not-a-ulid',
            'panel' => 'dealer',
        ])
        ->assertSessionHasErrors(['target']);
});

it('refuses to impersonate ineligible targets', function (string $setup, string $role, int $status) {
    $admin = $this->superAdmin();

    $target = match ($setup) {
        'no-role' => User::factory()->create(),
        'two-roles' => tap(User::factory()->create(), fn (User $user) => $user->assignRole(['dealer', 'distributor'])),
        'inactive' => makeImpersonationTarget($role, ['is_active' => false]),
        'deleted' => tap(makeImpersonationTarget($role), fn (User $user) => $user->delete()),
        'super-admin' => $admin,
    };

    expect(Gate::forUser($admin)->allows('impersonate', $target))->toBeFalse()
        ->and(PartnerPanels::isEligible($target))->toBeFalse();

    $this->actingAs($admin)->post(route('identity.impersonation.start'), [
        'target' => $target->public_id,
        'panel' => $role,
    ])->assertStatus($status);

    expect(ImpersonationGrant::query()->count())->toBe(0);
})->with([
    'no partner role' => ['no-role', 'dealer', 403],
    'two partner roles' => ['two-roles', 'dealer', 403],
    'inactive partner' => ['inactive', 'dealer', 403],
    'deleted partner' => ['deleted', 'dealer', 404],
    'another super-admin' => ['super-admin', 'dealer', 403],
]);

it('derives eligible partner roles from the impersonation panel config', function () {
    config()->set('identity.impersonation.panels', [
        'dealer' => ['role' => 'dealer', 'path' => 'dealer'],
        'distributor' => ['role' => 'distributor', 'path' => 'distributor'],
        'seller' => ['role' => 'sales-rep', 'path' => 'seller'],
        'reseller' => ['role' => 'reseller', 'path' => 'reseller'],
    ]);

    SyncPermissions::make()->handle();
    $reseller = tap(User::factory()->create(), fn (User $user) => $user->assignRole('reseller'));

    expect(Gate::forUser($this->superAdmin())->allows('impersonate', $reseller))->toBeTrue()
        ->and(PartnerPanels::panelFor($reseller))->toBe('reseller')
        ->and(Role::findByName('reseller', 'web'))->not->toBeNull();
});

it('only accepts allow-listed panel identifiers', function () {
    $admin = $this->superAdmin();
    $dealer = makeImpersonationTarget('dealer');

    $this->actingAs($admin);

    expect(fn () => ImpersonationSession::make()->start($admin, $dealer, 'admin', 'admin'))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => ImpersonationSession::make()->start($admin, $dealer, '../../admin', 'admin'))
        ->toThrow(InvalidArgumentException::class);

    expect(ImpersonationGrant::query()->count())->toBe(0);
});

it('rejects malicious panel identifiers over HTTP', function (string $panel) {
    $admin = $this->superAdmin();
    $dealer = makeImpersonationTarget('dealer');

    $this->actingAs($admin)->post(route('identity.impersonation.start'), [
        'target' => $dealer->public_id,
        'panel' => $panel,
    ])->assertSessionHasErrors('panel');

    expect((int) Auth::id())->toBe($admin->id)
        ->and(ImpersonationGrant::query()->count())->toBe(0);
})->with(['admin', '../../admin', 'dealer/../../admin']);

it('refuses to start a second impersonation from the same session', function () {
    $admin = $this->superAdmin();
    $dealer = makeImpersonationTarget('dealer');
    $distributor = makeImpersonationTarget('distributor');

    impersonateOverHttp($this, $admin, $dealer);

    expect(fn () => ImpersonationSession::make()->start($admin, $distributor, 'distributor', 'admin'))
        ->toThrow(RuntimeException::class, 'already impersonating');

    expect(ImpersonationGrant::query()->count())->toBe(1);
});

it('restores the super-admin and closes the grant with an audit event on exit', function () {
    $admin = $this->superAdmin();
    $dealer = makeImpersonationTarget('dealer');

    impersonateOverHttp($this, $admin, $dealer);
    $grant = ImpersonationGrant::firstOrFail();

    $this->post(route('identity.impersonation.end'))->assertRedirect(url('admin'));

    $grant->refresh();

    expect((int) Auth::id())->toBe($admin->id)
        ->and($grant->end_reason)->toBe('manual')
        ->and($grant->ended_at)->not->toBeNull()
        ->and(session('identity.impersonation.id'))->toBeNull()
        ->and(Activity::query()->where('event', 'impersonation.ended')->count())->toBe(1);
});

it('expires an impersonation by logging out instead of restoring the super-admin', function () {
    $admin = $this->superAdmin();
    $dealer = makeImpersonationTarget('dealer');

    impersonateOverHttp($this, $admin, $dealer);
    $grant = ImpersonationGrant::firstOrFail();
    $grant->forceFill(['expires_at' => now()->subMinute()])->save();

    $this->get(url('dealer'))
        ->assertRedirect(url('admin'))
        ->assertSessionHas('error', __('identity::impersonation.expired'));

    $grant->refresh();

    $ended = Activity::query()->where('event', 'impersonation.ended')->firstOrFail();

    expect(Auth::check())->toBeFalse()
        ->and($grant->end_reason)->toBe('expired')
        ->and($grant->ended_at)->not->toBeNull()
        ->and(session('identity.impersonation.id'))->toBeNull()
        ->and($ended->causer_id)->toBe($admin->id)
        ->and($ended->properties->get('reason'))->toBe('expired');

    // A replayed partner session cannot ride an expiry into the admin panel.
    $this->get(url('admin'))->assertRedirect(route('filament.admin.auth.login'));
});

it('terminates the grant and denies access when an impersonation leaves its panel', function () {
    $admin = $this->superAdmin();
    $dealer = makeImpersonationTarget('dealer');

    impersonateOverHttp($this, $admin, $dealer);
    $grant = ImpersonationGrant::firstOrFail();

    $this->get(url('distributor'))->assertForbidden();

    $grant->refresh();

    $denial = Activity::query()->where('event', 'impersonation.denied')->firstOrFail();

    expect($grant->ended_at)->not->toBeNull()
        ->and($grant->end_reason)->toBe('context_mismatch')
        // Attribution must stay with the actor even though terminate() logged out.
        ->and($denial->causer_id)->toBe($admin->id);
});

it('denies privileged abilities for the duration of an impersonation', function (string $ability) {
    $admin = $this->superAdmin();
    $dealer = makeImpersonationTarget('dealer');

    impersonateOverHttp($this, $admin, $dealer);

    expect(Gate::forUser($dealer)->allows($ability, $dealer))->toBeFalse();
})->with([
    'impersonate' => ['impersonate'],
    'delete users' => ['identity.users.delete'],
    'update users' => ['identity.users.update'],
    'restore users' => ['identity.users.restore'],
    'manage roles' => ['identity.roles.viewAny'],
    'manage tokens' => ['identity.tokens.viewAny'],
]);

it('does not grant privileges that the target does not already have', function () {
    $admin = $this->superAdmin();
    $dealer = makeImpersonationTarget('dealer');

    impersonateOverHttp($this, $admin, $dealer);

    expect(Gate::forUser($dealer)->allows('identity.users.viewAny'))->toBeFalse()
        ->and(Gate::forUser($dealer)->allows('viewAny', User::class))->toBeFalse();
});

it('escapes the impersonated user name in the banner', function () {
    $admin = $this->superAdmin();
    $dealer = makeImpersonationTarget('dealer', ['name' => '<script>alert("xss")</script>']);

    impersonateOverHttp($this, $admin, $dealer);

    $this->followingRedirects()
        ->get(url('dealer'))
        ->assertOk()
        ->assertSee('&lt;script&gt;', false)
        ->assertDontSee('<script>alert("xss")</script>', false)
        ->assertSee('data-testid="impersonation-banner"', false);
});

it('closes an active grant on logout without restoring the actor', function () {
    $admin = $this->superAdmin();
    $dealer = makeImpersonationTarget('dealer');

    impersonateOverHttp($this, $admin, $dealer);
    $grant = ImpersonationGrant::firstOrFail();

    Auth::guard('web')->logout();

    expect($grant->fresh()->end_reason)->toBe('logout')
        ->and(session('identity.impersonation.id'))->toBeNull()
        ->and(Activity::query()->where('event', 'impersonation.ended')->count())->toBe(1);
});

it('binds the requested panel to the target partner role', function () {
    $admin = $this->superAdmin();
    $dealer = makeImpersonationTarget('dealer');

    $this->actingAs($admin);

    expect(fn () => ImpersonationSession::make()->start($admin, $dealer, 'seller', 'admin'))
        ->toThrow(InvalidArgumentException::class);

    $this->actingAs($admin)->post(route('identity.impersonation.start'), [
        'target' => $dealer->public_id,
        'panel' => 'seller',
    ])->assertSessionHasErrors('panel');

    expect(ImpersonationGrant::query()->count())->toBe(0)
        ->and((int) Auth::id())->toBe($admin->id);
});

it('registers the context check on panel pages and Livewire updates', function () {
    $panel = Filament::getPanel('dealer');

    expect($panel->getMiddleware())->toContain(EnsureImpersonationContext::class)
        ->and(app(PersistentMiddleware::class)->getPersistentMiddleware())
        ->toContain(EnsureImpersonationContext::class);
});

it('clears a stale pointer and logs out instead of looping on a 403', function () {
    $admin = $this->superAdmin();
    $dealer = makeImpersonationTarget('dealer');

    impersonateOverHttp($this, $admin, $dealer);
    ImpersonationGrant::query()->delete();

    $this->get(url('dealer'))->assertForbidden();

    expect(Auth::check())->toBeFalse()
        ->and(session('identity.impersonation.id'))->toBeNull()
        ->and(Activity::query()->where('event', 'impersonation.denied')->count())->toBeGreaterThan(0);
});

it('terminates an expired grant when the session hash no longer matches', function () {
    $admin = $this->superAdmin();
    $dealer = makeImpersonationTarget('dealer');

    impersonateOverHttp($this, $admin, $dealer);
    $grant = ImpersonationGrant::firstOrFail();
    $grant->forceFill([
        'expires_at' => now()->subMinute(),
        'session_id_hash' => hash('sha256', 'a-different-session'),
    ])->save();

    $this->get(url('dealer'))->assertForbidden();

    expect($grant->fresh()->end_reason)->toBe('context_mismatch')
        ->and(Activity::query()->where('event', 'impersonation.denied')->count())->toBeGreaterThan(0);
});

it('enters each configured partner panel directly without a password', function (string $role, string $panel, string $path) {
    $admin = $this->superAdmin();
    $target = makeImpersonationTarget($role);

    $this->actingAs($admin)->post(route('identity.impersonation.start'), [
        'target' => $target->public_id,
        'panel' => $panel,
    ])->assertRedirect(url($path));

    $this->withCookie(config('session.cookie'), session()->getId())
        ->followingRedirects()
        ->get(url($path))
        ->assertOk()
        ->assertSee('data-testid="impersonation-banner"', false);

    expect((int) Auth::id())->toBe($target->id)
        ->and(ImpersonationGrant::firstOrFail()->target_panel)->toBe($panel);
})->with([
    'dealer' => ['dealer', 'dealer', 'dealer'],
    'distributor' => ['distributor', 'distributor', 'distributor'],
    'seller' => ['sales-rep', 'seller', 'seller'],
]);

it('maps every configured partner role to exactly one panel and type', function (string $role, string $panel, string $type) {
    $user = makeImpersonationTarget($role);

    expect(PartnerPanels::panelFor($user))->toBe($panel)
        ->and(PartnerPanels::typeFor($user)?->name)->toBe($type);
})->with([
    'dealer' => ['dealer', 'dealer', 'Dealer'],
    'distributor' => ['distributor', 'distributor', 'Distributor'],
    'seller' => ['sales-rep', 'seller', 'SalesRep'],
]);

it('defines one unique panel, role and path per partner type', function () {
    $definitions = PartnerPanels::definitions();

    expect($definitions)->toHaveCount(3)
        ->and(array_unique(array_column($definitions, 'role')))->toHaveCount(3)
        ->and(array_unique(array_column($definitions, 'path')))->toHaveCount(3);

    $labels = [];
    $colors = [];
    $icons = [];

    foreach (PartnerType::cases() as $type) {
        $labels[] = $type->getLabel();
        $colors[] = $type->getColor();
        $icons[] = $type->getIcon()->value;
    }

    expect(array_unique($labels))->toHaveCount(3)
        ->and(array_unique($colors))->toHaveCount(3)
        ->and(array_unique($icons))->toHaveCount(3);
});

it('denies an active impersonation access to the admin panel', function () {
    $admin = $this->superAdmin();
    $dealer = makeImpersonationTarget('dealer');

    impersonateOverHttp($this, $admin, $dealer);

    $this->get(url('admin'))->assertForbidden();

    expect(Auth::check())->toBeFalse()
        ->and(ImpersonationGrant::firstOrFail()->end_reason)->toBe('context_mismatch');
});

it('denies privileged abilities during impersonation but preserves unrelated ones', function () {
    $admin = $this->superAdmin();
    $dealer = makeImpersonationTarget('dealer');
    $dealer->givePermissionTo(['identity.users.create', 'identity.users.update', 'identity.users.view']);

    expect(Gate::forUser($dealer)->allows('create', User::class))->toBeTrue()
        ->and(Gate::forUser($dealer)->allows('replicate', $dealer))->toBeTrue()
        ->and(Gate::forUser($dealer)->allows('update', $dealer))->toBeTrue();

    impersonateOverHttp($this, $admin, $dealer);

    expect(ImpersonationSession::make()->current())->not->toBeNull();

    // Short Filament abilities and direct permission-style checks are both denied.
    expect(Gate::forUser($dealer)->allows('create', User::class))->toBeFalse()
        ->and(Gate::forUser($dealer)->allows('identity.users.create'))->toBeFalse()
        ->and(Gate::forUser($dealer)->allows('replicate', $dealer))->toBeFalse()
        ->and(Gate::forUser($dealer)->allows('update', $dealer))->toBeFalse()
        ->and(Gate::forUser($dealer)->allows('identity.users.update'))->toBeFalse()
        // An unlisted ability proves the hook never returns true.
        ->and(Gate::forUser($dealer)->allows('viewAny', User::class))->toBeTrue();

    $this->post(route('identity.impersonation.end'));

    expect(Gate::forUser($admin)->allows('create', User::class))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('replicate', $admin))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('update', $admin))->toBeTrue();
});

it('keeps both impersonation endpoints behind the CSRF-protected web group', function () {
    foreach (['identity.impersonation.start', 'identity.impersonation.end'] as $name) {
        expect(app('router')->getRoutes()->getByName($name)->gatherMiddleware())->toContain('web');
    }

    expect(app(MiddlewareConfiguration::class)->getMiddlewareGroups()['web'])
        ->toContain(PreventRequestForgery::class);
});

it('rotates the session again when the impersonation is ended', function () {
    $admin = $this->superAdmin();
    $dealer = makeImpersonationTarget('dealer');

    impersonateOverHttp($this, $admin, $dealer);
    $impersonatingSession = session()->getId();

    $this->post(route('identity.impersonation.end'))->assertRedirect(url('admin'));

    expect(session()->getId())->not->toBe($impersonatingSession);
});

it('terminates an active grant whose session hash no longer matches', function () {
    $admin = $this->superAdmin();
    $dealer = makeImpersonationTarget('dealer');

    impersonateOverHttp($this, $admin, $dealer);
    $grant = ImpersonationGrant::firstOrFail();
    $grant->forceFill(['session_id_hash' => hash('sha256', 'another-session')])->save();

    $this->get(url('dealer'))->assertForbidden();

    $denial = Activity::query()->where('event', 'impersonation.denied')->firstOrFail();

    expect($grant->fresh()->end_reason)->toBe('context_mismatch')
        ->and(Auth::check())->toBeFalse()
        ->and($denial->properties->get('reason'))->toBe('session_mismatch');
});

it('stops treating a removed panel as an impersonation target', function () {
    $seller = makeImpersonationTarget('sales-rep');

    $panels = config('identity.impersonation.panels');
    unset($panels['seller']);
    config()->set('identity.impersonation.panels', $panels);

    expect(PartnerPanels::panelFor($seller))->toBeNull()
        ->and(Gate::forUser($this->superAdmin())->allows('impersonate', $seller))->toBeFalse()
        ->and($seller->canAccessPanel(Filament::getPanel('seller')))->toBeFalse();
});
