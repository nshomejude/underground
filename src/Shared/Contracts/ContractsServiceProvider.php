<?php

declare(strict_types=1);

namespace Shared\Contracts;

use Domain\Shared\Contracts\CompanyStanding;
use Domain\Shared\Contracts\CurrentCompany;
use Illuminate\Support\ServiceProvider;

/**
 * Default bindings for cross-context contracts. Context providers listed after this one in
 * bootstrap/providers.php override them with real implementations (use bind, not bindIf).
 */
final class ContractsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bindIf(CompanyStanding::class, DefaultCompanyStanding::class);
        $this->app->bindIf(CurrentCompany::class, NoCurrentCompany::class);
    }
}
