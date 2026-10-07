<?php

declare(strict_types=1);

namespace Application\Accounting\Services;

use Domain\Accounting\Events\AccountingEvent;
use Illuminate\Support\Facades\DB;
use Shared\Bus\Actor;
use Shared\Outbox\Outbox;

/** Audit trail for every finance-admin mutation: a ledger_audit history row plus an outbox event. */
final class FinanceAudit
{
    public function __construct(private readonly Outbox $outbox) {}

    /** @param array<string, mixed> $data */
    public function record(string $action, string $subjectType, string|int $subjectId, array $data = []): void
    {
        $actor = Actor::id();

        DB::table('ledger_audit')->insert([
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => (string) $subjectId,
            'actor_id' => $actor === null ? null : (int) $actor,
            'data' => json_encode($data, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);

        $this->outbox->record(AccountingEvent::audited($action, $subjectType, (string) $subjectId, $actor));
    }
}
