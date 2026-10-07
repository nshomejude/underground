<?php

declare(strict_types=1);

namespace Tests\Feature\RevenueSharing;

use Application\RevenueSharing\Commands\SetSplitRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Shared\Bus\CommandBus;
use Tests\Support\CapturesOutboxEvents;
use Tests\TestCase;

final class AllocationTest extends TestCase
{
    use CapturesOutboxEvents;
    use RefreshDatabase;
    use RevenueShareTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-15 12:00:00');
    }

    /** @return iterable<string, array{string, int, int, bool}> purpose, amount, expected opesware, unmapped */
    public static function purposes(): iterable
    {
        yield 'registration 72%' => ['registration', 10001, 7201, false];
        yield 'dues 72%' => ['dues', 9999, 7199, false];
        yield 'plan subscription 72%' => ['plan_subscription', 3, 2, false];
        yield 'certificate printing 100%' => ['certificate_printing', 5000, 5000, false];
        yield 'card printing 100%' => ['card_printing', 1, 1, false];
        yield 'project contribution 0%' => ['project_contribution', 50000, 0, false];
        yield 'donation 0%' => ['donation', 7, 0, false];
        yield 'unknown purpose' => ['mystery_fee', 1000, 0, true];
    }

    #[DataProvider('purposes')]
    public function test_each_purpose_is_split_by_its_rule(string $purpose, int $amount, int $opesware, bool $unmapped): void
    {
        $this->paid('I1', $amount, $purpose);

        $this->assertSame(['fecapme' => $amount - $opesware, 'opesware' => $opesware], $this->shares());
        $rows = DB::table('revenue_allocations')->get();
        $this->assertCount(2, $rows);
        $this->assertTrue($rows->every(fn ($r) => (bool) $r->unmapped === $unmapped));
        $this->assertTrue($rows->every(fn ($r) => $unmapped ? $r->rule_id === null : $r->rule_id !== null));
        $this->assertSame($amount, (int) $rows->sum('amount_minor'));
    }

    public function test_an_allocation_stores_rule_and_percentage_posts_the_ledger_and_emits_an_event(): void
    {
        $this->captureOutbox();
        $uuid = $this->paid('I1', 10001);

        $ops = DB::table('revenue_allocations')->where('beneficiary_id', 2)->first();
        $this->assertSame(7200, (int) $ops->percent_bp);
        $this->assertSame(DB::table('revenue_split_rules')->where('purpose', 'dues')->value('id'), $ops->rule_id);
        $this->assertSame('mtn', $ops->channel);
        $this->assertSame('2026-03-02', substr((string) $ops->occurred_on, 0, 10));
        $this->assertNotNull($ops->ledger_entry_id);

        $entry = DB::table('ledger_entries')->where('source_type', 'revenue_share.allocation.recorded.v1')->first();
        $this->assertSame($uuid, $entry->source_id);
        $this->assertSame('OD', $entry->journal_code);
        $this->assertSame(7201, (int) $entry->total_minor);
        $this->assertSame(['4012' => -7201, '7091' => 7201], array_intersect_key($this->ledgerBalances(), ['4012' => 1, '7091' => 1]));

        $events = $this->recordedEvents('revenue_share.allocation.recorded.v1');
        $this->assertCount(1, $events);
        $this->assertSame('allocation', $events[0]['payload']['kind']);
        $this->assertSame(10001, $events[0]['payload']['gross_minor']);
        $this->assertSame([['fecapme', 2800], ['opesware', 7201]], array_map(fn ($s) => [$s['beneficiary'], $s['amount_minor']], $events[0]['payload']['shares']));
    }

    public function test_replays_and_re_emitted_payments_allocate_once(): void
    {
        $uuid = $this->paid('I1', 25000);
        $this->publish('payments.payment.succeeded.v1', $this->payload('I1', 25000, 'dues', 'mtn_momo', '2026-03-02T10:00:00Z', 'mtn_momo'), $uuid);
        $this->paid('I1', 25000); // new uuid, same intent

        $this->assertSame(2, DB::table('revenue_allocations')->count());
        $this->assertSame(1, DB::table('ledger_entries')->where('source_type', 'revenue_share.allocation.recorded.v1')->count());
    }

    public function test_a_full_refund_reverses_exactly(): void
    {
        foreach ([1, 3, 9999, 10001] as $i => $amount) {
            $this->paid("F{$i}", $amount);
            $this->refunded("F{$i}", $amount, $amount);
            $this->assertSame(['fecapme' => 0, 'opesware' => 0], $this->shares("F{$i}"), "amount {$amount}");
        }

        $this->assertSame(0, $this->ledgerBalances()['4012']);
        $this->assertSame(0, $this->ledgerBalances()['7091']);
        $this->assertSame(8, DB::table('revenue_allocations')->where('kind', 'reversal')->count());
    }

    public function test_a_partial_refund_is_proportional_with_the_residual_to_fecapme(): void
    {
        $this->paid('P1', 10001);
        $this->captureOutbox();
        $this->refunded('P1', 10001, 5001);

        $reversal = DB::table('revenue_allocations')->where('kind', 'reversal')->orderBy('beneficiary_id')->pluck('amount_minor')->map(fn ($v) => (int) $v)->all();
        $this->assertSame([-1400, -3601], $reversal); // 5001 x 72% = 3600.72 -> 3601
        $this->assertSame(['fecapme' => 1400, 'opesware' => 3600], $this->shares('P1'));
        $this->assertSame(-3600, $this->ledgerBalances()['4012']);
        $this->assertSame('reversal', $this->recordedEvents('revenue_share.allocation.recorded.v1')[0]['payload']['kind']);
    }

    public function test_a_refund_without_a_prior_allocation_uses_the_rule_of_the_payment_date(): void
    {
        $this->refunded('R1', 1000, 1000);

        $this->assertSame(['fecapme' => -280, 'opesware' => -720], $this->shares('R1'));
    }

    public function test_rule_changes_never_rewrite_history(): void
    {
        $admin = $this->financeAdmin();
        $this->paid('OLD', 10000, 'dues', 'mtn_momo', '2026-06-10T10:00:00Z');

        app(CommandBus::class)->dispatch(new SetSplitRule($admin->id, 'dues', '2026-07-01', ['opesware' => '50'], 'Avenant 2026'));
        $this->paid('BEFORE', 10000, 'dues', 'mtn_momo', '2026-06-30T10:00:00Z');
        $this->paid('AFTER', 10000, 'dues', 'mtn_momo', '2026-07-01T10:00:00Z');

        $this->assertSame(7200, $this->shares('OLD')['opesware']);
        $this->assertSame(7200, $this->shares('BEFORE')['opesware']);
        $this->assertSame(5000, $this->shares('AFTER')['opesware']);
        $this->assertSame(2, DB::table('revenue_allocations')->distinct()->pluck('rule_id')->count());

        // a refund of an old payment keeps the percentage originally applied
        $this->refunded('OLD', 10000, 10000, 'dues', 'mtn_momo', '2026-07-05T10:00:00Z');
        $this->assertSame(['fecapme' => 0, 'opesware' => 0], $this->shares('OLD'));
    }

    public function test_channels_are_classified(): void
    {
        $this->paid('M', 100, 'dues', 'mtn_momo', channel: 'mtn_momo');
        $this->paid('O', 100, 'dues', 'orange_money', channel: 'orange_money');
        $this->paid('B', 100, 'dues', 'manual', channel: 'manual');

        $this->assertSame(['B' => 'manual', 'M' => 'mtn', 'O' => 'orange'],
            DB::table('revenue_allocations')->orderBy('intent_id')->pluck('channel', 'intent_id')->all());
    }

    public function test_postings_use_the_sycebnl_chart_when_active(): void
    {
        config(['accounting.chart' => 'sycebnl']);
        $this->paid('S1', 1000);

        $entry = DB::table('ledger_entries')->where('source_type', 'revenue_share.allocation.recorded.v1')->first();
        $this->assertSame('sycebnl', $entry->chart);
        $this->assertSame(['4012', '7091'], DB::table('ledger_lines')->where('entry_id', $entry->id)->orderBy('account_code')->pluck('account_code')->all());
    }
}
