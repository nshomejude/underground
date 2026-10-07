<?php

declare(strict_types=1);

namespace Shared\Verification;

final readonly class VerifiedDocument
{
    /**
     * @param  array<string, string>  $facts  public, non-sensitive facts shown on the verify page
     */
    public function __construct(
        /** e.g. "membership_certificate", "petition_certificate", "benefit_voucher". */
        public string $kind,
        public string $title,
        public bool $valid,
        public array $facts = [],
    ) {}
}
