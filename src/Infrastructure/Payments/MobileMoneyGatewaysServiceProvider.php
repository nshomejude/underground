<?php

declare(strict_types=1);

namespace Infrastructure\Payments;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Infrastructure\Payments\MtnMomo\MtnMomoGateway;
use Infrastructure\Payments\MtnMomo\MtnSandboxProvisionCommand;
use Infrastructure\Payments\OrangeMoney\OrangeMoneyGateway;

/**
 * Registers the direct MTN MoMo and Orange Money adapters (ERP agent 2).
 * Resolve one by provider key: app("payments.gateway.mtn_momo"), or all via tag "payments.gateways".
 */
final class MobileMoneyGatewaysServiceProvider extends ServiceProvider
{
    public const TAG = 'payments.gateways';

    public function register(): void
    {
        $this->app->singleton(MtnMomoGateway::class, fn (Application $app) => new MtnMomoGateway(
            (array) config('payments.mtn_momo', []),
            $app['cache']->store(config('payments.mtn_momo.cache_store')),
            $app->environment('production'),
        ));

        $this->app->singleton(OrangeMoneyGateway::class, fn (Application $app) => new OrangeMoneyGateway(
            (array) config('payments.orange_money', []),
            $app['cache']->store(config('payments.orange_money.cache_store')),
        ));

        $this->app->alias(MtnMomoGateway::class, 'payments.gateway.'.MtnMomoGateway::PROVIDER);
        $this->app->alias(OrangeMoneyGateway::class, 'payments.gateway.'.OrangeMoneyGateway::PROVIDER);
        $this->app->tag([MtnMomoGateway::class, OrangeMoneyGateway::class], self::TAG);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([MtnSandboxProvisionCommand::class]);
        }
    }
}
