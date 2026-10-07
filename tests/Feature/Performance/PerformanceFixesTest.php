<?php

declare(strict_types=1);

namespace Tests\Feature\Performance;

use App\Models\Connection;
use App\Models\Message;
use App\Models\Motion;
use App\Models\User;
use App\Models\Vote;
use Application\Messaging\Commands\SendMessage;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Shared\Bus\CommandBus;
use Tests\Feature\Network\NetworkTestCase;

/** Regression guards for docs/performance/2026-10-perf-review.md (section 8). */
final class PerformanceFixesTest extends NetworkTestCase
{
    /** @return array{0: int, 1: list<string>} */
    private function countQueries(callable $fn): array
    {
        $sql = [];
        DB::listen(function ($e) use (&$sql): void {
            $sql[] = $e->sql;
        });
        $fn();

        return [count($sql), $sql];
    }

    public function test_member_pages_stay_within_a_query_budget(): void
    {
        $me = $this->listed('Budget Member');
        $this->actingAs($me)->get('/account/dues')->assertOk(); // warm the route/view caches

        [$n, $sql] = $this->countQueries(fn () => $this->actingAs($me)->get('/account/dues')->assertOk());

        // Was ~47 at 200k (13x membership_applications + 13x identity EXISTS from the nav menu).
        $this->assertLessThanOrEqual(25, $n, "account/dues ran {$n} queries:\n".implode("\n", $sql));
        $applicationLookups = count(array_filter($sql, fn (string $q) => str_contains($q, 'from "membership_applications"')));
        $this->assertLessThanOrEqual(2, $applicationLookups, 'the nav menu must not look the membership up per item');
    }

    public function test_admin_page_stays_within_a_query_budget(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->get('/admin/companies')->assertOk();

        [$n, $sql] = $this->countQueries(fn () => $this->actingAs($admin)->get('/admin/companies')->assertOk());

        $this->assertLessThanOrEqual(20, $n, "admin/companies ran {$n} queries:\n".implode("\n", $sql));
    }

    public function test_directory_search_matches_each_field_but_never_across_fields(): void
    {
        $me = $this->listed('Viewer');
        $this->listed('Ama Mensah')->profile->update(['display_name' => 'Ama M.', 'headline' => 'Cocoa exporter', 'organisation_name' => 'Golden Beans']);
        $key = $this->keyFor($me, ['directory:read']);

        foreach (['mensah', 'AMA M.', 'cocoa exp', 'golden'] as $term) {
            $this->assertCount(1, $this->getJson('/api/v1/directory?q='.urlencode($term), $key)->assertOk()->json('data'), "term: {$term}");
        }
        // "exporter golden" would span headline + organisation: the old per-column OR never matched it.
        $this->getJson('/api/v1/directory?q='.urlencode('exporter golden'), $key)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_directory_search_follows_a_rename_of_the_user(): void
    {
        $me = $this->listed('Viewer');
        $other = $this->listed('Kofi Boateng');
        $other->profile->update(['display_name' => 'KB']);
        $other->forceFill(['name' => 'Kwame Asante'])->save();
        $key = $this->keyFor($me, ['directory:read']);

        $this->getJson('/api/v1/directory?q=asante', $key)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/directory?q=boateng', $key)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_poll_serves_the_cached_unread_badge_and_send_or_read_refreshes_it(): void
    {
        [, $b, $conversation] = $this->connectedPair();
        $carol = $this->member('Carol');
        $other = $this->ensureConversation(Connection::query()->create([
            'requester_id' => $carol->id, 'addressee_id' => $b->id, 'status' => 'accepted', 'responded_at' => now(),
        ]));
        $bus = $this->app->make(CommandBus::class);
        // Unread for B in *another* conversation: the badge B sees while polling the first one.
        $bus->dispatch(new SendMessage($other->id, $carol->id, 'First'));

        $this->actingAs($b)->getJson("/account/messages/{$conversation->id}/poll")->assertOk()->assertJsonPath('unread', 1);

        [, $sql] = $this->countQueries(fn () => $this->actingAs($b)->getJson("/account/messages/{$conversation->id}/poll")->assertJsonPath('unread', 1));
        $recounts = array_filter($sql, fn (string $q) => str_contains($q, 'count(*)') && str_contains($q, '"messages"'));
        $this->assertSame([], array_values($recounts), 'a poll must not recount the global unread badge');

        $bus->dispatch(new SendMessage($other->id, $carol->id, 'Second'));
        $this->actingAs($b)->getJson("/account/messages/{$conversation->id}/poll")->assertJsonPath('unread', 2);
    }

    public function test_votes_count_column_follows_votes(): void
    {
        $motion = Motion::factory()->create();
        $voters = User::factory()->count(2)->create();
        foreach ($voters as $u) {
            Vote::query()->create(['motion_id' => $motion->id, 'user_id' => $u->id, 'choice' => 'yes', 'weight' => 1]);
        }
        $this->assertSame(2, (int) $motion->fresh()->votes_count);

        Vote::query()->where('user_id', $voters[0]->id)->first()->delete();
        $this->assertSame(1, (int) $motion->fresh()->votes_count);
    }

    public function test_api_key_last_used_at_is_written_at_most_once_a_minute(): void
    {
        $me = $this->listed('Api User');
        $key = $this->keyFor($me, ['directory:read']);

        $this->getJson('/api/v1/directory', $key)->assertOk();
        $first = $me->tokens()->first()->last_used_at;
        $this->assertNotNull($first);

        $this->travel(30)->seconds();
        $this->getJson('/api/v1/directory', $key)->assertOk();
        $this->assertTrue($first->equalTo($me->tokens()->first()->last_used_at));

        $this->travel(61)->seconds();
        $this->getJson('/api/v1/directory', $key)->assertOk();
        $this->assertTrue($me->tokens()->first()->last_used_at->greaterThan($first));
    }

    public function test_audit_prune_deletes_only_rows_older_than_the_window(): void
    {
        DB::table('audit_logs')->insert([
            ['command' => 'Old', 'outcome' => 'ok', 'created_at' => now()->subDays(500)],
            ['command' => 'Recent', 'outcome' => 'ok', 'created_at' => now()->subDays(10)],
        ]);

        Artisan::call('audit:prune', ['--days' => 400, '--batch' => 1]);

        $this->assertSame(0, DB::table('audit_logs')->where('command', 'Old')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('command', 'Recent')->count());
    }

    public function test_unread_digest_skips_messages_older_than_the_horizon(): void
    {
        [$a, , $conversation] = $this->connectedPair();
        $bus = $this->app->make(CommandBus::class);
        $bus->dispatch(new SendMessage($conversation->id, $a->id, 'Ancient'));
        Message::query()->update(['created_at' => now()->subDays(5)]);

        Artisan::call('messages:notify-unread');

        $this->assertNull(Message::query()->value('notified_at'));
    }
}
