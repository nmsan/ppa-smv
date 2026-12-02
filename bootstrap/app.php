<?php

use App\Application\Shared\ConflictException;
use App\Application\Shared\ForbiddenException;
use App\Application\Shared\NotFoundException;
use App\Domain\Shared\DomainRuleViolation;
use App\Foundation\IO\Http\Middleware\HandleInertiaRequests;
use App\Foundation\UseCases\Exceptions\ClientAwareException;
use App\IAM\IO\Http\Middleware\EnsureAdminPortalAccess;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Middleware\RoleMiddleware;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // Artisan commands live in each module's IO/Commands (app/Console/Commands is still discovered too).
    ->withCommands([
        __DIR__.'/../app/IAM/IO/Commands',
        __DIR__.'/../app/Membership/IO/Commands',
        __DIR__.'/../app/Fundraising/IO/Commands',
    ])
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'admin-portal' => EnsureAdminPortalAccess::class,
        ]);

        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // A use case said no (not your batch, not approved yet, ...): expected, so not
        // logged. 403/404 are error pages; anything else is a form error on the page
        // the person came from, so what they typed is kept.
        $exceptions->dontReport(ClientAwareException::class);
        $exceptions->map(ClientAwareException::class, fn (ClientAwareException $e) => $e->status() === 422
            ? ValidationException::withMessages($e->errors())
            : new HttpException($e->status(), $e->getMessage(), $e));

        // Until every module throws ClientAwareException, the old use-case errors map the same way.
        // Use-case and domain errors become proper HTTP responses.
        $exceptions->map(NotFoundException::class, fn ($e) => new NotFoundHttpException($e->getMessage(), $e));
        $exceptions->map(ForbiddenException::class, fn ($e) => new AccessDeniedHttpException($e->getMessage(), $e));
        $exceptions->map(ConflictException::class, fn ($e) => ValidationException::withMessages(['form' => $e->getMessage()]));
        $exceptions->map(DomainRuleViolation::class, fn ($e) => ValidationException::withMessages(['form' => $e->getMessage()]));

        // A form left open past the session lifetime: keep what was typed and ask to send it again.
        $exceptions->respond(function ($response, $e, $request) {
            if ($response->getStatusCode() === 419 && ! $request->expectsJson()) {
                return back()->withErrors([
                    'form' => 'For your security, the page had been open too long. Please press the button again to send it.',
                ]);
            }

            return $response;
        });
    })->create();
