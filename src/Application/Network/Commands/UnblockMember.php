<?php

declare(strict_types=1);

namespace Application\Network\Commands;

/** A member lifts their block on another (by profile slug). */
final readonly class UnblockMember
{
    public function __construct(public int $blockerId, public string $targetSlug) {}
}
