<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Support;

use Domain\Network\Opportunities\OpportunityRules;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Database\Eloquent\Builder;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\OpportunityRecord;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\OpportunityResponseRecord;

/**
 * The read-side policy for opportunities: what a member may list, open or
 * manage. Everything they may not know exists is a 404.
 */
final class OpportunityAccess
{
    public function __construct(
        private readonly PairRelations $pairs,
        private readonly OpportunityRules $rules,
    ) {}

    /**
     * Opportunities the viewer may see: their own, plus open postings by members
     * they are not blocked with (connections-only postings need a connection).
     *
     * @return Builder<OpportunityRecord>
     */
    public function visibleTo(int $viewerId): Builder
    {
        return OpportunityRecord::query()->where(function (Builder $w) use ($viewerId): void {
            $w->where('opportunities.member_id', $viewerId)
                ->orWhere(function (Builder $o) use ($viewerId): void {
                    $o->where('opportunities.status', OpportunityRules::STATUS_OPEN);
                    $this->pairs->excludeBlocked($o, 'opportunities.member_id', $viewerId);
                    $o->where(fn (Builder $v) => $v
                        ->where('opportunities.visibility', OpportunityRules::VISIBILITY_MEMBERS)
                        ->orWhereExists(fn ($q) => $this->pairs->connectedTo($q, 'opportunities.member_id', $viewerId)));
                });
        });
    }

    /** Opens one opportunity for the viewer, or 404. */
    public function viewable(int $viewerId, int $id): OpportunityRecord
    {
        $record = OpportunityRecord::query()->find($id);
        if ($record === null) {
            throw RuleViolation::notFound('Opportunity not found.');
        }

        $ownerId = (int) $record->member_id;
        $blocked = $ownerId !== $viewerId && $this->pairs->blocked($ownerId, $viewerId);
        $responded = ! $blocked && $ownerId !== $viewerId && OpportunityResponseRecord::query()
            ->where('opportunity_id', $id)->where('responder_id', $viewerId)->exists();

        $visible = $this->rules->canView(
            ownerId: $ownerId,
            viewerId: $viewerId,
            status: $record->status,
            visibility: $record->visibility,
            blocked: $blocked,
            connected: ! $blocked && $ownerId !== $viewerId && $record->visibility === OpportunityRules::VISIBILITY_CONNECTIONS
                && $this->pairs->connected($ownerId, $viewerId),
            responded: $responded,
        );

        if (! $visible) {
            throw RuleViolation::notFound('Opportunity not found.');
        }

        return $record;
    }

    /** The viewer's own opportunity, locked for update when asked, or 404. */
    public function owned(int $viewerId, int $id, bool $lock = false): OpportunityRecord
    {
        $query = OpportunityRecord::query()->whereKey($id)->where('member_id', $viewerId);
        $record = ($lock ? $query->lockForUpdate() : $query)->first();

        return $record ?? throw RuleViolation::notFound('Opportunity not found.');
    }
}
