<?php

declare(strict_types=1);

namespace Application\Network\Commands;

/** A member uploads a new profile photo (a local file path; the store resizes it). */
final readonly class ChangeAvatar
{
    public function __construct(public int $userId, public string $localPath, public string $extension) {}
}
