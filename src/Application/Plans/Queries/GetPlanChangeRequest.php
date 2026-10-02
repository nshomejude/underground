<?php

declare(strict_types=1);

namespace Application\Plans\Queries;

final readonly class GetPlanChangeRequest
{
    public function __construct(public int $requestId) {}
}
