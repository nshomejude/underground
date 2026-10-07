<?php

declare(strict_types=1);

namespace Application\Companies\Queries;

/** The company the user acts for, with everything they may see, or null. */
final readonly class GetMyCompany
{
    public function __construct(public int $userId) {}
}
