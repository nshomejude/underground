<?php

declare(strict_types=1);

namespace Domain\Benefits;

/** Whether a member may claim a benefit now, and if not, why (a stable code plus a sentence). */
final readonly class Eligibility
{
    private function __construct(
        public bool $eligible,
        public ?string $reason,
        public ?string $message,
    ) {}

    public static function yes(): self
    {
        return new self(true, null, null);
    }

    public static function no(string $reason, string $message): self
    {
        return new self(false, $reason, $message);
    }
}
