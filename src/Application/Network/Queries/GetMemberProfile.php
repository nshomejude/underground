<?php

declare(strict_types=1);

namespace Application\Network\Queries;

/** A member's page as the viewer is allowed to see it (404 for members who are not visible to them). */
final readonly class GetMemberProfile
{
    public function __construct(public int $viewerId, public string $slug) {}
}
