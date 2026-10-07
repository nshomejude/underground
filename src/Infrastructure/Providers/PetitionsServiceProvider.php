<?php

declare(strict_types=1);

namespace Infrastructure\Providers;

use App\Services\Verification\MembershipCertificateResolver;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Infrastructure\Petitions\Console\CloseExpiredPetitions;
use Infrastructure\Petitions\PetitionCertificateResolver;
use Interfaces\Http\Api\V1\Petitions\OpenApiOperations;
use Shared\Api\OpenApi\Registry;
use Shared\Certificates\CertificateIssuer;
use Shared\Verification\VerifiableResolver;

/**
 * Petitions context plus the shared certificate infrastructure (agent 6):
 * the CertificateIssuer, the /verify/{token} resolver chain (membership first, then petitions),
 * routes, API scopes and webhooks, OpenAPI operations and the closing scheduler.
 */
final class PetitionsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CertificateIssuer::class);

        // Order matters: the membership certificate is asked first.
        $this->app->tag([MembershipCertificateResolver::class, PetitionCertificateResolver::class], VerifiableResolver::TAG);
    }

    public function boot(): void
    {
        config(['api.scopes' => config('api.scopes', []) + [
            'petitions:read' => 'Read petitions and download your petition certificates',
            'petitions:write' => 'Start and sign petitions',
        ]]);
        config(['api.tier_scopes.1' => array_values(array_unique(array_merge(config('api.tier_scopes.1', []), ['petitions:read', 'petitions:write'])))]);
        config(['api.webhooks.events' => config('api.webhooks.events', []) + [
            'petitions.petition.opened.v1' => 'petitions:read',
            'petitions.petition.signed.v1' => 'petitions:read',
            'petitions.petition.closed.v1' => 'petitions:read',
            'petitions.certificate.issued.v1' => 'petitions:read',
        ]]);
        // Public facts any petitions:read subscriber may receive (they carry no member_id).
        config(['api.webhooks.public_events' => array_values(array_unique(array_merge(
            (array) config('api.webhooks.public_events', []), ['petitions.petition.closed.v1'],
        )))]);

        $this->app->make(Registry::class)
            ->schema('Petition', OpenApiOperations::petitionSchema())
            ->add(...OpenApiOperations::all());

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(base_path('routes/petitions.php'));
            Route::middleware('api')->prefix('api/v1')->name('api.v1.')->group(base_path('routes/api_petitions.php'));
        }

        if ($this->app->runningInConsole()) {
            $this->commands([CloseExpiredPetitions::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('petitions:close-expired')->everyFiveMinutes()->withoutOverlapping();
        });
    }
}
