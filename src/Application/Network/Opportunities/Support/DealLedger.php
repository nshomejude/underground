<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Support;

use Domain\Network\Opportunities\DealStage;
use Domain\Network\Opportunities\Events\OpportunityStageChanged;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\DealRecord;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\DealStageChangeRecord;
use Shared\Outbox\Outbox;

/** Opens deals and moves them along, writing the history row and the event in the same transaction. */
final class DealLedger
{
    public function __construct(private readonly Outbox $outbox) {}

    public function open(
        int $ownerId,
        int $counterpartyId,
        string $title,
        DealStage $stage,
        ?int $valueMinor,
        string $currency,
        ?int $connectionId,
        ?int $opportunityId,
    ): DealRecord {
        $deal = DealRecord::query()->create([
            'owner_id' => $ownerId,
            'counterparty_id' => $counterpartyId,
            'connection_id' => $connectionId,
            'opportunity_id' => $opportunityId,
            'title' => trim($title),
            'stage' => $stage->value,
            'value_minor' => $valueMinor,
            'currency' => strtoupper($currency),
        ]);

        $this->history($deal, $ownerId, null, $stage);

        return $deal;
    }

    public function move(DealRecord $deal, int $actorId, DealStage $to, ?int $valueMinor, ?string $lostReason): void
    {
        $from = DealStage::from($deal->stage);
        $from->assertCanMoveTo($to, $valueMinor ?? $deal->value_minor, $lostReason);

        $deal->forceFill([
            'stage' => $to->value,
            'value_minor' => $valueMinor ?? $deal->value_minor,
            'lost_reason' => $to === DealStage::Lost ? trim((string) $lostReason) : null,
            'closed_at' => $to->isClosed() ? now() : null,
        ])->save();

        $this->history($deal, $actorId, $from, $to);
    }

    private function history(DealRecord $deal, int $actorId, ?DealStage $from, DealStage $to): void
    {
        DealStageChangeRecord::query()->create([
            'deal_id' => $deal->id,
            'changed_by' => $actorId,
            'from_stage' => $from?->value,
            'to_stage' => $to->value,
            'value_minor' => $deal->value_minor,
            'currency' => $deal->currency,
            'changed_at' => now(),
        ]);

        $this->outbox->record(new OpportunityStageChanged(
            dealId: (int) $deal->id,
            opportunityId: $deal->opportunity_id === null ? null : (int) $deal->opportunity_id,
            memberId: $actorId,
            counterpartyId: $actorId === (int) $deal->owner_id ? (int) $deal->counterparty_id : (int) $deal->owner_id,
            from: $from?->value,
            to: $to->value,
            valueMinor: $deal->value_minor,
            currency: $deal->value_minor === null ? null : $deal->currency,
        ));
    }
}
