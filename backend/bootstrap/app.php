<?php

use App\Http\Middleware\EnsureAiAvailable;
use App\Services\Ai\Exceptions\AiException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Sanctum SPA cookie auth for first-party requests from the React app.
        $middleware->statefulApi();

        $middleware->alias(['ai.available' => EnsureAiAvailable::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Every API response, including errors, is JSON: { message, errors? }.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // AI domain errors: 503 not configured, 502 provider failure, 429 daily budget (with retry_after).
        $exceptions->render(fn (AiException $e) => response()->json(
            ['message' => $e->getMessage(), ...$e->extra()],
            $e->status(),
            $e->headers(),
        ));
        // A provider failure is logged by the driver with its cause; don't report it again.
        $exceptions->dontReport(AiException::class);
    })->create();
