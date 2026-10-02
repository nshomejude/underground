<?php

declare(strict_types=1);

namespace Tests\Unit\Governance;

use Domain\Governance\Events\MotionClosed;
use Domain\Governance\Events\MotionOpened;
use Domain\Governance\Events\VoteCast;
use Domain\Messaging\Events\MessageReported;
use Domain\Messaging\Events\MessageSent;
use PHPUnit\Framework\TestCase;

final class GovernanceEventsTest extends TestCase
{
    public function test_event_types_are_versioned(): void
    {
        $this->assertSame('governance.motion.opened.v1', (new MotionOpened(1, 2, 'T', 'decision', 1, false, 'a', 'b'))->type());
        $this->assertSame('governance.vote.cast.v1', (new VoteCast(1, false, 5, 'For', false, 1))->type());
        $this->assertSame('governance.motion.closed.v1', (new MotionClosed(1, null, 'passed', 'passed', 3, false, 'c'))->type());
        $this->assertSame('messaging.message.sent.v1', (new MessageSent(1, 2, 3, 4, 'x', 5))->type());
        $this->assertSame('messaging.message.reported.v1', (new MessageReported(1, 2, 3, 4, true))->type());
    }

    public function test_an_open_ballot_names_the_voter_and_choice(): void
    {
        $event = new VoteCast(motionId: 7, anonymous: false, voterId: 5, choice: 'For', changed: false, votesTotal: 3);

        $this->assertSame('5', $event->actorId());
        $this->assertSame(['motion_id' => 7, 'anonymous' => false, 'changed' => false, 'votes_total' => 3, 'voter_id' => 5, 'choice' => 'For'], $event->payload());
    }

    public function test_an_anonymous_ballot_event_carries_neither_voter_nor_choice(): void
    {
        $event = new VoteCast(motionId: 7, anonymous: true, voterId: 5, choice: 'Against', changed: true, votesTotal: 4);

        $this->assertNull($event->actorId());
        $this->assertSame(['motion_id' => 7, 'anonymous' => true, 'changed' => true, 'votes_total' => 4], $event->payload());
        $this->assertStringNotContainsString('Against', json_encode($event->payload()));
    }

    public function test_the_sent_event_never_contains_the_message_text(): void
    {
        $payload = (new MessageSent(10, 20, 3, 4, '2026-10-02T10:00:00+00:00', 42))->payload();

        $this->assertSame(['message_id', 'conversation_id', 'sender_id', 'recipient_id', 'sent_at', 'length'], array_keys($payload));
    }

    public function test_every_event_has_a_unique_uuid(): void
    {
        $a = new MessageReported(1, 2, 3, 4, false);
        $b = new MessageReported(1, 2, 3, 4, false);

        $this->assertNotSame($a->uuid(), $b->uuid());
    }
}
