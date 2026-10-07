<?php

declare(strict_types=1);

namespace Infrastructure\Governance\Proposals\Listeners;

use App\Models\User;
use Domain\Governance\Proposals\Events\ProposalEvent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Infrastructure\Governance\Proposals\Models\ProposalRecord;
use Infrastructure\Governance\Proposals\ProposalNotification;
use Shared\Events\OutboxEventPublished;
use Shared\Outbox\IdempotentListener;
use Shared\Outbox\StoredEvent;

/**
 * Queued on `outbox`, idempotent per event: staff hear about new and review-ready proposals; the author
 * hears the secretariat's decision; author and supporters hear when it is put to the vote.
 */
final class NotifyProposalParticipants implements ShouldQueue
{
    use IdempotentListener;

    public string $queue = 'outbox';

    private const TYPES = [ProposalEvent::SUBMITTED, ProposalEvent::REVIEW_REQUESTED, ProposalEvent::REVIEWED, ProposalEvent::PROMOTED];

    public function handle(OutboxEventPublished $published): void
    {
        if (! in_array($published->event->type(), self::TYPES, true)) {
            return;
        }

        $this->once($published, function (StoredEvent $event): void {
            $proposal = ProposalRecord::query()->find((int) ($event->payload()['proposal_id'] ?? 0));
            if ($proposal === null) {
                return;
            }

            $memberUrl = route('proposals.show', $proposal->id);
            $adminUrl = route('admin.proposals.show', $proposal->id);
            $title = (string) $proposal->title;

            match ($event->type()) {
                ProposalEvent::SUBMITTED => $this->staff(new ProposalNotification('submitted', $proposal->id, $title,
                    'New member proposal: '.$title, 'A member submitted a proposal; it is now gathering support.', $adminUrl)),
                ProposalEvent::REVIEW_REQUESTED => $this->staff(new ProposalNotification('review_requested', $proposal->id, $title,
                    'Proposal ready for review: '.$title, "The proposal reached {$proposal->supporters_count} supporters and awaits secretariat review.", $adminUrl)),
                ProposalEvent::REVIEWED => $proposal->author?->notify(new ProposalNotification('reviewed', $proposal->id, $title,
                    'Your proposal was reviewed: '.$proposal->statusEnum()->label(),
                    'The secretariat marked your proposal "'.$proposal->statusEnum()->label().'".'.($proposal->review_note ? ' Note: '.$proposal->review_note : ''), $memberUrl)),
                ProposalEvent::PROMOTED => $this->authorAndSupporters($proposal, new ProposalNotification('promoted', $proposal->id, $title,
                    'Proposal put to the vote: '.$title, 'The proposal has become a motion for the membership to vote on.', $memberUrl)),
                default => null,
            };
        });
    }

    private function staff(ProposalNotification $notification): void
    {
        User::query()->where('is_admin', true)->orderBy('id')->each(fn (User $u) => $u->notify($notification));
    }

    private function authorAndSupporters(ProposalRecord $proposal, ProposalNotification $notification): void
    {
        $ids = $proposal->supports()->pluck('user_id')->push($proposal->author_id)->unique();

        User::query()->whereIn('id', $ids)->orderBy('id')->each(fn (User $u) => $u->notify($notification));
    }
}
