<?php

declare(strict_types=1);

namespace Tests\Feature\RevenueSharing;

use App\Models\User;
use Application\Accounting\Queries\GetFinanceReport;
use Application\RevenueSharing\Commands\RecordSettlement;
use Application\RevenueSharing\Commands\SetSplitRule;
use Application\RevenueSharing\Queries\GetBeneficiaryStatement;
use Application\RevenueSharing\Queries\GetRevenueShareSummary;
use Application\RevenueSharing\Services\Balances;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;
use Tests\Support\CapturesOutboxEvents;
use Tests\TestCase;

final class SettlementAndLedgerTest extends TestCase
{
    use CapturesOutboxEvents;
    use RefreshDatabase;
    use RevenueShareTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-15 12:00:00');
    }

    private function settle(User $actor, int $amount, string $method = 'mtn', string $on = '2026-04-01'): int
    {
        return app(CommandBus::class)->dispatch(new RecordSettlement($actor->id, 'opesware', $amount, $on, 'VIR-'.$amount, $method));
    }

    public function test_a_settlement_reduces_the_outstanding_balance_and_posts_the_payable(): void
    {
        $admin = $this->financeAdmin();
        $this->paid('I1', 10001);                          // opesware 7201
        $this->paid('I2', 5000, 'card_printing', 'orange_money', channel: 'orange_money'); // opesware 5000
        $this->captureOutbox();

        $id = $this->settle($admin, 7000, 'mtn');

        $this->assertSame(5201, app(Balances::class)->outstanding(2, null));
        $entry = DB::table('ledger_entries')->where('source_type', 'revenue_share.settlement.recorded.v1')->first();
        $this->assertSame((string) $id, $entry->source_id);
        $this->assertSame('MTN', $entry->journal_code);
        $this->assertSame($entry->id, DB::table('revenue_settlements')->where('id', $id)->value('ledger_entry_id'));
        $this->assertSame([['4012', 7000, 0], ['5521', 0, 7000]], DB::table('ledger_lines')->where('entry_id', $entry->id)->orderBy('account_code')
            ->get()->map(fn ($l) => [$l->account_code, (int) $l->debit_minor, (int) $l->credit_minor])->all());

        $this->assertSame(['settlement_id' => (string) $id, 'beneficiary' => 'opesware', 'amount_minor' => 7000, 'currency' => 'XAF',
            'settled_on' => '2026-04-01', 'method' => 'mtn', 'reference' => 'VIR-7000'], $this->recordedEvents('revenue_share.settlement.recorded.v1')[0]['payload']);
        $this->assertSame('settlement.recorded', DB::table('revenue_share_audit')->value('action'));
    }

    public function test_the_ledger_stays_balanced_and_the_payable_equals_the_outstanding_balance(): void
    {
        $admin = $this->financeAdmin();
        // the Accounting context's own postings (cash leg + dues accrual) run alongside
        $this->publish('dues.invoice.issued.v1', ['invoice_id' => 'D1', 'member_id' => 7, 'year' => 2026, 'amount_minor' => 10001, 'currency' => 'XAF', 'issued_at' => '2026-03-01']);
        $this->paid('I1', 10001);
        $this->publish('dues.invoice.paid.v1', ['invoice_id' => 'D1', 'member_id' => 7, 'amount_minor' => 10001, 'currency' => 'XAF', 'intent_id' => 'I1', 'paid_at' => '2026-03-02']);
        $this->paid('I2', 3, 'registration', 'orange_money', channel: 'orange_money');
        $this->paid('I3', 9999, 'certificate_printing', 'manual', channel: 'manual');
        $this->paid('I4', 777, 'donation');
        $this->refunded('I2', 3, 1);
        $this->settle($admin, 10000, 'bank');

        $b = $this->ledgerBalances();
        $this->assertSame(0, array_sum($b), 'every entry is balanced');
        $outstanding = app(Balances::class)->outstanding(2, null);
        $this->assertSame(7201 + 2 - 1 + 9999 - 10000, $outstanding);
        $this->assertSame(-$outstanding, $b['4012'], 'opesware_payable equals the outstanding Opesware balance');

        $tb = app(QueryBus::class)->ask(new GetFinanceReport($admin->id, 'trial-balance', ['from' => '2026-01-01', 'to' => '2026-12-31']));
        $this->assertSame($tb['totals']['debit_minor'], $tb['totals']['credit_minor']);
        $this->assertSame($tb['totals']['balance_debit_minor'], $tb['totals']['balance_credit_minor']);

        // FECAPME's income statement shows only FECAPME's share of the dues (10001 - 7201)
        $is = app(QueryBus::class)->ask(new GetFinanceReport($admin->id, 'income-statement', ['from' => '2026-01-01', 'to' => '2026-12-31']));
        $rows = collect($is['rows'])->keyBy('code');
        $this->assertSame(10001, $rows['7061']['amount_minor']);
        $this->assertSame(-(7201 + 1 + 9999), $rows['7091']['amount_minor']);
    }

    public function test_a_settlement_cannot_exceed_what_is_owed(): void
    {
        $admin = $this->financeAdmin();
        $this->paid('I1', 1000); // 720

        try {
            $this->settle($admin, 721);
            $this->fail('expected a conflict');
        } catch (RuleViolation $e) {
            $this->assertSame(409, $e->status());
        }
        $this->assertSame(0, DB::table('revenue_settlements')->count());
    }

    public function test_settlement_validation(): void
    {
        $admin = $this->financeAdmin();
        $this->paid('I1', 1000);
        $bus = app(CommandBus::class);

        foreach ([
            new RecordSettlement($admin->id, 'fecapme', 10, '2026-04-01', 'R', 'bank'),
            new RecordSettlement($admin->id, 'opesware', 0, '2026-04-01', 'R', 'bank'),
            new RecordSettlement($admin->id, 'opesware', 10, '2026-12-01', 'R', 'bank'),
            new RecordSettlement($admin->id, 'opesware', 10, '2026-04-01', ' ', 'bank'),
            new RecordSettlement($admin->id, 'opesware', 10, '2026-04-01', 'R', 'paypal'),
        ] as $command) {
            try {
                $bus->dispatch($command);
                $this->fail('expected a validation error');
            } catch (RuleViolation $e) {
                $this->assertSame(422, $e->status());
            }
        }
    }

    public function test_only_finance_staff_write(): void
    {
        $this->paid('I1', 1000);
        $bus = app(CommandBus::class);

        foreach ([User::factory()->create(['is_admin' => false]), User::factory()->create(['is_admin' => true, 'is_finance' => false])->fresh(), $this->operatorUser()] as $user) {
            foreach ([
                new RecordSettlement($user->id, 'opesware', 10, '2026-04-01', 'R', 'bank'),
                new SetSplitRule($user->id, 'dues', '2026-07-01', ['opesware' => '50'], 'x'),
            ] as $command) {
                try {
                    $bus->dispatch($command);
                    $this->fail('expected forbidden');
                } catch (RuleViolation $e) {
                    $this->assertSame(403, $e->status());
                }
            }
        }
        $this->assertSame(0, DB::table('revenue_settlements')->count());
    }

    public function test_rule_changes_are_validated_versioned_and_audited(): void
    {
        $admin = $this->financeAdmin();
        $bus = app(CommandBus::class);
        $this->captureOutbox();

        $id = $bus->dispatch(new SetSplitRule($admin->id, 'dues', '2026-07-01', ['opesware' => '65.5'], 'Avenant'));
        $this->assertSame([['fecapme', 3450], ['opesware', 6550]], DB::table('revenue_split_rule_shares as s')->join('revenue_beneficiaries as b', 'b.id', '=', 's.beneficiary_id')
            ->where('rule_id', $id)->orderBy('b.code')->get()->map(fn ($r) => [$r->code, (int) $r->percent_bp])->all());
        $audit = DB::table('revenue_share_audit')->first();
        $this->assertSame('rule.set', $audit->action);
        $this->assertSame(['fecapme' => 2800, 'opesware' => 7200], json_decode($audit->data, true)['previous_shares_bp']);
        $this->assertCount(1, $this->recordedEvents('revenue_share.rule.changed.v1'));

        foreach ([
            [new SetSplitRule($admin->id, 'dues', '2026-06-14', ['opesware' => '50'], 'past'), 422],
            [new SetSplitRule($admin->id, 'dues', '2026-07-01', ['opesware' => '50'], 'same day'), 409],
            [new SetSplitRule($admin->id, 'dues', '2026-08-01', ['opesware' => '101'], 'too much'), 422],
            [new SetSplitRule($admin->id, 'dues', '2026-08-01', ['fecapme' => '50'], 'residual'), 422],
            [new SetSplitRule($admin->id, 'dues', '2026-08-01', ['opesware' => '50'], ' '), 422],
            [new SetSplitRule($admin->id, 'Bad Purpose', '2026-08-01', ['opesware' => '50'], 'x'), 422],
        ] as [$command, $status]) {
            try {
                $bus->dispatch($command);
                $this->fail('expected '.$status);
            } catch (RuleViolation $e) {
                $this->assertSame($status, $e->status(), $e->getMessage());
            }
        }
    }

    public function test_summary_and_statement(): void
    {
        $admin = $this->financeAdmin();
        $this->paid('I1', 10001);
        $this->paid('I2', 5000, 'card_printing', 'orange_money', channel: 'orange_money');
        $this->paid('I3', 100, 'mystery');
        $this->refunded('I1', 10001, 1);
        $this->settle($admin, 7000, 'bank', '2026-03-20');

        $s = app(QueryBus::class)->ask(new GetRevenueShareSummary($admin->id, '2026-03-01', '2026-03-31'));
        $this->assertSame(15101, $s['collected_minor']);
        $this->assertSame(1, $s['refunded_minor']);
        $this->assertSame(1, $s['unmapped_payments']);
        $by = collect($s['beneficiaries'])->keyBy('beneficiary');
        $this->assertSame(7201 + 5000 - 1, $by['opesware']['share_minor']);
        $this->assertSame(2800 + 100, $by['fecapme']['share_minor']);
        $this->assertSame(7000, $by['opesware']['settled_minor']);
        $this->assertSame(5200, $by['opesware']['outstanding_minor']);
        $this->assertSame($s['net_collected_minor'], $by['opesware']['share_minor'] + $by['fecapme']['share_minor']);
        $channels = collect($s['by_channel'])->keyBy('key');
        $this->assertSame(5000, $channels['orange']['opesware_minor']);
        $this->assertSame(10001 + 100 - 1, $channels['mtn']['gross_minor']);
        $this->assertSame(0, collect($s['by_purpose'])->keyBy('key')['mystery']['opesware_minor']);

        $st = app(QueryBus::class)->ask(new GetBeneficiaryStatement($admin->id, 'opesware', '2026-03-01', '2026-03-31'));
        $this->assertSame(0, $st['opening_minor']);
        $this->assertSame(5200, $st['closing_minor']);
        $this->assertSame(7000, $st['settled_minor']);
        $this->assertSame(12200, $st['allocated_minor']);

        $april = app(QueryBus::class)->ask(new GetBeneficiaryStatement($admin->id, 'opesware', '2026-04-01', '2026-04-30'));
        $this->assertSame(5200, $april['opening_minor']);
        $this->assertSame(5200, $april['closing_minor']);
    }
}
