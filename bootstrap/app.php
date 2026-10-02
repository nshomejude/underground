<?php

use App\Http\Middleware\CheckMaintenanceMode;
use App\Http\Middleware\EnsureAdminHasTwoFactor;
use App\Http\Middleware\EnsureApprovedMember;
use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Infrastructure\Providers\DomainServiceProvider;
use Infrastructure\Providers\GovernanceMessagingServiceProvider;
use Shared\Api\Http\AuthenticateApiKey;
use Shared\Api\Http\ETag;
use Shared\Api\Http\RequireScope;
use Shared\Api\ProblemRenderer;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withProviders([
        DomainServiceProvider::class,
        GovernanceMessagingServiceProvider::class,
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->redirectGuestsTo('/login');
        $middleware->appendToGroup('web', [CheckMaintenanceMode::class]);

        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
            'two-factor.admin' => EnsureAdminHasTwoFactor::class,
            'member.approved' => EnsureApprovedMember::class,
            'api.key' => AuthenticateApiKey::class,
            'api.scope' => RequireScope::class,
            'api.etag' => ETag::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // RFC 7807 application/problem+json for everything under /api/*.
        $exceptions->render(fn (Throwable $e, Request $request) => (new ProblemRenderer)->render($e, $request));

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
