<?php

declare(strict_types=1);

namespace Application\Verification\Queries;

/** none|draft|submitted|in_review|approved|rejected|expired for each kind. */
final readonly class VerificationStatusView
{
    public function __construct(
        public string $identity,
        public string $company,
        public ?string $identityExpiresAt = null,
        public ?string $companyExpiresAt = null,
    ) {}

    /** @return array{identity: string, company: string} */
    public function toArray(): array
    {
        return ['identity' => $this->identity, 'company' => $this->company];
    }

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return [
            'identity' => ['status' => $this->identity, 'verified' => $this->identity === 'approved', 'expires_at' => $this->identityExpiresAt],
            'company' => ['status' => $this->company, 'verified' => $this->company === 'approved', 'expires_at' => $this->companyExpiresAt],
        ];
    }
}
