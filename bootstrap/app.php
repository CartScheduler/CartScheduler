<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\IsAdminMiddleware;
use App\Http\Middleware\IsUserEnabledMiddleware;
use App\Http\Middleware\RedirectIfAuthenticated;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Only answer to APP_URL's host and its subdomains. Links in emails, such as password reset links, are built
        // from the request's host, so an unchecked Host header could point them at another site.
        $middleware->trustHosts();

        $middleware->web(
            append: [
                // On every web route, not only the app's own: a disabled volunteer who is still signed in must not
                // keep using the Fortify and Jetstream pages (profile, email, password) until their session ends.
                IsUserEnabledMiddleware::class,
                RedirectIfAuthenticated::class,
                HandleInertiaRequests::class,
            ],
        );

        $middleware->alias([
            'is-admin' => IsAdminMiddleware::class,
            'user-enabled' => IsUserEnabledMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
