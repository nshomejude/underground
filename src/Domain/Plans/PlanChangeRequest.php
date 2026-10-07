<?php

declare(strict_types=1);

namespace Domain\Plans;

use DateTimeImmutable;
use Domain\Plans\Events\PlanChangeDecided;
use Domain\Plans\Events\PlanChangeRequested;
use Domain\Shared\Concerns\RecordsDomainEvents;
use Domain\Shared\Exceptions\RuleViolation;

/**
 * A member's request to move to another plan. No payment happens: it is a note
 * to staff, who approve (which upgrades the member) or decline it.
 */
final class PlanChangeRequest
{
    use RecordsDomainEvents;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const DECLINED = 'declined';

    public const WITHDRAWN = 'withdrawn';

    public function __construct(
        private ?int $id,
        public readonly int $userId,
        public readonly ?int $fromPlanId,
        public readonly int $toPlanId,
        private string $status,
        public readonly ?int $amountCents,
        public readonly ?string $note,
        private ?int $reviewedBy = null,
        private ?DateTimeImmutable $reviewedAt = null,
        private ?string $responseNote = null,
        private ?DateTimeImmutable $appliedAt = null,
    ) {}

    public static function request(int $userId, ?Plan $from, Plan $to, ?int $amountCents, ?string $note): self
    {
        $request = new self(
            id: null,
            userId: $userId,
            fromPlanId: $from?->id,
            toPlanId: $to->id,
            status: self::PENDING,
            amountCents: $amountCents,
            note: self::clean($note),
        );

        $request->recordThat(static fn () => new PlanChangeRequested(
            requestId: (int) $request->id,
            userId: $userId,
            fromPlanId: $from?->id,
            toPlanId: $to->id,
            amountCents: $amountCents,
        ));

        return $request;
    }

    /** Staff's decision. Approving only records intent; the handler then applies the upgrade and calls markApplied(). */
    public function decide(int $reviewerId, bool $approve, ?string $responseNote, DateTimeImmutable $at): void
    {
        if (! $this->isPending()) {
            throw RuleViolation::conflict('This request has already been closed.', 'response_note');
        }

        $this->status = $approve ? self::APPROVED : self::DECLINED;
        $this->reviewedBy = $reviewerId;
        $this->reviewedAt = $at;
        $this->responseNote = self::clean($responseNote);
    }

    /** A successful online payment approves the request without a staff reviewer. */
    public function approveAfterPayment(DateTimeImmutable $at): void
    {
        if (! $this->isPending()) {
            throw RuleViolation::conflict('This request has already been closed.', 'response_note');
        }

        $this->status = self::APPROVED;
        $this->reviewedAt = $at;
        $this->responseNote = 'Approved automatically after online payment.';
    }

    /** Records that the approved upgrade reached the member's membership, and announces the decision. */
    public function concludeDecision(bool $applied, DateTimeImmutable $at): void
    {
        if ($applied) {
            $this->appliedAt = $at;
        }

        $this->recordThat(fn () => new PlanChangeDecided(
            requestId: (int) $this->id,
            userId: $this->userId,
            reviewerId: (int) $this->reviewedBy,
            decision: $this->status,
            applied: $applied,
        ));
    }

    /** The member takes back a request that is still waiting. Anything else is left alone. */
    public function withdraw(): void
    {
        if ($this->isPending()) {
            $this->status = self::WITHDRAWN;
        }
    }

    public function assignId(int $id): void
    {
        $this->id = $id;
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function status(): string
    {
        return $this->status;
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    public function reviewedBy(): ?int
    {
        return $this->reviewedBy;
    }

    public function reviewedAt(): ?DateTimeImmutable
    {
        return $this->reviewedAt;
    }

    public function responseNote(): ?string
    {
        return $this->responseNote;
    }

    public function appliedAt(): ?DateTimeImmutable
    {
        return $this->appliedAt;
    }

    private static function clean(?string $text): ?string
    {
        return $text !== null && trim($text) !== '' ? trim($text) : null;
    }
}
