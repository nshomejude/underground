<?php

declare(strict_types=1);

namespace Infrastructure\Providers;

use Domain\Governance\Proposals\Events\ProposalEvent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Infrastructure\Governance\Proposals\Listeners\NotifyProposalParticipants;
use Interfaces\Http\Proposals\Api\ProposalOperations;
use Shared\Api\OpenApi\Registry;
use Shared\Events\OutboxEventPublished;

/** Governance proposals (ERP agent 5): routes, API scopes, webhooks, OpenAPI and the queued notifier. */
final class ProposalsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(config_path('proposals.php'), 'proposals');
    }

    public function boot(): void
    {
        config(['api.scopes' => (array) config('api.scopes') + [
            'proposals:read' => 'Read member proposals and their discussion',
            'proposals:write' => 'Draft, submit, co-sign and comment on proposals',
        ]]);
        config(['api.tier_scopes.1' => array_values(array_unique(array_merge((array) config('api.tier_scopes.1', []), ['proposals:read', 'proposals:write'])))]);
        config(['api.webhooks.events' => (array) config('api.webhooks.events') + [
            ProposalEvent::SUBMITTED => 'proposals:read',
            ProposalEvent::REVIEWED => 'proposals:read',
            ProposalEvent::PROMOTED => 'proposals:read',
        ]]);
        config(['admin.nav' => array_merge((array) config('admin.nav', []), [
            ['label' => 'Proposals', 'route' => 'admin.proposals.index', 'icon' => 'file-text'],
        ])]);

        Event::listen(OutboxEventPublished::class, NotifyProposalParticipants::class);

        ProposalOperations::register($this->app->make(Registry::class));

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(base_path('routes/proposals.php'));
            Route::middleware('api')->prefix('api/v1')->name('api.v1.')->group(base_path('routes/api_proposals.php'));
        }
    }
}
