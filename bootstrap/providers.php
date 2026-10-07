<?php

use App\Providers\AppServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Providers\InstitutionalPagesServiceProvider;
use Infrastructure\Companies\CompaniesServiceProvider;
use Infrastructure\Investment\InvestmentServiceProvider;
use Infrastructure\Payments\MobileMoneyGatewaysServiceProvider;
use Infrastructure\Projects\ProjectsServiceProvider;
use Infrastructure\Providers\AccountingServiceProvider;
use Infrastructure\Providers\BenefitsAnalyticsServiceProvider;
use Infrastructure\Providers\DuesServiceProvider;
use Infrastructure\Providers\FeesServiceProvider;
use Infrastructure\Providers\OpportunitiesServiceProvider;
use Infrastructure\Providers\PaymentsServiceProvider;
use Infrastructure\Providers\PetitionsServiceProvider;
use Infrastructure\Providers\ProposalsServiceProvider;
use Infrastructure\Providers\RevenueSharingServiceProvider;
use Shared\Contracts\ContractsServiceProvider;
use Shared\SharedServiceProvider;

return [
    AppServiceProvider::class,
    HorizonServiceProvider::class,
    SharedServiceProvider::class,
    ContractsServiceProvider::class,
    // ERP context providers go below (one line each).
    PaymentsServiceProvider::class,
    MobileMoneyGatewaysServiceProvider::class,
    CompaniesServiceProvider::class,
    InvestmentServiceProvider::class,
    DuesServiceProvider::class,
    ProposalsServiceProvider::class,
    PetitionsServiceProvider::class,
    BenefitsAnalyticsServiceProvider::class,
    OpportunitiesServiceProvider::class,
    ProjectsServiceProvider::class,
    AccountingServiceProvider::class,
    RevenueSharingServiceProvider::class,
    FeesServiceProvider::class,
    InstitutionalPagesServiceProvider::class,
];
