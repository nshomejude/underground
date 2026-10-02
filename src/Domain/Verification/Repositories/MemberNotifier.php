<?php

declare(strict_types=1);

namespace Domain\Verification\Repositories;

interface MemberNotifier
{
    /** @param  array<string, mixed>  $context */
    public function decision(int $userId, string $kind, string $status, array $context = []): void;
}
