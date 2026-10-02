<?php

declare(strict_types=1);

namespace Application\Network\Queries;

/** The member's own profile with its completeness checklist. */
final readonly class GetOwnProfile
{
    public function __construct(public int $userId) {}
}
