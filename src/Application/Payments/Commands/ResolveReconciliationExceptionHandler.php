<?php

declare(strict_types=1);

namespace Application\Payments\Commands;

use Application\Payments\Support\PaymentPolicy;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;

final readonly class ResolveReconciliationExceptionHandler
{
    public function __construct(private PaymentPolicy $policy) {}

    public function __invoke(ResolveReconciliationException $command): void
    {
        $this->policy->authorizeFinance((string) $command->actorId);

        $note = trim($command->note);
        if ($note === '') {
            throw RuleViolation::invalid('Say how the exception was resolved.', 'note');
        }

        $row = DB::table('reconciliation_exceptions')->where('id', $command->exceptionId)->lockForUpdate()->first()
            ?? throw RuleViolation::notFound('Exception not found.');

        if ($row->status !== 'open') {
            throw RuleViolation::conflict('This exception is already resolved.');
        }

        DB::table('reconciliation_exceptions')->where('id', $command->exceptionId)->update([
            'status' => 'resolved',
            'resolved_by' => $command->actorId,
            'resolution_note' => mb_substr($note, 0, 1000),
            'resolved_at' => now(),
            'updated_at' => now(),
        ]);

        if ($row->intent_id !== null) {
            DB::table('payment_status_history')->insert([
                'intent_id' => $row->intent_id,
                'from_status' => null,
                'to_status' => 'reconciled',
                'reason' => mb_substr("Exception {$row->kind} resolved: {$note}", 0, 500),
                'actor_id' => (string) $command->actorId,
                'created_at' => now(),
            ]);
        }
    }
}
