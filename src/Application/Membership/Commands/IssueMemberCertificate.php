<?php

declare(strict_types=1);

namespace Application\Membership\Commands;

/** Bus entry point (audited) for the existing CertificateService::ensureFor() on a member. */
final readonly class IssueMemberCertificate
{
    public function __construct(public string $reference, public int $adminId) {}
}
