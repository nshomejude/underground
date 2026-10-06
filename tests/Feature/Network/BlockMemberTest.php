<?php

declare(strict_types=1);

namespace Tests\Feature\Network;

use App\Models\Connection;

final class BlockMemberTest extends NetworkTestCase
{
    public function test_a_blocked_member_cannot_lift_the_other_sides_block(): void
    {
        $a = $this->listed('Alice', 'principal-circle');
        $b = $this->listed('Bruno', 'principal-circle');

        $this->actingAs($b)->post(route('network.block', $a->profile->slug))->assertRedirect();

        $this->actingAs($a)->post(route('network.block', $b->profile->slug))->assertNotFound();
        $this->actingAs($a)->post(route('network.unblock', $b->profile->slug))->assertNotFound();

        $this->assertSame(1, Connection::query()->count());
        $this->assertSame($b->id, Connection::query()->sole()->blocked_by);
    }
}
