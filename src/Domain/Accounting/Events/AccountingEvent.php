<?php

declare(strict_types=1);

namespace Domain\Accounting\Events;

use DateTimeImmutable;
use Illuminate\Support\Str;
use Shared\Events\DomainEvent;

/**
 * Accounting outbox events:
 *  - accounting.entry.posted.v1: entry_id, journal, total_minor, currency, source_type, source_id
 *  - accounting.period.closed.v1: period_id, year, month
 *  - accounting.audit.recorded.v1: action, subject_type, subject_id (manual admin mutations)
 */
final class AccountingEvent implements DomainEvent
{
    private readonly string $uuid;

    private readonly DateTimeImmutable $occurredAt;

    /** @param array<string, mixed> $payload */
    private function __construct(
        private readonly string $type,
        private readonly string $aggregateType,
        private readonly string $aggregateId,
        private readonly ?string $actorId,
        private readonly array $payload,
    ) {
        $this->uuid = (string) Str::uuid();
        $this->occurredAt = new DateTimeImmutable;
    }

    public static function entryPosted(int $entryId, string $journal, int $totalMinor, string $currency, string $sourceType, string $sourceId, ?string $actorId): self
    {
        return new self('accounting.entry.posted.v1', 'journal_entry', (string) $entryId, $actorId, [
            'entry_id' => (string) $entryId,
            'journal' => $journal,
            'total_minor' => $totalMinor,
            'currency' => $currency,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
        ]);
    }

    public static function periodClosed(int $periodId, int $year, int $month, ?string $actorId): self
    {
        return new self('accounting.period.closed.v1', 'fiscal_period', (string) $periodId, $actorId, [
            'period_id' => (string) $periodId, 'year' => $year, 'month' => $month,
        ]);
    }

    public static function audited(string $action, string $subjectType, string $subjectId, ?string $actorId): self
    {
        return new self('accounting.audit.recorded.v1', $subjectType, $subjectId, $actorId, [
            'action' => $action, 'subject_type' => $subjectType, 'subject_id' => $subjectId,
        ]);
    }

    public function uuid(): string
    {
        return $this->uuid;
    }

    public function type(): string
    {
        return $this->type;
    }

    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function aggregateType(): string
    {
        return $this->aggregateType;
    }

    public function aggregateId(): string
    {
        return $this->aggregateId;
    }

    public function actorId(): ?string
    {
        return $this->actorId;
    }

    public function payload(): array
    {
        return $this->payload;
    }
}
