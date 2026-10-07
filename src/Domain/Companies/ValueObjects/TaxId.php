<?php

declare(strict_types=1);

namespace Domain\Companies\ValueObjects;

use Domain\Shared\Exceptions\RuleViolation;

/** Cameroon NIU (numéro d'identifiant unique): a letter, 12 digits and a check letter, e.g. M041200012345A. */
final readonly class TaxId
{
    private function __construct(public string $value) {}

    public static function fromString(string $raw): self
    {
        $value = strtoupper(preg_replace('/[\s.-]+/', '', $raw) ?? '');

        if (preg_match('/^[A-Z]\d{12}[A-Z]$/', $value) !== 1) {
            throw RuleViolation::invalid('The NIU must be a letter, 12 digits and a letter (e.g. M041200012345A).', 'tax_id');
        }

        return new self($value);
    }

    public function last4(): string
    {
        return substr($this->value, -4);
    }
}
