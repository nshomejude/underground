<?php

declare(strict_types=1);

namespace Application\Network\Commands;

final readonly class RemoveAvatar
{
    public function __construct(public int $userId) {}
}
