<?php

declare(strict_types=1);

namespace Shared\Contracts;

use Domain\Shared\Contracts\CurrentCompany;

final class NoCurrentCompany implements CurrentCompany
{
    public function idFor(int $userId): ?int
    {
        return null;
    }
}
