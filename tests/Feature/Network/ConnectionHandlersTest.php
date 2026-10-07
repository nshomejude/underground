<?php

declare(strict_types=1);

namespace Tests\Feature\Network;

use App\Models\Connection;
use App\Notifications\ConnectionAcceptedNotification;
use App\Notifications\ConnectionRequestedNotification;
use Application\Network\Commands\BlockMember;
use Application\Network\Commands\RemoveConnection;
use Application\Network\Commands\RequestConnection;
use Application\Network\Commands\RespondToConnection;
use Application\Network\Commands\UnblockMember;
use Application\Network\Commands\WithdrawConnection;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Shared\Bus\CommandBus;

final class ConnectionHandlersTest extends NetworkTestCase
{
    private function bus(): CommandBus
    {
        return $this->app->make(CommandBus::class);
    }

    private function ask(int $from, string $slug, string $kind = 'connect'): int
    {
        return $this->bus()->dispatch(new RequestConnection($from, $slug, $kind, 'A message that is long enough to send.', $kind === 'collaborate' ? 'Topic' : null, ['finance-investments']));
    }

    public function test_request_stores_the_row_with_score_and_records_the_event(): void
    {
        $a = $this->listed('Alice', 'standard-company', ['sectors' => ['finance-investments']]);
        $b = $this->listed('Bruno', 'standard-company', ['sectors' => ['finance-investments']]);

        $id = $this->ask($a->id, $b->profile->slug, 'collaborate');

        $c = Connection::query()->findOrFail($id);
        $this->assertSame('pending', $c->status);
        $this->assertSame('Topic', $c->topic);
        $this->assertSame(['finance-investments'], $c->shared_sectors);
        $this->assertGreaterThan(0, $c->match_score);
        $this->assertSame(1, DB::table('outbox_events')->where('type', 'network.connection.requested.v1')->count());
    }

    public function test_rejected_request_writes_nothing(): void
    {
        $a = $this->listed('Alice', 'standard-company');
        $hidden = $this->listed('Hana', 'standard-company', ['visibility' => 'hidden']);

        try {
            $this->ask($a->id, $hidden->profile->slug);
            $this->fail('expected a violation');
        } catch (RuleViolation $e) {
            $this->assertSame(404, $e->status());
        }

        $this->assertSame(0, Connection::query()->count());
        $this->assertSame(0, DB::table('outbox_events')->count());
    }

    public function test_declined_pairs_wait_out_the_cooldown_and_then_reuse_the_row(): void
    {
        $a = $this->listed('Alice', 'standard-company');
        $b = $this->listed('Bruno', 'standard-company');
        $id = $this->ask($a->id, $b->profile->slug);

        $this->bus()->dispatch(new RespondToConnection($id, $b->id, false));
        $this->assertSame('declined', Connection::query()->find($id)->status);

        try {
            $this->ask($a->id, $b->profile->slug);
            $this->fail('cooldown');
        } catch (RuleViolation $e) {
            $this->assertSame(409, $e->status());
        }

        Connection::query()->whereKey($id)->update(['responded_at' => now()->subDays(31)]);
        $this->assertSame($id, $this->ask($a->id, $b->profile->slug), 'the pair keeps one row');
        $this->assertSame('pending', Connection::query()->find($id)->status);
    }

    public function test_accepting_opens_the_conversation_and_notifies_after_the_relay_once(): void
    {
        Notification::fake();
        $a = $this->listed('Alice', 'standard-company');
        $b = $this->listed('Bruno', 'standard-company');
        $id = $this->ask($a->id, $b->profile->slug);

        $this->relay();
        Notification::assertSentTo($b, ConnectionRequestedNotification::class);

        $this->bus()->dispatch(new RespondToConnection($id, $b->id, true));
        $this->assertDatabaseHas('conversations', ['connection_id' => $id]);

        $this->relay();
        Notification::assertSentTo($a, ConnectionAcceptedNotification::class);

        DB::table('outbox_events')->update(['published_at' => null]);
        $this->relay();
        Notification::assertSentToTimes($a, ConnectionAcceptedNotification::class, 1);
        Notification::assertSentToTimes($b, ConnectionRequestedNotification::class, 1);
    }

    public function test_a_withdrawn_request_is_not_announced(): void
    {
        Notification::fake();
        $a = $this->listed('Alice', 'standard-company');
        $b = $this->listed('Bruno', 'standard-company');
        $id = $this->ask($a->id, $b->profile->slug);

        $this->bus()->dispatch(new WithdrawConnection($id, $a->id));
        $this->relay();

        $this->assertNull(Connection::query()->find($id));
        Notification::assertNothingSent();
    }

    public function test_remove_block_and_unblock(): void
    {
        $a = $this->listed('Alice', 'standard-company');
        $b = $this->listed('Bruno', 'standard-company');
        $connection = Connection::factory()->between($a, $b)->accepted()->create();

        try {
            $this->bus()->dispatch(new RemoveConnection($connection->id, $this->listed('Cara')->id));
            $this->fail('outsiders cannot remove');
        } catch (RuleViolation $e) {
            $this->assertSame(409, $e->status());
        }

        $this->bus()->dispatch(new BlockMember($a->id, $b->profile->slug));
        $this->assertTrue(Connection::query()->find($connection->id)->isBlocked());
        $this->assertSame($a->id, Connection::query()->find($connection->id)->blocked_by);

        // The blocked member cannot undo it; the blocker can.
        try {
            $this->bus()->dispatch(new UnblockMember($b->id, $a->profile->slug));
            $this->fail('the blocker is hidden from the blocked member');
        } catch (RuleViolation $e) {
            $this->assertSame(404, $e->status());
        }
        $this->assertNotNull(Connection::query()->find($connection->id));
        $this->bus()->dispatch(new UnblockMember($a->id, $b->profile->slug));
        $this->assertNull(Connection::query()->find($connection->id));
    }
}
