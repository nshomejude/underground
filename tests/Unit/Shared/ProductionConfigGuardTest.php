<?php

declare(strict_types=1);

namespace Tests\Unit\Shared;

use App\Providers\AppServiceProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ProductionConfigGuardTest extends TestCase
{
    public function test_debug_in_production_is_refused(): void
    {
        $this->expectException(RuntimeException::class);

        AppServiceProvider::assertSafeProductionConfig(true, true, true);
    }

    public function test_insecure_session_cookie_in_production_is_refused(): void
    {
        $this->expectException(RuntimeException::class);

        AppServiceProvider::assertSafeProductionConfig(true, false, null);
    }

    public function test_safe_production_and_any_non_production_config_pass(): void
    {
        AppServiceProvider::assertSafeProductionConfig(true, false, true);
        AppServiceProvider::assertSafeProductionConfig(false, true, null);

        $this->addToAssertionCount(1);
    }
}
