<?php

declare(strict_types=1);

namespace Domain\Shared\Contracts;

/** The company a user acts for. Default binding returns null; the Companies context replaces it. */
interface CurrentCompany
{
    public function idFor(int $userId): ?int;
}
