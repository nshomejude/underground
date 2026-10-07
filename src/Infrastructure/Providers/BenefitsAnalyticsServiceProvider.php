<?php

declare(strict_types=1);

namespace Infrastructure\Providers;

use App\Models\User;
use Domain\Benefits\Ports\MemberTiers;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Infrastructure\Analytics\Console\RollupAnalytics;
use Infrastructure\Analytics\Listeners\RecordEventMetrics;
use Infrastructure\Benefits\MemberAccessTiers;
use Infrastructure\Benefits\VoucherResolver;
use Interfaces\Http\Api\V1\Analytics\OpenApiOperations as AnalyticsOperations;
use Interfaces\Http\Api\V1\Benefits\OpenApiOperations as BenefitOperations;
use Shared\Api\OpenApi\Registry;
use Shared\Api\StaffApiGuard;
use Shared\Events\OutboxEventPublished;
use Shared\Verification\VerifiableResolver;

/**
 * ERP agent 7: the Benefits context (catalogue, vouchers, partner redemption) and
 * Application\Analytics (daily rollups, outbox-fed finance metrics, /admin/analytics,
 * public /transparency). Routes, scopes, webhook events, OpenAPI and the schedule are all wired here.
 */
final class BenefitsAnalyticsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(MemberTiers::class, MemberAccessTiers::class);
        $this->app->tag([VoucherResolver::class], VerifiableResolver::TAG);
    }

    public function boot(): void
    {
        $this->registerApiProduct();

        // A benefit partner's operator redeems vouchers at the counter (web twin of POST /api/v1/vouchers/redeem).
        Gate::define('benefits.partner', static fn (User $user): bool => DB::table('benefit_partners')
            ->where('user_id', $user->id)->where('is_active', true)->exists());

        Route::middleware('web')->group(base_path('routes/benefits.php'));
        Route::middleware('web')->group(base_path('routes/analytics.php'));
        Route::prefix('api/v1')->name('api.v1.')->middleware('api')->group(function (): void {
            require base_path('routes/api_benefits.php');
            require base_path('routes/api_analytics.php');
        });

        Event::listen(OutboxEventPublished::class, RecordEventMetrics::class);

        if ($this->app->runningInConsole()) {
            $this->commands([RollupAnalytics::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('analytics:rollup')->dailyAt('00:40')->withoutOverlapping();
        });

        $this->app->make(Registry::class)->add(...BenefitOperations::all(), ...AnalyticsOperations::all());
    }

    private function registerApiProduct(): void
    {
        config(['api.scopes' => config('api.scopes', []) + [
            'benefits:read' => 'Read member benefits and your vouchers',
            'benefits:write' => 'Claim benefit vouchers',
            'analytics:read' => 'Read aggregated FECAPME analytics',
        ]]);
        config(['api.tier_scopes.1' => array_merge(config('api.tier_scopes.1', []), ['benefits:read', 'benefits:write'])]);
        // Benefit-partner operators and staff only.
        StaffApiGuard::register(['benefits:redeem' => "Redeem vouchers for your partner organisation's benefits"], ['staff', 'gate:benefits.partner']);
        config(['api.tier_scopes.3' => array_merge(config('api.tier_scopes.3', []), ['analytics:read'])]);
        config(['api.webhooks.events' => config('api.webhooks.events', []) + [
            'benefits.voucher.claimed.v1' => 'benefits:read',
            'benefits.voucher.redeemed.v1' => 'benefits:read',
        ]]);
    }
}
