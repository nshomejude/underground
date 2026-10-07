<?php

declare(strict_types=1);

namespace Infrastructure\Projects;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Infrastructure\Projects\Listeners\ConfirmProjectContributionOnPayment;
use Interfaces\Http\Projects\OpenApiOperations;
use Shared\Api\OpenApi\Registry;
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

        config(['api.scopes' => (array) config('api.scopes') + [
            'projects:read' => 'Read public projects, funding, KPIs, beneficiaries, updates and spending',
            'projects:contribute' => 'Contribute to a project (starts a mobile-money payment)',
            'projects:write' => 'Manage projects (administrators only)',
        ]]);
        config(['api.tier_scopes.1' => array_values(array_unique(array_merge(
            (array) config('api.tier_scopes.1', []), ['projects:read', 'projects:contribute', 'projects:write'],
        )))]);
        config(['api.webhooks.events' => (array) config('api.webhooks.events') + [
            'projects.contribution.confirmed.v1' => 'projects:read',
        ]]);

        $nav = config('admin.nav');
        if (is_array($nav)) {
            config(['admin.nav' => array_merge($nav, [['label' => 'Project transparency', 'route' => 'admin.projects.index']])]);
        }

        $this->app->make(Registry::class)->add(...OpenApiOperations::all());

        // Each file wraps itself in its group (web, or api + /api/v1 + api.v1.).
        $this->loadRoutesFrom(base_path('routes/projects_web.php'));
        $this->loadRoutesFrom(base_path('routes/api_projects.php'));
    }
}
