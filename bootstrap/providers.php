<?php

use App\Providers\AppServiceProvider;
use App\Providers\HorizonServiceProvider;
use Infrastructure\Providers\AccountingServiceProvider;
use Infrastructure\Providers\PaymentsServiceProvider;
use Infrastructure\Providers\RevenueSharingServiceProvider;
use Shared\Contracts\ContractsServiceProvider;
use Shared\SharedServiceProvider;

return [
    AppServiceProvider::class,
    HorizonServiceProvider::class,
    SharedServiceProvider::class,
    ContractsServiceProvider::class,
    // ERP context providers go below (one line each).
    AccountingServiceProvider::class,
    PaymentsServiceProvider::class,
    RevenueSharingServiceProvider::class,
];
