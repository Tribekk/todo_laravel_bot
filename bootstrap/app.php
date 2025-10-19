<?php

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Support\Facades\Log;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->reportable(function (AuthenticationException $exception) {
            $request = request();

            Log::warning('Неавторизованный запрос', [
                'message' => $exception->getMessage(),
                'guards' => $exception->guards(),
                'url' => $request?->fullUrl(),
                'ip' => $request?->ip(),
                'user_id' => $request?->user()?->getAuthIdentifier(),
                'has_authorization_header' => $request?->headers->has('Authorization'),
            ]);
        });
    })->create();
