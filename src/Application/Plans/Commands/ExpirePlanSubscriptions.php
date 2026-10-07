<?php

declare(strict_types=1);

namespace Application\Plans\Commands;

/** Daily: active subscriptions whose period ended become expired. Handler returns the count. */
final readonly class ExpirePlanSubscriptions
{
    public function __construct() {}
}
