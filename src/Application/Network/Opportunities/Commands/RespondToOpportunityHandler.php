<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Commands;

use App\Models\MemberProfile;
use Application\Network\Opportunities\Support\OpportunityAccess;
use Application\Network\Opportunities\Support\OpportunityMatching;
use Application\Network\Support\ViewerStatus;
use DateTimeImmutable;
use Domain\Network\Opportunities\Events\OpportunityResponded;
use Domain\Network\Opportunities\OpportunityRules;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\OpportunityRecord;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\OpportunityResponseRecord;
use Shared\Outbox\Outbox;

final class RespondToOpportunityHandler
{
    public function __construct(
        private readonly ViewerStatus $viewers,
        private readonly OpportunityAccess $access,
        private readonly OpportunityRules $rules,
        private readonly OpportunityMatching $matching,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(RespondToOpportunity $command): int
    {
        $this->viewers->requireNetworkAccess($command->responderId);

        // Visibility first (404 across blocks / for hidden postings), then lock the row.
        $this->access->viewable($command->responderId, $command->opportunityId);
        $opportunity = OpportunityRecord::query()->lockForUpdate()->findOrFail($command->opportunityId);

        $already = OpportunityResponseRecord::query()
            ->where('opportunity_id', $opportunity->id)->where('responder_id', $command->responderId)->exists();

        $this->rules->assertCanRespond(
            ownerId: (int) $opportunity->member_id,
            viewerId: $command->responderId,
            status: $opportunity->status,
            deadline: $opportunity->deadline !== null ? DateTimeImmutable::createFromInterface($opportunity->deadline) : null,
            now: now()->toDateTimeImmutable(),
            alreadyResponded: $already,
        );

        $score = $this->matching->score($opportunity, MemberProfile::query()->where('user_id', $command->responderId)->first())['score'];

        $response = OpportunityResponseRecord::query()->create([
            'opportunity_id' => $opportunity->id,
            'responder_id' => $command->responderId,
            'message' => trim($command->message),
            'status' => 'pending',
            'match_score' => $score,
        ]);

        $this->outbox->record(new OpportunityResponded((int) $response->id, (int) $opportunity->id, (int) $opportunity->member_id, $command->responderId));

        return (int) $response->id;
    }
}
