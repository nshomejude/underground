<?php

declare(strict_types=1);

namespace Application\Network\Commands;

/** A member changes their own profile. An empty data array just refreshes the completeness score. */
final readonly class UpdateProfile
{
    /** @param  array<string, mixed>  $data  already validated */
    public function __construct(public int $userId, public array $data) {}
}
