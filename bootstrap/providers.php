<?php

use App\Providers\AppServiceProvider;
use App\Providers\HorizonServiceProvider;
use Infrastructure\Providers\DuesServiceProvider;
use Infrastructure\Providers\FeesServiceProvider;
use Infrastructure\Providers\PaymentsServiceProvider;
use Infrastructure\Providers\PetitionsServiceProvider;
use Shared\Contracts\ContractsServiceProvider;
use Shared\SharedServiceProvider;

return [
    AppServiceProvider::class,
    HorizonServiceProvider::class,
    SharedServiceProvider::class,
    ContractsServiceProvider::class,
    // ERP context providers go below (one line each).
    DuesServiceProvider::class,
    PaymentsServiceProvider::class,
    PetitionsServiceProvider::class,
    FeesServiceProvider::class,
];
