<?php

declare(strict_types=1);

namespace Application\Network\Queries;

final readonly class AdminGetConnection
{
    public function __construct(public int $connectionId) {}
}
