<?php

declare(strict_types=1);

namespace Tests\Feature\Network\Opportunities;

use Illuminate\Support\Facades\DB;

final class DealsAndFeedbackApiTest extends OpportunitiesTestCase
{
    public function test_a_deal_needs_a_connection_or_an_opportunity_link(): void
    {
        $alice = $this->listed('Alice');
        $bruno = $this->listed('Bruno', 'standard-company');
        $cara = $this->listed('Cara', 'standard-company');
        $this->connect($alice, $bruno);

        $this->postJson('/api/v1/deals', ['member' => $cara->profile->slug, 'title' => 'Cold deal'], $this->key($alice))
            ->assertStatus(422)->assertHeader('Content-Type', 'application/problem+json');
        $this->postJson('/api/v1/deals', ['member' => 'no-such-member', 'title' => 'Ghost deal'], $this->key($alice))->assertNotFound();

        $this->postJson('/api/v1/deals', ['member' => $bruno->profile->slug, 'title' => 'Grid finance', 'value_minor' => 250_000, 'currency' => 'EUR'], $this->key($alice))
            ->assertCreated()->assertJsonPath('data.stage', 'lead')->assertJsonPath('data.counterparty.name', 'Bruno')
            ->assertJsonPath('data.value.currency', 'EUR')->assertJsonPath('data.history.0.to', 'lead');
    }

    public function test_blocked_members_cannot_open_deals_with_each_other(): void
    {
        $alice = $this->listed('Alice');
        $bruno = $this->listed('Bruno', 'standard-company');
        $this->connect($bruno, $alice, 'blocked');

        $this->postJson('/api/v1/deals', ['member' => $bruno->profile->slug, 'title' => 'Blocked deal'], $this->key($alice))->assertNotFound();
    }

    public function test_the_pipeline_moves_forward_records_history_and_events(): void
    {
        $alice = $this->listed('Alice');
        $bruno = $this->listed('Bruno', 'standard-company');
        $cara = $this->listed('Cara', 'standard-company');
        $this->connect($alice, $bruno);
        $id = $this->postJson('/api/v1/deals', ['member' => $bruno->profile->slug, 'title' => 'Grid finance'], $this->key($alice))->json('data.id');

        $this->postJson("/api/v1/deals/{$id}/stage", ['stage' => 'negotiating'], $this->key($cara))->assertNotFound();
        $this->getJson("/api/v1/deals/{$id}", $this->key($cara))->assertNotFound();

        $this->postJson("/api/v1/deals/{$id}/stage", ['stage' => 'negotiating'], $this->key($bruno))->assertOk()->assertJsonPath('data.stage', 'negotiating');
        $this->postJson("/api/v1/deals/{$id}/stage", ['stage' => 'contacted'], $this->key($alice))->assertStatus(409);
        $this->postJson("/api/v1/deals/{$id}/stage", ['stage' => 'won'], $this->key($alice))->assertStatus(422)->assertJsonPath('field', 'value_minor');
        $this->postJson("/api/v1/deals/{$id}/stage", ['stage' => 'won', 'value_minor' => 750_000], $this->key($alice))
            ->assertOk()->assertJsonPath('data.stage', 'won')->assertJsonPath('data.value.minor', 750_000)
            ->assertJsonCount(3, 'data.history');
        $this->postJson("/api/v1/deals/{$id}/stage", ['stage' => 'lost', 'lost_reason' => 'Changed mind'], $this->key($alice))->assertStatus(409);

        $this->assertSame(3, DB::table('deal_stage_changes')->where('deal_id', $id)->count());
        $this->assertSame(3, DB::table('outbox_events')->where('type', 'network.opportunity.stage_changed.v1')->where('aggregate_id', (string) $id)->count());
        $won = DB::table('outbox_events')->where('type', 'network.opportunity.stage_changed.v1')->pluck('payload')
            ->map(fn ($p) => json_decode((string) $p, true))->firstWhere('to', 'won');
        $this->assertSame(['negotiating', 'won', 750_000, 'XAF'], [$won['from'], $won['to'], $won['value_minor'], $won['currency']]);

        $this->getJson('/api/v1/deals?stage=won', $this->key($bruno))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.role', 'counterparty');
        $this->getJson('/api/v1/deals', $this->key($cara))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/deals', $this->key($alice, ['opportunities:read']))->assertStatus(403);
    }

    public function test_member_stats(): void
    {
        $alice = $this->listed('Alice');
        $bruno = $this->listed('Bruno', 'standard-company');
        $this->connect($alice, $bruno);
        $id = $this->postJson('/api/v1/deals', ['member' => $bruno->profile->slug, 'title' => 'Grid finance'], $this->key($alice))->json('data.id');
        $this->postJson("/api/v1/deals/{$id}/stage", ['stage' => 'won', 'value_minor' => 9_000], $this->key($alice))->assertOk();
        $this->postOpportunity($alice);

        $this->getJson('/api/v1/deals/stats', $this->key($alice))->assertOk()
            ->assertJsonPath('data.requests_sent', 1)
            ->assertJsonPath('data.accepted', 1)
            ->assertJsonPath('data.opportunities_posted', 1)
            ->assertJsonPath('data.deals_by_stage.won', 1)
            ->assertJsonPath('data.value_won.XAF', 9_000);
        $this->getJson('/api/v1/deals/stats?from=2026-12-01&to=2026-01-01', $this->key($alice))->assertStatus(422);
    }

    public function test_match_feedback_is_stored_banded_and_replaced_on_re_rating(): void
    {
        $alice = $this->listed('Alice', 'institutional-partner', ['sectors' => ['energy-natural-resources']]);
        $bruno = $this->listed('Bruno', 'standard-company', ['sectors' => ['energy-natural-resources']]);

        $this->postJson('/api/v1/matches/feedback', ['subject_type' => 'member', 'subject' => $bruno->profile->slug, 'useful' => true, 'reasons' => ['relevant_sector']], $this->key($alice))
            ->assertCreated();
        $this->postJson('/api/v1/matches/feedback', ['subject_type' => 'member', 'subject' => $bruno->profile->slug, 'useful' => false, 'reasons' => ['not_active']], $this->key($alice))
            ->assertCreated();

        $row = DB::table('match_feedback')->where('rater_id', $alice->id)->sole();
        $this->assertFalse((bool) $row->useful);
        $this->assertSame((int) $bruno->id, (int) $row->subject_id);
        $this->assertNotSame('none', $row->score_band);
        $this->assertSame(2, DB::table('outbox_events')->where('type', 'network.match.rated.v1')->count());

        $this->postJson('/api/v1/matches/feedback', ['subject_type' => 'member', 'subject' => $alice->profile->slug, 'useful' => true], $this->key($alice))->assertNotFound();
        $this->postJson('/api/v1/matches/feedback', ['subject_type' => 'member', 'subject' => $bruno->profile->slug, 'useful' => true], $this->key($alice, ['directory:read']))->assertStatus(403);
        $this->postJson('/api/v1/matches/feedback', ['subject_type' => 'team', 'subject' => 'x', 'useful' => 'maybe'], $this->key($alice))->assertStatus(422);
    }

    public function test_feedback_on_blocked_members_and_hidden_opportunities_is_404(): void
    {
        $alice = $this->listed('Alice');
        $bruno = $this->listed('Bruno', 'standard-company');
        $cara = $this->listed('Cara', 'standard-company');
        $this->connect($alice, $bruno, 'blocked');
        $caras = $this->postOpportunity($cara, ['visibility' => 'connections']);

        $this->postJson('/api/v1/matches/feedback', ['subject_type' => 'member', 'subject' => $bruno->profile->slug, 'useful' => true], $this->key($alice))->assertNotFound();
        $this->postJson('/api/v1/matches/feedback', ['subject_type' => 'opportunity', 'subject' => (string) $caras, 'useful' => true], $this->key($alice))->assertNotFound();
    }

    public function test_member_matches_log_impressions_in_one_batched_insert(): void
    {
        $alice = $this->listed('Alice', 'institutional-partner', ['sectors' => ['energy-natural-resources']]);
        foreach (['Bruno', 'Cara', 'Dora'] as $name) {
            $this->listed($name, 'standard-company', ['sectors' => ['energy-natural-resources']]);
        }
        $blocked = $this->listed('Eve', 'standard-company', ['sectors' => ['energy-natural-resources']]);
        $this->connect($alice, $blocked, 'blocked');

        $inserts = 0;
        DB::listen(function ($q) use (&$inserts): void {
            if (str_starts_with(strtolower($q->sql), 'insert into "match_impressions"')) {
                $inserts++;
            }
        });

        $res = $this->getJson('/api/v1/matches', $this->key($alice))->assertOk()->assertJsonCount(3, 'data');
        $this->assertSame(1, $inserts);
        $this->assertNotContains('Eve', collect($res->json('data'))->pluck('member.name')->all());
        $this->assertNotEmpty($res->json('data.0.reasons'));
        $this->assertContains($res->json('data.0.band'), ['high', 'medium', 'low']);

        $this->assertSame(3, DB::table('match_impressions')->where('viewer_id', $alice->id)->where('surface', 'api')->count());
        $this->assertSame(0, DB::table('match_impressions')->where('subject_id', $blocked->id)->count());

        // The existing endpoint keeps its shape (plus the additive band) and logs too.
        $this->getJson('/api/v1/directory/matches', $this->key($alice))->assertOk()->assertJsonStructure(['data' => [['member', 'score', 'band', 'reasons']]]);
        $this->assertSame(6, DB::table('match_impressions')->where('viewer_id', $alice->id)->count());
    }

    public function test_impression_logging_can_be_switched_off(): void
    {
        config(['matchmaking.log_impressions' => false]);
        $alice = $this->listed('Alice', 'institutional-partner', ['sectors' => ['energy-natural-resources']]);
        $this->listed('Bruno', 'standard-company', ['sectors' => ['energy-natural-resources']]);

        $this->getJson('/api/v1/matches', $this->key($alice))->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame(0, DB::table('match_impressions')->count());
    }
}
