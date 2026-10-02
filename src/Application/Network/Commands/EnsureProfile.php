<?php

declare(strict_types=1);

namespace Application\Network\Commands;

/** Make sure the member has a profile (created on first use). Handler returns the profile id. */
final readonly class EnsureProfile
{
    public function __construct(public int $userId) {}
}
