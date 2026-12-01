<?php

use App\Http\Middleware\SecurityHeaders;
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
        $middleware->append(SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            $status = $response->getStatusCode();
            if ($request->expectsJson() || ! $request->routeIs('pwestowise.*') || ! in_array($status, [419, 429, 500], true)) {
                return $response;
            }

            [$heading, $message] = match ($status) {
                419 => ['Planner session expired', 'Start a new plan to refresh your session, then enter your details again.'],
                429 => ['Too many planner requests', 'Wait a minute before opening or submitting another plan.'],
                500 => ['Planner temporarily unavailable', 'Try opening the planner again shortly.'],
            };

            return response()->view('errors.planner', compact('heading', 'message'), $status, $response->headers->all());
        });
    })->create();
