<?php

declare(strict_types=1);

namespace Application\Companies\Commands;

/** Replaces (localPath given) or removes (null) the company's public logo. */
final readonly class ChangeCompanyLogo
{
    public function __construct(public int $companyId, public int $actorId, public ?string $localPath) {}
}
