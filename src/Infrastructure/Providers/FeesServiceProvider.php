<?php

declare(strict_types=1);

namespace Infrastructure\Providers;

use Domain\Shared\Contracts\CompanyStanding;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Infrastructure\Fees\IssueRegistrationInvoiceOnApproval;
use Infrastructure\Fees\RegistrationAwareCompanyStanding;
use Infrastructure\Listeners\Fees\ApplyFeePaymentOutcome;
use Infrastructure\Persistence\Eloquent\Models\MembershipApplicationRecord;
use Interfaces\Http\Api\V1\Fees\FeesOpenApi;
use Shared\Api\OpenApi\Registry;
use Shared\Events\OutboxEventPublished;

/**
 * Fee catalogue and printing (fees agent A): the registration fee (invoiced on approval, blocks
 * good standing until paid), the membership fee (= dues schedule), printing prices and print
 * requests with their fulfilment queue, routes, scopes, webhooks and OpenAPI.
 */
final class FeesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Wraps whichever standing is bound (the dues-aware one once Dues is registered).
        $this->app->extend(CompanyStanding::class, static fn (CompanyStanding $inner): CompanyStanding => new RegistrationAwareCompanyStanding($inner));
    }

    public function boot(): void
    {
        Event::listen(OutboxEventPublished::class, ApplyFeePaymentOutcome::class);
        MembershipApplicationRecord::observe(IssueRegistrationInvoiceOnApproval::class);

        $this->registerApiProduct();
        $this->app->make(Registry::class)
            ->schema('PrintRequest', FeesOpenApi::printRequestSchema())
            ->add(...FeesOpenApi::all());

        config(['admin.nav' => array_merge((array) config('admin.nav', []), [
            ['group' => 'Finance', 'label' => 'Fees', 'route' => 'admin.fees.index', 'pattern' => 'admin.fees.*', 'icon' => 'coins'],
            ['group' => 'Finance', 'label' => 'Print requests', 'route' => 'admin.print-requests.index', 'pattern' => 'admin.print-requests.*', 'icon' => 'library'],
        ])]);

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(base_path('routes/fees.php'));
            Route::prefix('api/v1')->name('api.v1.')->middleware('api')->group(base_path('routes/api_fees.php'));
        }
    }

    private function registerApiProduct(): void
    {
        config(['api.scopes' => (array) config('api.scopes') + [
            'fees:read' => 'Read the FECAPME fee schedule',
            'fees:write' => 'Staff: manage fees',
            'printing:read' => 'Read your print requests and printing options',
            'printing:write' => 'Order and pay for printed documents',
        ]]);
        config(['api.tier_scopes.1' => array_values(array_unique(array_merge(
            (array) config('api.tier_scopes.1', []),
            // fees:write is grantable, but its endpoints also require the key owner to be staff.
            ['fees:read', 'fees:write', 'printing:read', 'printing:write'],
        )))]);
        config(['api.webhooks.events' => (array) config('api.webhooks.events') + [
            'fees.registration.invoiced.v1' => 'fees:read',
            'fees.registration.paid.v1' => 'fees:read',
            'printing.request.created.v1' => 'printing:read',
            'printing.request.paid.v1' => 'printing:read',
            'printing.request.status_changed.v1' => 'printing:read',
        ]]);
    }
}
