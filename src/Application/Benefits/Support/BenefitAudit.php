<?php

declare(strict_types=1);

namespace Application\Benefits\Support;

use Domain\Benefits\Events\BenefitChanged;
use Illuminate\Support\Facades\DB;
use Shared\Outbox\Outbox;

/** Every admin mutation in the Benefits context: an outbox event plus a benefit_history row (same transaction). */
final class BenefitAudit
{
    public function __construct(private readonly Outbox $outbox) {}

    /** @param array<string, mixed> $changes */
    public function record(string $subject, string $action, int $subjectId, ?int $actorId, array $changes = []): void
    {
        $this->outbox->record(BenefitChanged::of($subject, $action, $subjectId, $actorId, $changes));

        DB::table('benefit_history')->insert([
            'subject_type' => $subject,
            'subject_id' => $subjectId,
            'actor_id' => $actorId,
            'action' => $action,
            'details' => json_encode($changes, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}
