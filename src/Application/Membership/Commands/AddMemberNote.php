<?php

declare(strict_types=1);

namespace Application\Membership\Commands;

/** An internal staff note on a member record (never shown to the member). */
final readonly class AddMemberNote
{
    public function __construct(public string $reference, public int $authorId, public string $body) {}
}
