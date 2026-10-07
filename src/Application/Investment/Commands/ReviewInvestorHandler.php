<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

use Application\Investment\Support\InvestmentAccess;
use Domain\Investment\Events\InvestmentEvent;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Investment\Models\InvestorProfile;
use Shared\Outbox\Outbox;

final class ReviewInvestorHandler
{
    public function __construct(
        private readonly InvestmentAccess $access,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(ReviewInvestor $command): void
    {
        $this->access->adminOnly($command->actorId);

        $profile = InvestorProfile::query()->where('user_id', $command->userId)->lockForUpdate()->first()
            ?? throw RuleViolation::notFound('No investor application for this user.');

        $status = $command->approve ? 'approved' : 'rejected';
        $profile->forceFill(['status' => $status, 'reviewed_by' => $command->actorId, 'reviewed_at' => now(), 'review_note' => $command->note])->save();

        $this->access->log(null, $command->actorId, 'investor.'.$status, 'user', $command->userId, $command->note);
        $this->outbox->record(InvestmentEvent::investorReviewed($command->userId, $status, $command->actorId));
    }
}
