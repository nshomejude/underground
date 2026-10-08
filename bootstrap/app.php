<?php

use App\Http\Middleware\CheckMaintenanceMode;
use App\Http\Middleware\EnsureAdminHasTwoFactor;
use App\Http\Middleware\EnsureApprovedMember;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Infrastructure\Providers\DomainServiceProvider;
use Infrastructure\Providers\GovernanceMessagingServiceProvider;
use Shared\Api\Http\AuthenticateApiKey;
use Shared\Api\Http\ETag;
use Shared\Api\Http\RequireScope;
use Shared\Api\Http\RequireStaffScope;
use Shared\Api\ProblemRenderer;
use Shared\Exceptions\DomainRuleViolation;
use Symfony\Component\HttpKernel\Exception\HttpException;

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
        // Only trust explicitly configured load balancers; empty = trust none,
        // so X-Forwarded-For can't be spoofed to dodge per-IP rate limits.
        $proxies = array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', '')))));
        if ($proxies !== []) {
            $middleware->trustProxies(at: $proxies);
        }
        // Reject forged Host headers (Laravel skips this in local and tests).
        $middleware->trustHosts(at: fn (): array => array_filter([parse_url((string) config('app.url'), PHP_URL_HOST)]), subdomains: false);
        $middleware->redirectGuestsTo('/login');
        $middleware->appendToGroup('web', [CheckMaintenanceMode::class, SecurityHeaders::class, SetLocale::class]);

        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
            'two-factor.admin' => EnsureAdminHasTwoFactor::class,
            'member.approved' => EnsureApprovedMember::class,
            'api.key' => AuthenticateApiKey::class,
            'api.scope' => RequireScope::class,
            'api.etag' => ETag::class,
            'api.staff' => RequireStaffScope::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // RFC 7807 application/problem+json for everything under /api/*.
        $exceptions->render(fn (Throwable $e, Request $request) => (new ProblemRenderer)->render($e, $request));

        // On web pages a "not found" / "forbidden" / "slow down" business rule is a plain 404 / 403 / 429
        // page, not a 500. The API keeps the rich problem+json from ProblemRenderer above.
        $exceptions->map(DomainRuleViolation::class, static fn (DomainRuleViolation $e): Throwable => ! request()->is('api/*') && in_array($e->status(), [403, 404, 429], true)
            ? new HttpException($e->status(), $e->getMessage(), $e)
            : $e);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
