<?php

declare(strict_types=1);

namespace Tests\Feature\Network;

use App\Models\Connection;
use Illuminate\Support\Facades\DB;

final class BlockMemberTest extends NetworkTestCase
{
    public function test_a_blocked_member_cannot_lift_the_other_sides_block(): void
    {
        $a = $this->listed('Alice', 'standard-company');
        $b = $this->listed('Bruno', 'standard-company');

        $this->actingAs($b)->post(route('network.block', $a->profile->slug))->assertRedirect();

        $this->actingAs($a)->post(route('network.block', $b->profile->slug))->assertNotFound();
        $this->actingAs($a)->post(route('network.unblock', $b->profile->slug))->assertNotFound();

        $this->assertSame(1, Connection::query()->count());
        $this->assertSame($b->id, Connection::query()->sole()->blocked_by);
    }

    public function test_block_and_unblock_are_recorded_in_the_outbox(): void
    {
        $a = $this->listed('Alice', 'standard-company');
        $b = $this->listed('Bruno', 'standard-company');

        $this->actingAs($a)->post(route('network.block', $b->profile->slug))->assertRedirect();
        $this->actingAs($a)->post(route('network.unblock', $b->profile->slug))->assertRedirect();

        $this->assertSame(1, DB::table('outbox_events')->where('type', 'network.member.blocked.v1')->count());
        $this->assertSame(1, DB::table('outbox_events')->where('type', 'network.member.unblocked.v1')->count());
        $this->relay();
        $this->assertSame(0, DB::table('outbox_events')->whereNull('published_at')->count());
    }

    public function test_blocking_yourself_shows_a_message_instead_of_failing(): void
    {
        $a = $this->listed('Alice', 'standard-company');

        $this->actingAs($a)->from(route('network.show', $a->profile->slug))
            ->post(route('network.block', $a->profile->slug))
            ->assertRedirect(route('network.show', $a->profile->slug))
            ->assertSessionHas('network_error', 'You cannot block yourself.');

        $this->assertSame(0, Connection::query()->count());
    }
}
