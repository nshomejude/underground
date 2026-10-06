<?php

declare(strict_types=1);

namespace Tests\Unit\Network;

use DateTimeImmutable;
use Domain\Network\Connections\Connection;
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
}
