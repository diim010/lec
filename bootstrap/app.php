<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\View\Middleware\ShareErrorsFromSession;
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

        // Runs before panel role checks so an escaped support session is always
        // terminated and audited, even when the destination panel would deny access.
        $middleware->web(append: EnsureImpersonationContext::class);
        $middleware->prependToPriorityList(ShareErrorsFromSession::class, EnsureImpersonationContext::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        ProblemDetails::register($exceptions);
    })->create();
