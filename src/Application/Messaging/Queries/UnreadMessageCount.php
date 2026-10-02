<?php

declare(strict_types=1);

namespace Application\Messaging\Queries;

/** Unread messages addressed to the member across their open conversations. Returns int. */
final readonly class UnreadMessageCount
{
    public function __construct(public ?int $userId) {}
}
