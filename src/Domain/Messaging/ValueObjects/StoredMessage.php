<?php

declare(strict_types=1);

namespace Domain\Messaging\ValueObjects;

use DateTimeImmutable;

final readonly class StoredMessage
{
    public function __construct(
        public int $id,
        public int $conversationId,
        public int $senderId,
        public DateTimeImmutable $createdAt,
    ) {}
}
