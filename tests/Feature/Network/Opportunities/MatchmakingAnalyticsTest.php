<?php

declare(strict_types=1);

namespace Tests\Feature\Network\Opportunities;

use App\Models\MemberProfile;
use App\Models\User;
use Application\Network\Opportunities\Queries\MatchmakingAnalytics;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Shared\Bus\QueryBus;

/** Funnel arithmetic over a hand-built fixture for September 2026 (plus noise outside the range). */
final class MatchmakingAnalyticsTest extends OpportunitiesTestCase
{
    /** @var list<User> */
    private array $u = [];

    protected function setUp(): void
    {
        parent::setUp();

        for ($i = 0; $i < 7; $i++) {
            $this->u[$i] = User::factory()->create();
        }
        MemberProfile::factory()->complete()->create(['user_id' => $this->u[1]->id, 'sectors' => ['energy-natural-resources'], 'country' => 'Cameroon']);
        MemberProfile::factory()->complete()->create(['user_id' => $this->u[2]->id, 'sectors' => ['agriculture-food'], 'country' => 'Senegal']);

        $in = '2026-09-10 09:00:00';
        $out = '2026-08-15 09:00:00';

        // Impressions: 4 high, 3 medium, 3 low in range; 2 outside.
        $rows = [];
        foreach ([90, 85, 75, 70, 60, 50, 40, 30, 20, 1] as $i => $score) {
            $band = $score >= 70 ? 'high' : ($score >= 40 ? 'medium' : 'low');
            $rows[] = ['viewer_id' => $this->u[0]->id, 'subject_type' => 'member', 'subject_id' => $this->u[1 + ($i % 2)]->id, 'score' => $score, 'score_band' => $band, 'surface' => 'matches_page', 'shown_at' => $in];
        }
        $rows[] = ['viewer_id' => $this->u[0]->id, 'subject_type' => 'member', 'subject_id' => $this->u[1]->id, 'score' => 90, 'score_band' => 'high', 'surface' => 'api', 'shown_at' => $out];
        $rows[] = ['viewer_id' => $this->u[0]->id, 'subject_type' => 'member', 'subject_id' => $this->u[1]->id, 'score' => 90, 'score_band' => 'high', 'surface' => 'api', 'shown_at' => '2026-10-01 00:00:01'];
        DB::table('match_impressions')->insert($rows);

        // Connections created 1 Sep 00:00; answered after 2h, 4h, 10h (accepted) and 1h (declined).
        $c = fn (int $a, int $b, string $status, ?int $score, ?string $respondedAt) => DB::table('connections')->insert([
            'requester_id' => $this->u[$a]->id, 'addressee_id' => $this->u[$b]->id, 'status' => $status, 'match_score' => $score,
            'kind' => 'connect', 'created_at' => '2026-09-01 00:00:00', 'updated_at' => '2026-09-01 00:00:00', 'responded_at' => $respondedAt,
        ]);
        $c(0, 1, 'accepted', 80, '2026-09-01 02:00:00');
        $c(0, 2, 'declined', 75, '2026-09-01 01:00:00');
        $c(0, 3, 'accepted', 50, '2026-09-01 04:00:00');
        $c(0, 4, 'pending', 20, null);
        $c(0, 5, 'accepted', null, '2026-09-01 10:00:00');
        $c(0, 6, 'blocked', 99, '2026-09-01 10:00:00');

        $opp = fn (int $owner, array $sectors, ?string $region, string $at) => DB::table('opportunities')->insertGetId([
            'member_id' => $this->u[$owner]->id, 'type' => 'buy', 'title' => 'T', 'description' => 'D', 'sectors' => json_encode($sectors),
            'wanted_roles' => '[]', 'region' => $region, 'currency' => 'XAF', 'visibility' => 'members', 'status' => 'open', 'created_at' => $at, 'updated_at' => $at,
        ]);
        $a = $opp(1, ['energy-natural-resources'], 'Cameroon', $in);
        $b = $opp(2, ['agriculture-food'], 'Senegal', $in);
        $cc = $opp(3, ['energy-natural-resources'], null, $in);
        $opp(3, ['energy-natural-resources'], 'Cameroon', $out);

        $resp = fn (int $o, int $who, ?string $decided = null) => DB::table('opportunity_responses')->insert([
            'opportunity_id' => $o, 'responder_id' => $this->u[$who]->id, 'message' => 'M', 'status' => $decided ? 'accepted' : 'pending',
            'created_at' => '2026-09-10 00:00:00', 'updated_at' => '2026-09-10 00:00:00', 'decided_at' => $decided,
        ]);
        $resp($a, 4, '2026-09-10 06:00:00');
        $resp($a, 5);
        $resp($b, 4);
        $resp($cc, 5);

        $deal = fn (int $owner, int $other, ?int $o, string $stage, ?int $value, string $currency, ?string $closed) => DB::table('deals')->insert([
            'owner_id' => $this->u[$owner]->id, 'counterparty_id' => $this->u[$other]->id, 'opportunity_id' => $o, 'title' => 'D', 'stage' => $stage,
            'value_minor' => $value, 'currency' => $currency, 'closed_at' => $closed, 'created_at' => $in, 'updated_at' => $in,
        ]);
        $deal(1, 4, $a, 'won', 1000, 'XAF', '2026-09-20 00:00:00');
        $deal(0, 1, null, 'won', 500, 'EUR', '2026-09-21 00:00:00');
        $deal(2, 4, $b, 'lost', null, 'XAF', '2026-09-22 00:00:00');
        $deal(3, 5, $cc, 'lead', null, 'XAF', null);
        $deal(3, 6, $cc, 'won', 7777, 'XAF', '2026-08-01 00:00:00');

        DB::table('match_feedback')->insert([
            ['rater_id' => $this->u[0]->id, 'subject_type' => 'member', 'subject_id' => $this->u[1]->id, 'useful' => true, 'score' => 80, 'score_band' => 'high', 'created_at' => $in, 'updated_at' => $in],
            ['rater_id' => $this->u[0]->id, 'subject_type' => 'member', 'subject_id' => $this->u[2]->id, 'useful' => false, 'score' => 75, 'score_band' => 'high', 'created_at' => $in, 'updated_at' => $in],
            ['rater_id' => $this->u[0]->id, 'subject_type' => 'member', 'subject_id' => $this->u[3]->id, 'useful' => true, 'score' => 50, 'score_band' => 'medium', 'created_at' => $in, 'updated_at' => $in],
        ]);
    }

    /** @return array<string, mixed> */
    private function report(?string $sector = null, ?string $region = null): array
    {
        return app(QueryBus::class)->ask(new MatchmakingAnalytics('2026-09-01', '2026-09-30', $sector, $region));
    }

    public function test_funnel_counts_and_value_won(): void
    {
        $r = $this->report();

        $this->assertSame([
            'impressions' => 10, 'requests' => 5, 'accepted' => 3, 'opportunities' => 3, 'responses' => 4,
            'deals' => 5, 'won' => 2, 'lost' => 1, 'value_won' => ['EUR' => 500, 'XAF' => 1000],
        ], $r['funnel']);
        $this->assertSame(0.5, $r['conversion']['request_rate']);
        $this->assertSame(0.6, $r['conversion']['acceptance_rate']);
        $this->assertSame(0.6667, $r['conversion']['win_rate']);
    }

    public function test_response_times(): void
    {
        $r = $this->report();

        $this->assertSame(['count' => 4, 'median_hours' => 3.0, 'average_hours' => 4.25], $r['response_times']['connections']);
        $this->assertSame(['count' => 1, 'median_hours' => 6.0, 'average_hours' => 6.0], $r['response_times']['opportunities']);
    }

    public function test_quality_per_score_band(): void
    {
        $q = $this->report()['quality'];

        $this->assertSame(['impressions' => 4, 'requests' => 2, 'accepted' => 1, 'acceptance_rate' => 0.5, 'rated' => 2, 'useful' => 1, 'useful_rate' => 0.5], $q['high']);
        $this->assertSame(['impressions' => 3, 'requests' => 1, 'accepted' => 1, 'acceptance_rate' => 1.0, 'rated' => 1, 'useful' => 1, 'useful_rate' => 1.0], $q['medium']);
        $this->assertSame(1, $q['low']['requests']);
        $this->assertSame(0.0, $q['low']['acceptance_rate']);
        $this->assertSame(1, $q['none']['accepted']);
    }

    public function test_sector_and_region_filters_and_breakdowns(): void
    {
        $energy = $this->report('energy-natural-resources');
        $this->assertSame(2, $energy['funnel']['opportunities']);
        $this->assertSame(3, $energy['funnel']['responses']);
        $this->assertSame(5, $energy['funnel']['impressions']);   // impressions of the energy member
        $this->assertSame(1, $energy['funnel']['requests']);      // addressed to the energy member

        $cameroon = $this->report(null, 'cameroon');
        $this->assertSame(1, $cameroon['funnel']['opportunities']);
        $this->assertSame(1, $cameroon['funnel']['won']);
        $this->assertSame(['XAF' => 1000], $cameroon['funnel']['value_won']);

        $sectors = collect($this->report()['breakdown']['sectors'])->keyBy('key');
        $this->assertSame(['key' => 'energy-natural-resources', 'opportunities' => 2, 'responses' => 3, 'won' => 1, 'value_won' => ['XAF' => 1000]], $sectors['energy-natural-resources']);
        $this->assertSame(1, $sectors['agriculture-food']['responses']);

        $regions = collect($this->report()['breakdown']['regions'])->keyBy('key');
        $this->assertSame(1, $regions['Cameroon']['won']);
        $this->assertSame(1, $regions['Unspecified']['opportunities']);
    }

    public function test_old_impressions_are_pruned(): void
    {
        $this->travelTo('2026-10-07 12:00:00');

        $this->artisan('matchmaking:prune-impressions', ['--days' => 30])->assertSuccessful();

        $this->assertSame(11, DB::table('match_impressions')->count());
        $this->assertSame(0, DB::table('match_impressions')->where('shown_at', '<', '2026-09-01')->count());
    }

    public function test_range_is_validated(): void
    {
        $this->expectException(RuleViolation::class);
        app(QueryBus::class)->ask(new MatchmakingAnalytics('2026-09-30', '2026-09-01'));
    }

    public function test_admin_page_and_csv_are_admin_only(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $member = $this->listed('Alice');

        $this->get(route('admin.network.analytics'))->assertRedirect(route('login'));
        $this->actingAs($member)->get(route('admin.network.analytics'))->assertForbidden();

        $this->actingAs($admin)->get(route('admin.network.analytics', ['from' => '2026-09-01', 'to' => '2026-09-30']))
            ->assertOk()->assertSee('Match quality by score band')->assertSee('Energy');
        $this->actingAs($admin)->get(route('admin.network.analytics', ['from' => 'nope']))->assertSessionHasErrors('from');

        $csv = $this->actingAs($admin)->get(route('admin.network.analytics.csv', ['from' => '2026-09-01', 'to' => '2026-09-30']));
        $csv->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $body = $csv->streamedContent();
        $this->assertStringContainsString('funnel,all,impressions,10', $body);
        $this->assertStringContainsString('funnel,XAF,value_won,1000', $body);
        $this->assertStringContainsString('score_band,high,acceptance_rate,0.5', $body);
    }
}
