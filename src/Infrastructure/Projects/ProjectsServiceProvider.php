<?php

declare(strict_types=1);

namespace Infrastructure\Projects;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Infrastructure\Projects\Listeners\ConfirmProjectContributionOnPayment;
use Interfaces\Http\Projects\OpenApiOperations;
use Shared\Api\OpenApi\Registry;
use Shared\Api\StaffApiGuard;
use Shared\Events\OutboxEventPublished;

/**
 * Projects transparency context (ERP agent 9): funding, KPIs, beneficiaries, updates,
 * contributions and expenses. Owns its routes, scopes, OpenAPI operations and the
 * payment-succeeded reaction.
 */
final class ProjectsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ProjectsAccess::class);
    }

    public function boot(): void
    {
        Event::listen(OutboxEventPublished::class, ConfirmProjectContributionOnPayment::class);

        // Guest contributions trigger USSD prompts without an account: cap them per IP (M2).
        // Members are limited by the route throttle and the per-number limit in InitiatePayment.
        RateLimiter::for('project-guest-contribution', static fn (Request $request): Limit => $request->user() !== null
            ? Limit::none()
            : Limit::perHour(max(1, (int) config('projects.guest_contributions_per_hour', 5)))->by('project-guest:'.$request->ip()));

        config(['api.scopes' => (array) config('api.scopes') + [
            'projects:read' => 'Read public projects, funding, KPIs, beneficiaries, updates and spending',
            'projects:contribute' => 'Contribute to a project (starts a mobile-money payment)',
        ]]);
        config(['api.tier_scopes.1' => array_values(array_unique(array_merge(
            (array) config('api.tier_scopes.1', []), ['projects:read', 'projects:contribute'],
        )))]);
        StaffApiGuard::register(['projects:write' => 'Manage projects (staff administrators only)']);
        config(['api.webhooks.events' => (array) config('api.webhooks.events') + [
            'projects.contribution.confirmed.v1' => 'projects:read',
        ]]);

        $this->app->make(Registry::class)->add(...OpenApiOperations::all());

        // Each file wraps itself in its group (web, or api + /api/v1 + api.v1.).
        $this->loadRoutesFrom(base_path('routes/projects_web.php'));
        $this->loadRoutesFrom(base_path('routes/api_projects.php'));
    }
}
