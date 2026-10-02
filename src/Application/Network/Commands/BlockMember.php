<?php

declare(strict_types=1);

namespace Application\Network\Commands;

/** A member blocks another (by profile slug). */
final readonly class BlockMember
{
    public function __construct(public int $blockerId, public string $targetSlug) {}
}
