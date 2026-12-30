<?php

use App\Http\Middleware\ApiKeyMiddleware;
use App\Http\Middleware\EnsurePwaToken;
use App\Http\Middleware\FilamentTelemetryMiddleware;
use App\Http\Middleware\PwaApiHeadersMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->trustProxies(at: '*');
        $middleware->validateCsrfTokens(except: [
            'saml/*',
        ]);
        $middleware->alias([
            'api.key' => ApiKeyMiddleware::class,
            'pwa.token' => EnsurePwaToken::class,
            'pwa.headers' => PwaApiHeadersMiddleware::class,
        ]);
        $middleware->appendToGroup('web', FilamentTelemetryMiddleware::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $e): bool => $request->is('api/*') || $request->expectsJson()
        );
        if (class_exists(Integration::class)) {
            Integration::handles($exceptions);
        }
    })->create();
