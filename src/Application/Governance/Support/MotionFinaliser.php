<?php

declare(strict_types=1);

namespace Application\Governance\Support;

use Domain\Governance\Events\MotionClosed;
use Domain\Governance\Repositories\MotionRepository;
use Domain\Governance\Services\MotionNarrative;
use Domain\Governance\Services\TallyCalculator;
use Domain\Governance\ValueObjects\MotionStatus;
use Shared\Outbox\Outbox;

/** Ends voting: tallies the ballots, stores the outcome and announces it. */
final readonly class MotionFinaliser
{
    public function __construct(
        private MotionRepository $motions,
        private TallyCalculator $tally,
        private Outbox $outbox,
    ) {}

    /**
     * @param  array<string, mixed>  $extra  e.g. closed_early and reason
     * @return bool false when the motion was no longer open (another process closed it first)
     */
    public function finalise(int $motionId, ?int $actorId, array $extra): bool
    {
        $locked = $this->motions->snapshot($motionId, forUpdate: true);

        if ($locked === null || $locked->status !== MotionStatus::OPEN) {
            return false;
        }

        $tally = $this->tally->tally($locked, $this->motions->ballots($motionId));
        $closedAt = now();
        $status = match ($tally['outcome']) {
            'passed' => MotionStatus::PASSED,
            'rejected' => MotionStatus::REJECTED,
            default => MotionStatus::CLOSED,
        };

        $this->motions->update($motionId, [
            'status' => $status,
            'outcome' => $tally['outcome'],
            'closed_at' => $closedAt,
            'closed_notified_at' => $closedAt,
            'result' => $tally + $extra + [
                'statement' => MotionNarrative::statement($tally),
                'closed_at' => $closedAt->toIso8601String(),
            ],
        ]);

        $this->motions->log($motionId, 'closed', $actorId, ['outcome' => $tally['outcome'], 'voters' => $tally['voters']] + $extra);

        $this->outbox->record(new MotionClosed(
            motionId: $motionId,
            actorUserId: $actorId,
            status: $status,
            outcome: $tally['outcome'],
            voters: $tally['voters'],
            closedEarly: (bool) ($extra['closed_early'] ?? false),
            closedAt: $closedAt->toIso8601String(),
        ));

        return true;
    }
}
