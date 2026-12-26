<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'validate.origin' => \App\Http\Middleware\ValidateOrigin::class,
            'outreach.token' => \App\Http\Middleware\OutreachToken::class,
        ]);
        $middleware->trustProxies(at: "*");
        // Mail apps POST the one-click unsubscribe without a session; the
        // signed URL is what protects it.
        $middleware->validateCsrfTokens(except: ['outreach/unsubscribe/*']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The routine may not ask for JSON; a redirect would look like success.
        $exceptions->shouldRenderJsonWhen(
            fn ($request) => $request->is('api/outreach/*') || $request->expectsJson()
        );
    })->create();

// Prnzdi@m0nd
