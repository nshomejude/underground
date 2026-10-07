<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Models\Connection;
use App\Models\MemberProfile;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Shared\Events\BaseDomainEvent;
use Shared\Outbox\Outbox;
use Tests\Feature\Network\NetworkTestCase;

final class AnalyticsTest extends NetworkTestCase
{
    private function profiled(string $name, string $tier, string $city, array $sectors): User
    {
        $u = $this->member($name, $tier);
        MemberProfile::factory()->create(['user_id' => $u->id, 'city' => $city, 'country' => 'Cameroon', 'sectors' => $sectors]);

        return $u;
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    private function event(string $type, array $payload): void
    {
        app(Outbox::class)->record(new class('1', null, $payload, null, null, $type) extends BaseDomainEvent
        {
            public function __construct(string $id, ?string $actor, array $payload, ?string $uuid, ?\DateTimeImmutable $at, private string $t)
            {
                parent::__construct($id, $actor, $payload, $uuid, $at);
            }

            public function type(): string
            {
                return $this->t;
            }

            public function aggregateType(): string
            {
                return 'test';
            }
        });
    }

    public function test_rollup_builds_members_by_tier_sector_and_region(): void
    {
        $a = $this->profiled('A', 'institutional-partner', 'Douala', ['agri']);
        $this->profiled('B', 'micro-small-enterprise', 'Yaoundé', ['agri', 'energy']);
        $this->member('C', 'micro-small-enterprise');
        Connection::query()->create(['requester_id' => $a->id, 'addressee_id' => User::query()->where('name', 'B')->value('id'), 'status' => 'accepted', 'responded_at' => now()]);

        Artisan::call('analytics:rollup', ['--date' => now()->toDateString()]);
        Artisan::call('analytics:rollup', ['--date' => now()->toDateString()]); // idempotent

        $rows = DB::table('analytics_daily_members')->where('date', now()->toDateString())->get()
            ->mapWithKeys(fn ($r) => [$r->dimension.':'.$r->bucket => [(int) $r->new_count, (int) $r->total_count]]);

        $this->assertSame([1, 1], $rows['tier:institutional-partner']);
        $this->assertSame([2, 2], $rows['tier:micro-small-enterprise']);
        $this->assertSame([2, 2], $rows['sector:agri']);
        $this->assertSame([1, 1], $rows['region:Littoral']);
        $this->assertSame([1, 1], $rows['region:Centre']);
        $this->assertSame([1, 1], $rows['region:Outside Cameroon']);

        $data = $this->actingAs($this->admin())->get('/admin/analytics')->assertOk()->assertSee('Littoral')->viewData('sections');
        $this->assertSame(3, $data['membership']['summary']['members']);
        $this->assertSame(1, $data['network']['summary']['accepted']);
    }

    public function test_outbox_events_feed_finance_metrics_once(): void
    {
        // Full contract payloads: every context listening to these events (accounting, revenue share...) receives them too.
        $this->event('payments.payment.succeeded.v1', [
            'intent_id' => 'INT-A1', 'purpose' => 'donation', 'payable_type' => 'donation', 'payable_id' => '1', 'member_id' => null,
            'amount_minor' => 5000, 'currency' => 'XAF', 'channel' => 'mtn_momo', 'provider' => 'fake',
            'provider_transaction_id' => 'TX-A1', 'succeeded_at' => '2026-03-02T10:00:00+00:00',
        ]);
        $this->event('dues.invoice.issued.v1', [
            'invoice_id' => '91', 'member_id' => 7, 'company_id' => null, 'year' => 2026, 'amount_minor' => 10000, 'currency' => 'XAF', 'due_date' => '2026-03-31',
        ]);
        $this->event('dues.invoice.paid.v1', [
            'invoice_id' => '92', 'member_id' => 7, 'company_id' => null, 'amount_minor' => 5000, 'currency' => 'XAF', 'intent_id' => 'INT-A2', 'paid_at' => '2026-03-02T10:00:00+00:00',
        ]);
        $this->event('network.opportunity.stage_changed.v1', ['to' => 'lost', 'value_minor' => 9]);
        $this->relay();
        $this->relay();

        $admin = $this->admin();
        $f = $this->actingAs($admin)->get('/admin/analytics')->viewData('sections')['finance'];
        $this->assertSame(5000, $f['summary']['payments_amount_minor']);
        $this->assertSame(5000, $f['summary']['dues_collection_rate_bp']);
        $this->assertSame(['mtn_momo' => 5000], $f['breakdowns']['payments_by_channel']);
        $this->assertSame(0, (int) DB::table('analytics_daily_events')->where('metric', 'like', 'network%')->count());

        $csv = $this->actingAs($admin)->get('/admin/analytics/export/finance.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('summary,payments_amount_minor,,5000', $csv);
    }

    public function test_api_requires_analytics_scope_and_partner_tier(): void
    {
        $low = $this->listed('Low', 'standard-company');
        $this->getJson('/api/v1/analytics/membership', $this->keyFor($low, ['analytics:read']))->assertStatus(403);

        $top = $this->listed('Top', 'institutional-partner');
        $this->getJson('/api/v1/analytics/governance?from=2026-01-01&to=2026-01-31', $this->keyFor($top, ['analytics:read']))
            ->assertOk()->assertJsonPath('data.section', 'governance')->assertJsonCount(31, 'data.series.votes');
        $this->getJson('/api/v1/analytics/api?from=2026-02-01&to=2026-01-01', $this->keyFor($top, ['analytics:read']))->assertStatus(422);
        $this->getJson('/api/v1/analytics/nope', $this->keyFor($top, ['analytics:read']))->assertStatus(404);
    }

    public function test_transparency_suppresses_small_buckets(): void
    {
        foreach (range(1, 5) as $i) {
            $this->profiled("M$i", 'micro-small-enterprise', 'Douala', ['agri']);
        }
        $this->profiled('Lonely', 'institutional-partner', 'Garoua', ['mining']);
        Artisan::call('analytics:rollup', ['--date' => now()->toDateString()]);

        $data = $this->getJson('/api/v1/transparency')->assertOk()->json('data');
        $this->assertSame(6, $data['members']['total']);
        $this->assertSame([['label' => 'micro-small-enterprise', 'count' => 5], ['label' => 'Other (suppressed)', 'count' => null]], $data['members']['by_tier']);
        $this->assertStringNotContainsString('institutional-partner', json_encode($data));
        $this->assertStringNotContainsString('North', json_encode($data['members']['by_region']));

        $this->get('/transparency')->assertOk()->assertSee('Littoral')->assertDontSee('mining');
    }
}
