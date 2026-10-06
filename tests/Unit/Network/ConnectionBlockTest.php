<?php

declare(strict_types=1);

namespace Tests\Unit\Network;

use DateTimeImmutable;
use Domain\Network\Connections\Connection;
use Domain\Network\Events\MemberBlocked;
use Domain\Network\Events\MemberUnblocked;
use Domain\Shared\Exceptions\RuleViolation;
use PHPUnit\Framework\TestCase;

final class ConnectionBlockTest extends TestCase
{
    public function test_a_member_blocked_by_the_other_side_cannot_take_over_the_block(): void
    {
        $now = new DateTimeImmutable;
        $row = Connection::block(2, 1, null, $now);

        try {
            Connection::block(1, 2, $row, $now);
            $this->fail('expected a violation');
        } catch (RuleViolation $e) {
            $this->assertSame(404, $e->status());
        }

        $this->assertTrue($row->isBlockedBy(2));
    }

    public function test_reblocking_your_own_block_is_a_no_op(): void
    {
        $now = new DateTimeImmutable;
        $row = Connection::block(2, 1, null, $now);

        $again = Connection::block(2, 1, $row, $now);

        $this->assertTrue($again->isBlockedBy(2));
    }

    public function test_blocking_records_member_blocked(): void
    {
        $row = Connection::block(2, 1, null, new DateTimeImmutable);
        $row->assignId(7);

        $events = $row->releaseEvents();

        $this->assertCount(1, $events);
        $this->assertInstanceOf(MemberBlocked::class, $events[0]);
        $this->assertSame(['connection_id' => 7, 'blocker_id' => 2, 'blocked_id' => 1], $events[0]->payload());
    }

    public function test_reblocking_records_nothing_new(): void
    {
        $row = Connection::block(2, 1, null, new DateTimeImmutable);
        $row->releaseEvents();

        $this->assertSame([], Connection::block(2, 1, $row, new DateTimeImmutable)->releaseEvents());
    }

    public function test_only_the_blocker_can_unblock(): void
    {
        $row = Connection::block(2, 1, null, new DateTimeImmutable);
        $row->assignId(7);
        $row->releaseEvents();

        try {
            $row->unblockBy(1);
            $this->fail('expected a violation');
        } catch (RuleViolation $e) {
            $this->assertSame(404, $e->status());
        }

        $row->unblockBy(2);
        $events = $row->releaseEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(MemberUnblocked::class, $events[0]);
        $this->assertSame(['connection_id' => 7, 'blocker_id' => 2, 'blocked_id' => 1], $events[0]->payload());
    }
}
