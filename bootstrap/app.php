<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        \App\Console\Commands\VinSeedRulesCommand::class,
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [
            \App\Http\Middleware\AttachRequestId::class,
        ]);

        $middleware->api(append: [
            \App\Http\Middleware\PolishApiResponse::class,
            \App\Http\Middleware\AddTotalCountHeader::class,
            \App\Http\Middleware\LogApiRequest::class,
        ]);

        $middleware->alias([
            'verified' => \App\Http\Middleware\EnsureEmailIsVerified::class,
            'apikey' => \App\Http\Middleware\AuthenticateApiKey::class,
            'plan.limits' => \App\Http\Middleware\EnforcePlanLimits::class
        ]);

        // Redirect unauthenticated web users to the login page
        $middleware->redirectGuestsTo('/login');
        // Redirect already-authenticated users away from guest-only pages
        $middleware->redirectUsersTo('/dashboard');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Normalize all API-route JSON error responses to {message, errors, code}.

        // Validation errors (422)
        $exceptions->render(function (\Illuminate\Validation\ValidationException $e, $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'errors'  => $e->errors(),
                    'code'    => 'validation_error',
                ], 422);
            }
        });

        // Generic HTTP exceptions (404, 401, 403, 405, 429…)
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $e, $request) {
            if ($request->is('api/*')) {
                $code = match ($e->getStatusCode()) {
                    401     => 'unauthorized',
                    402     => 'payment_required',
                    403     => 'forbidden',
                    404     => 'not_found',
                    405     => 'method_not_allowed',
                    429     => 'too_many_requests',
                    default => 'http_error',
                };
                return response()->json([
                    'message' => $e->getMessage() ?: 'An error occurred.',
                    'errors'  => [],
                    'code'    => $code,
                ], $e->getStatusCode());
            }
        });
    })->create();
