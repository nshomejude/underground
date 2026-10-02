<?php

declare(strict_types=1);

namespace Application\Messaging\Commands;

/** Report the other party's message for staff review. */
final readonly class ReportMessage
{
    public function __construct(
        public int $conversationId,
        public int $messageId,
        public int $reporterId,
        public ?string $reason = null,
    ) {}
}
