<?php

use App\Http\Middleware\RoleMiddleware;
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
        $middleware->alias(['role' => RoleMiddleware::class]);
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function (\Symfony\Component\HttpFoundation\Response $response) {
            $request = request();
            if ($response->getStatusCode() === 429 && $request->is('login') && ! $request->expectsJson()) {
                $seconds = max(1, (int) $response->headers->get('Retry-After', 60));

                return response()->view('errors.login-limit', compact('seconds'), 429, ['Retry-After' => $seconds]);
            }

            return $response;
        });
        $exceptions->dontFlash(['otp', 'pickup_reference']);
    })->create();
