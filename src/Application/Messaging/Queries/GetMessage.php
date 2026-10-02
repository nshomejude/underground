<?php

declare(strict_types=1);

namespace Application\Messaging\Queries;

/** One message as the viewer sees it (the viewer must be a party). Returns MessageView. */
final readonly class GetMessage
{
    public function __construct(
        public int $messageId,
        public int $viewerId,
    ) {}
}
