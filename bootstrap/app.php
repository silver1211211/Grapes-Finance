<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Exempt Telegram webhook from CSRF
        $middleware->validateCsrfTokens(except: [
            'webhook/telegram',
            'webhook/oxapay',
        ]);

        // Register admin auth middleware alias
        $middleware->alias([
            'admin.auth' => \App\Http\Middleware\AdminAuthenticate::class,
            'admin.private' => \App\Http\Middleware\AdminPrivateMode::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->respond(function (Response $response): Response {
            $request = request();

            if (in_array($response->getStatusCode(), [404, 500, 502, 503, 504], true)
                && !$request->is('webhook/*')
                && !$request->is('api/*')
                && !$request->expectsJson()) {
                return redirect()->away('https://adsgalaxy.online');
            }

            return $response;
        });
    })->create();
