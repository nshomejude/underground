<?php

declare(strict_types=1);

namespace Tests\Feature\Proposals;

use Application\Governance\Proposals\Commands\PromoteProposal;
use Application\Governance\Proposals\Commands\ReviewProposal;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Infrastructure\Governance\Proposals\Listeners\NotifyProposalParticipants;
use Infrastructure\Governance\Proposals\ProposalNotification;
use Shared\Events\OutboxEventPublished;
use Shared\Outbox\StoredEvent;

final class ProposalNotificationsTest extends ProposalTestCase
{
    public function test_the_listener_is_queued_on_the_outbox_queue(): void
    {
        $listener = new NotifyProposalParticipants;

        $this->assertInstanceOf(ShouldQueue::class, $listener);
        $this->assertSame('outbox', $listener->queue);
        $this->assertInstanceOf(ShouldQueue::class, new ProposalNotification('x', 1, 't', 's', 'l', 'u'));
    }

    public function test_staff_author_and_supporters_are_told_once_per_event(): void
    {
        Notification::fake();
        $admin = $this->staff();
        $author = $this->voter('Author');
        $supporter = $this->voter('Supporter');

        $id = $this->submittedProposal($author);
        $this->support($id, $supporter);
        $this->bus()->dispatch(new ReviewProposal($id, $admin->id, 'accept'));
        $this->bus()->dispatch(new PromoteProposal($id, $admin->id));

        $this->relay();
        $this->relay(); // at-least-once delivery: a replay sends nothing new

        $stages = fn ($user) => Notification::sent($user, ProposalNotification::class)->pluck('stage')->sort()->values()->all();

        $this->assertSame(['submitted'], $stages($admin));
        $this->assertSame(['promoted', 'reviewed'], $stages($author));
        $this->assertSame(['promoted'], $stages($supporter));
    }

    private function relay(): void
    {
        $listener = $this->app->make(NotifyProposalParticipants::class);

        foreach (DB::table('outbox_events')->orderBy('occurred_at')->get() as $row) {
            $listener->handle(new OutboxEventPublished(new StoredEvent(
                (string) $row->id, (string) $row->type, (int) $row->version, (string) $row->aggregate_type, (string) $row->aggregate_id,
                $row->actor_id, json_decode((string) $row->payload, true), new \DateTimeImmutable((string) $row->occurred_at),
            )));
        }
    }
}
