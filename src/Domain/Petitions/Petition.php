<?php

declare(strict_types=1);

namespace Domain\Petitions;

use DateTimeImmutable;
use Domain\Shared\Exceptions\RuleViolation;

/**
 * The petition lifecycle rules. Persistence maps a row to this aggregate, asks it to
 * transition, then writes the new state back (inside the command's transaction, row locked).
 */
final class Petition
{
    public const MIN_GOAL = 1;

    public const MAX_GOAL = 1_000_000;

    public function __construct(
        public readonly int $id,
        public readonly int $createdBy,
        private PetitionStatus $status,
        public readonly int $signatureGoal,
        public readonly DateTimeImmutable $closesAt,
        private int $signatures = 0,
        private ?PetitionOutcome $outcome = null,
    ) {}

    public static function assertValidGoalAndDeadline(int $goal, DateTimeImmutable $closesAt, DateTimeImmutable $now): void
    {
        if ($goal < self::MIN_GOAL || $goal > self::MAX_GOAL) {
            throw RuleViolation::invalid('The signature goal must be between 1 and 1,000,000.', 'signature_goal');
        }

        if ($closesAt <= $now->modify('+1 day')) {
            throw RuleViolation::invalid('The deadline must be at least one day away.', 'closes_at');
        }

        if ($closesAt > $now->modify('+1 year')) {
            throw RuleViolation::invalid('The deadline must be within one year.', 'closes_at');
        }
    }

    public function status(): PetitionStatus
    {
        return $this->status;
    }

    public function outcome(): ?PetitionOutcome
    {
        return $this->outcome;
    }

    public function signatures(): int
    {
        return $this->signatures;
    }

    public function approve(DateTimeImmutable $now): void
    {
        $this->require(PetitionStatus::Draft, 'Only a petition awaiting moderation can be approved.');

        if ($this->closesAt <= $now) {
            throw RuleViolation::conflict('The deadline has passed; ask the author for a new one.');
        }

        $this->status = PetitionStatus::Open;
    }

    public function reject(): void
    {
        $this->require(PetitionStatus::Draft, 'Only a petition awaiting moderation can be rejected.');
        $this->status = PetitionStatus::Rejected;
    }

    public function assertSignable(DateTimeImmutable $now): void
    {
        if ($this->status !== PetitionStatus::Open || $this->closesAt <= $now) {
            throw RuleViolation::conflict('This petition is not open for signatures.');
        }
    }

    public function recordSignature(DateTimeImmutable $now): void
    {
        $this->assertSignable($now);
        $this->signatures++;
    }

    public function removeSignature(DateTimeImmutable $now): void
    {
        $this->assertSignable($now);
        $this->signatures = max(0, $this->signatures - 1);
    }

    /** Closes the petition and decides the outcome against the goal. */
    public function close(): PetitionOutcome
    {
        $this->require(PetitionStatus::Open, 'Only an open petition can be closed.');
        $this->status = PetitionStatus::Closed;

        return $this->outcome = PetitionOutcome::for($this->signatures, $this->signatureGoal);
    }

    public function isDue(DateTimeImmutable $now): bool
    {
        return $this->status === PetitionStatus::Open && $this->closesAt <= $now;
    }

    public function deliver(): void
    {
        $this->require(PetitionStatus::Closed, 'Only a closed petition can be delivered.');

        if ($this->outcome !== PetitionOutcome::Succeeded) {
            throw RuleViolation::conflict('Only a petition that reached its goal can be delivered.');
        }

        $this->status = PetitionStatus::Delivered;
    }

    /** A record certificate exists once the petition succeeded (closed or delivered). */
    public function isCertifiable(): bool
    {
        return in_array($this->status, [PetitionStatus::Closed, PetitionStatus::Delivered], true)
            && $this->outcome === PetitionOutcome::Succeeded;
    }

    private function require(PetitionStatus $expected, string $message): void
    {
        if ($this->status !== $expected) {
            throw RuleViolation::conflict($message);
        }
    }
}
