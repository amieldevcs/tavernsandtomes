<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ValidateSignature;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // Vercel sits in front of Laravel, so trust the headers it forwards.
        $middleware->trustProxies(at: '*');
        // Email links use the web app's domain, so check only the path of the signature.
        $middleware->alias(['signed' => ValidateSignature::class.':relative']);

        // Makes Sanctum treat requests from the vue app as "stateful"
        // for future purposes we can do auth by token
        $middleware->statefulApi();


        // If someone opens the email-verification link while logged out, Laravel's
        // default is to redirect to a route named "login". That route no longer exists
        // (no views), so send them to the Vue login page instead.
        $middleware->redirectGuestsTo(fn () => config('app.frontend_url').'/login');

    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
