<?php

use App\Providers\AppServiceProvider;
use App\Providers\HorizonServiceProvider;
use Infrastructure\Projects\ProjectsServiceProvider;
use Shared\Contracts\ContractsServiceProvider;
use Shared\SharedServiceProvider;

return [
    AppServiceProvider::class,
    HorizonServiceProvider::class,
    SharedServiceProvider::class,
    ContractsServiceProvider::class,
    // ERP context providers go below (one line each).
    ProjectsServiceProvider::class,
];
