<?php

use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Modules\Core\Http\ProblemDetails;
use Modules\Identity\Http\Middleware\EnsureImpersonationContext;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Rate limit every API route with the "api" limiter (defined in CoreServiceProvider).
        $middleware->throttleApi();

        // The application has no global `login` route; guests belong in the admin panel.
        $middleware->redirectTo(guests: fn () => route('filament.admin.auth.login'));

        // Panel route checks must see an escaped impersonation before Filament's
        // Authenticate can redirect to the wrong panel's login page. This only affects
        // ordering; the check itself is registered per panel (and for Livewire replay).
        $middleware->prependToPriorityList(AuthenticatesRequests::class, EnsureImpersonationContext::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        ProblemDetails::register($exceptions);
    })->create();
