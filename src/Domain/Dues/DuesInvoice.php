<?php

declare(strict_types=1);

namespace Domain\Dues;

use DateTimeImmutable;
use Domain\Dues\Events\DuesInvoiceIssued;
use Domain\Dues\Events\DuesInvoicePaid;
use Domain\Dues\Events\DuesInvoiceWaived;
use Domain\Shared\Concerns\RecordsDomainEvents;
use Domain\Shared\Exceptions\RuleViolation;

/**
 * A member's yearly dues invoice. Status moves issued -> paid | waived and never back.
 * "Overdue" is derived: still issued after the due date; past the grace date it
 * costs the member their good standing.
 */
final class DuesInvoice
{
    use RecordsDomainEvents;

    public const ISSUED = 'issued';

    public const PAID = 'paid';

    public const WAIVED = 'waived';

    public const STATUSES = [self::ISSUED, self::PAID, self::WAIVED];

    /** @var list<array{from: ?string, to: string, actor: ?int, reason: ?string}> */
    private array $transitions = [];

    public function __construct(
        private ?int $id,
        public readonly string $number,
        public readonly int $userId,
        public readonly ?int $companyId,
        public readonly ?int $scheduleId,
        public readonly int $year,
        public readonly string $tierSlug,
        public readonly int $amountMinor,
        public readonly string $currency,
        private string $status,
        public readonly DateTimeImmutable $dueDate,
        public readonly DateTimeImmutable $graceUntil,
        public readonly DateTimeImmutable $issuedAt,
        private ?DateTimeImmutable $paidAt = null,
        private ?string $intentId = null,
        private ?int $waivedBy = null,
        private ?string $waivedReason = null,
    ) {}

    public static function issue(
        string $number,
        int $userId,
        ?int $companyId,
        DuesSchedule $schedule,
        DateTimeImmutable $now,
    ): self {
        if ($schedule->amountMinor <= 0) {
            throw RuleViolation::invalid('The dues amount must be positive.', 'amount_minor');
        }

        $invoice = new self(
            id: null,
            number: $number,
            userId: $userId,
            companyId: $companyId,
            scheduleId: $schedule->id,
            year: $schedule->year,
            tierSlug: $schedule->tierSlug,
            amountMinor: $schedule->amountMinor,
            currency: $schedule->currency,
            status: self::ISSUED,
            dueDate: $schedule->dueDate,
            graceUntil: $schedule->graceUntil(),
            issuedAt: $now,
        );

        $invoice->transitions[] = ['from' => null, 'to' => self::ISSUED, 'actor' => null, 'reason' => null];
        $invoice->recordThat(fn () => new DuesInvoiceIssued((string) $invoice->id, null, [
            'invoice_id' => (string) $invoice->id,
            'member_id' => $invoice->userId,
            'company_id' => $invoice->companyId,
            'year' => $invoice->year,
            'amount_minor' => $invoice->amountMinor,
            'currency' => $invoice->currency,
            'due_date' => $invoice->dueDate->format('Y-m-d'),
        ]));

        return $invoice;
    }

    /** Payment can only start on an open invoice. */
    public function assertPayable(): void
    {
        if ($this->status !== self::ISSUED) {
            throw RuleViolation::conflict('This invoice is already '.$this->status.'.', 'invoice');
        }
    }

    public function attachIntent(string $intentId): void
    {
        $this->assertPayable();
        $this->intentId = $intentId;
    }

    /**
     * A succeeded payment settles the invoice. Returns false when this exact payment was
     * already applied (duplicate delivery).
     */
    public function markPaid(string $intentId, int $amountMinor, string $currency, DateTimeImmutable $paidAt): bool
    {
        if ($this->status === self::PAID && $this->intentId === $intentId) {
            return false;
        }

        $this->assertPayable();

        if ($currency !== $this->currency || $amountMinor < $this->amountMinor) {
            throw RuleViolation::invalid('The payment does not cover this invoice.', 'amount_minor');
        }

        $this->transitions[] = ['from' => $this->status, 'to' => self::PAID, 'actor' => null, 'reason' => 'payment '.$intentId];
        $this->status = self::PAID;
        $this->intentId = $intentId;
        $this->paidAt = $paidAt;

        $this->recordThat(fn () => new DuesInvoicePaid((string) $this->id, null, [
            'invoice_id' => (string) $this->id,
            'member_id' => $this->userId,
            'company_id' => $this->companyId,
            'amount_minor' => $this->amountMinor,
            'currency' => $this->currency,
            'intent_id' => $intentId,
            'paid_at' => $paidAt->format(DATE_ATOM),
        ]));

        return true;
    }

    /** Staff forgive an open invoice; a reason is mandatory for the audit trail. */
    public function waive(int $adminId, string $reason): void
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw RuleViolation::invalid('Give a reason of at least 5 characters for waiving dues.', 'reason');
        }

        $this->assertPayable();

        $this->transitions[] = ['from' => $this->status, 'to' => self::WAIVED, 'actor' => $adminId, 'reason' => $reason];
        $this->status = self::WAIVED;
        $this->waivedBy = $adminId;
        $this->waivedReason = $reason;

        $this->recordThat(fn () => new DuesInvoiceWaived((string) $this->id, (string) $adminId, [
            'invoice_id' => (string) $this->id,
            'member_id' => $this->userId,
            'company_id' => $this->companyId,
            'amount_minor' => $this->amountMinor,
            'currency' => $this->currency,
            'reason' => $reason,
            'waived_by' => $adminId,
        ]));
    }

    public function isOverdue(DateTimeImmutable $today): bool
    {
        return $this->status === self::ISSUED && $today->format('Y-m-d') > $this->dueDate->format('Y-m-d');
    }

    public function isBeyondGrace(DateTimeImmutable $today): bool
    {
        return $this->status === self::ISSUED && $today->format('Y-m-d') > $this->graceUntil->format('Y-m-d');
    }

    /** @return list<array{from: ?string, to: string, actor: ?int, reason: ?string}> */
    public function releaseTransitions(): array
    {
        $t = $this->transitions;
        $this->transitions = [];

        return $t;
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

    public function paidAt(): ?DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function intentId(): ?string
    {
        return $this->intentId;
    }

    public function waivedBy(): ?int
    {
        return $this->waivedBy;
    }

    public function waivedReason(): ?string
    {
        return $this->waivedReason;
    }
}
