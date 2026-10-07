<?php

declare(strict_types=1);

namespace Infrastructure\Providers;

use Domain\Network\Matching\MatchScorer;
use Domain\Network\Opportunities\OpportunityMatcher;
use Domain\Network\Opportunities\ScoreBand;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Infrastructure\Console\PruneMatchImpressions;
use Interfaces\Http\Api\V1\Opportunities\OpenApiOperations;
use Shared\Api\OpenApi\Registry;

/**
 * B2B opportunities, the deal pipeline and matchmaking analytics (ERP agent 8).
 * Owns its routes, scopes, webhook event types, OpenAPI operations and the
 * configurable match weights.
 */
final class OpportunitiesServiceProvider extends ServiceProvider
{
    /** @var array<string, string> */
    public const SCOPES = [
        'opportunities:read' => 'Read B2B opportunities, their matches and responses',
        'opportunities:write' => 'Post, edit and close opportunities; respond to them',
        'deals:read' => 'Read your deal pipeline and matchmaking stats',
        'deals:write' => 'Log deals and move them along the pipeline',
        'matches:write' => 'Rate suggested matches',
    ];

    /** @var array<string, string> webhook event type => scope that entitles a member to it */
    public const WEBHOOK_EVENTS = [
        'network.opportunity.created.v1' => 'opportunities:read',
        'network.opportunity.responded.v1' => 'opportunities:read',
        'network.opportunity.status_changed.v1' => 'opportunities:read',
        'network.opportunity.stage_changed.v1' => 'deals:read',
    ];

    public function register(): void
    {
        $this->app->singleton(ScoreBand::class, static fn (): ScoreBand => new ScoreBand((array) config('matchmaking.score_bands', [])));

        $this->app->singleton(OpportunityMatcher::class, static fn (): OpportunityMatcher => new OpportunityMatcher(
            sectorNames: (array) config('network.sectors'),
            roleNames: (array) config('network.supply_chain_roles'),
            weights: (array) config('matchmaking.opportunity_weights', []),
        ));

        // Member matching keeps its rules; the weights become tunable from config.
        $this->app->extend(MatchScorer::class, static fn (MatchScorer $scorer): MatchScorer => new MatchScorer(
            sectorNames: (array) config('network.sectors'),
            roleNames: (array) config('network.supply_chain_roles'),
            kindNames: (array) config('network.seeking_kinds'),
            complementaryRoles: (array) config('network.complementary_roles'),
            weights: (array) config('matchmaking.member_weights', []),
        ));
    }

    public function boot(): void
    {
        config(['api.scopes' => (array) config('api.scopes') + self::SCOPES]);
        config(['api.tier_scopes.1' => array_values(array_unique(array_merge(
            (array) config('api.tier_scopes.1', []),
            ['opportunities:read', 'deals:read', 'deals:write', 'matches:write'],
        )))]);
        config(['api.tier_scopes.2' => array_values(array_unique(array_merge(
            (array) config('api.tier_scopes.2', []),
            ['opportunities:write'],
        )))]);
        config(['api.webhooks.events' => (array) config('api.webhooks.events') + self::WEBHOOK_EVENTS]);

        if (config('admin.nav') !== null) {
            config(['admin.nav' => array_merge((array) config('admin.nav'), [
                ['label' => 'Network analytics', 'route' => 'admin.network.analytics', 'icon' => 'chart'],
            ])]);
        }

        $this->app->make(Registry::class)->add(...OpenApiOperations::all());

        // Each route file wraps itself in its middleware group (web, or api + /api/v1 + api.v1.).
        $this->loadRoutesFrom(base_path('routes/opportunities.php'));
        $this->loadRoutesFrom(base_path('routes/api_opportunities.php'));

        if ($this->app->runningInConsole()) {
            $this->commands([PruneMatchImpressions::class]);
        }

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command('matchmaking:prune-impressions')->dailyAt('03:40')->withoutOverlapping();
        });
    }
}
