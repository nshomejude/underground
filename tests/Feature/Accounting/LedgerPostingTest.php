<?php

declare(strict_types=1);

namespace Tests\Feature\Accounting;

use Application\Accounting\Commands\ClosePeriod;
use Application\Accounting\Commands\PostManualEntry;
use Application\Accounting\Commands\ReverseEntry;
use Application\Accounting\Queries\GetFinanceReport;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;
use Tests\Support\CapturesOutboxEvents;
use Tests\TestCase;
use Throwable;

final class LedgerPostingTest extends TestCase
{
    use AccountingTestHelpers;
    use CapturesOutboxEvents;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-15 12:00:00');
    }

    public function test_both_charts_are_seeded_with_a_hierarchy(): void
    {
        $this->assertSame(['sycebnl', 'syscohada'], DB::table('ledger_charts')->orderBy('code')->pluck('code')->all());

        $mtn = DB::table('ledger_accounts')->where('chart', 'syscohada')->where('code', '5521')->first();
        $parent = DB::table('ledger_accounts')->where('id', $mtn->parent_id)->first();
        $this->assertSame('55', $parent->code);
        $this->assertSame('5', DB::table('ledger_accounts')->where('id', $parent->parent_id)->value('code'));
        $this->assertSame(6, DB::table('ledger_journals')->count());
    }

    public function test_a_payment_event_posts_once_even_when_replayed(): void
    {
        config(['revenue_share.post_to_ledger' => false]); // the revenue-share split posting is covered in tests/Feature/RevenueSharing
        $this->captureOutbox();
        $uuid = $this->publish('payments.payment.succeeded.v1', $this->payment());
        $this->publish('payments.payment.succeeded.v1', $this->payment(), $uuid); // same uuid
        $this->publish('payments.payment.succeeded.v1', $this->payment()); // re-emitted with a new uuid

        $this->assertSame(1, DB::table('ledger_entries')->count());
        $entry = DB::table('ledger_entries')->first();
        $this->assertSame('MTN-2026-000001', $entry->number);
        $this->assertSame('TX-I1', $entry->reference);
        $this->assertSame(['4710' => -25000, '5521' => 25000], $this->balances());

        $posted = $this->recordedEvents('accounting.entry.posted.v1');
        $this->assertCount(1, $posted);
        $this->assertSame(['entry_id' => (string) $entry->id, 'journal' => 'MTN', 'total_minor' => 25000, 'currency' => 'XAF',
            'source_type' => 'payments.payment.succeeded.v1', 'source_id' => 'I1'], $posted[0]['payload']);
    }

    public function test_dues_accrual_and_payment_clear_the_suspense_account_and_issue_documents(): void
    {
        $this->publish('dues.invoice.issued.v1', ['invoice_id' => 'D1', 'member_id' => 7, 'company_id' => null, 'year' => 2026, 'amount_minor' => 25000, 'currency' => 'XAF', 'due_date' => '2026-03-31', 'issued_at' => '2026-03-01']);
        $this->publish('payments.payment.succeeded.v1', $this->payment());
        $this->publish('dues.invoice.paid.v1', ['invoice_id' => 'D1', 'member_id' => 7, 'company_id' => null, 'amount_minor' => 25000, 'currency' => 'XAF', 'intent_id' => 'I1', 'paid_at' => '2026-03-02']);

        $b = $this->balances();
        $this->assertSame(0, $b['4710']); // suspense nets out
        $this->assertSame(0, $b['4111']); // receivable settled
        $this->assertSame(25000, $b['5521']);
        $this->assertSame(-25000, $b['7061']);

        $this->assertSame(['FAC-2026-000001'], DB::table('ledger_documents')->where('kind', 'invoice')->pluck('number')->all());
        $this->assertSame(['REC-2026-000001'], DB::table('ledger_documents')->where('kind', 'receipt')->pluck('number')->all());
    }

    public function test_project_contribution_and_expense_track_restricted_funds_per_project(): void
    {
        $this->publish('payments.payment.succeeded.v1', $this->payment('I3', 50000, 'orange_money'));
        $this->publish('projects.contribution.confirmed.v1', ['contribution_id' => 'C1', 'project_id' => 3, 'member_id' => null, 'amount_minor' => 50000, 'currency' => 'XAF', 'intent_id' => 'I3', 'confirmed_at' => '2026-03-02']);
        $this->publish('projects.expense.recorded.v1', ['expense_id' => 'E1', 'project_id' => 3, 'amount_minor' => 20000, 'currency' => 'XAF', 'category' => 'materiel', 'recorded_by' => 1, 'recorded_at' => '2026-03-04']);

        $report = $this->app->make(QueryBus::class)->ask(new GetFinanceReport($this->financeAdmin()->id, 'projects', ['from' => '2026-01-01', 'to' => '2026-12-31']));

        $this->assertSame([['project_id' => 3, 'received_minor' => 50000, 'spent_minor' => 20000, 'available_minor' => 30000]], $report['rows']);
        $this->assertSame(50000, $this->balances()['5522']);
    }

    public function test_refund_and_subscription_post(): void
    {
        $this->publish('plans.subscription.activated.v1', ['subscription_id' => 'S1', 'member_id' => 7, 'plan_id' => 2, 'period_start' => '2026-03-01', 'period_end' => '2027-02-28', 'amount_minor' => 100000, 'currency' => 'XAF', 'intent_id' => null]);
        $this->publish('payments.payment.refunded.v1', $this->payment() + ['refunded_amount_minor' => 5000, 'refunded_at' => '2026-03-03T10:00:00Z']);

        $b = $this->balances();
        $this->assertSame(100000, $b['4111']);
        $this->assertSame(-100000, $b['7062']);
        $this->assertSame(5000, $b['7090']);
        $this->assertSame(-5000, $b['5521']);
    }

    public function test_switching_to_sycebnl_changes_codes_not_rules(): void
    {
        config(['accounting.chart' => 'sycebnl']);
        $this->publish('dues.invoice.issued.v1', ['invoice_id' => 'D1', 'member_id' => 7, 'year' => 2026, 'amount_minor' => 1000, 'currency' => 'XAF']);

        $this->assertSame(['4111' => 1000, '7561' => -1000], $this->balances());
        $this->assertSame('sycebnl', DB::table('ledger_entries')->value('chart'));
    }

    public function test_manual_entry_numbers_are_gap_free_per_journal_and_year(): void
    {
        $admin = $this->financeAdmin();
        foreach (['2026-03-01', '2026-03-02', '2027-01-05'] as $date) {
            $this->manual($admin->id, $date);
        }
        try {
            $this->manual($admin->id, '2026-03-03', 999); // unbalanced: no number consumed
        } catch (RuleViolation) {
        }
        $this->manual($admin->id, '2026-03-04');

        $this->assertSame(['OD-2026-000001', 'OD-2026-000002', 'OD-2026-000003', 'OD-2027-000001'],
            DB::table('ledger_entries')->orderBy('number')->pluck('number')->all());
    }

    public function test_a_closed_period_rejects_postings_and_late_events_go_to_today(): void
    {
        $admin = $this->financeAdmin();
        $bus = $this->app->make(CommandBus::class);
        $this->manual($admin->id, '2026-03-01');
        $bus->dispatch(new ClosePeriod($admin->id, 2026, 3));

        try {
            $this->manual($admin->id, '2026-03-10');
            $this->fail('Posting into a closed period must fail.');
        } catch (RuleViolation $e) {
            $this->assertSame(409, $e->status());
        }

        $this->publish('payments.payment.succeeded.v1', $this->payment('LATE', 100, 'mtn_momo', '2026-03-20T10:00:00Z'));
        $this->assertSame('2026-06-15', substr((string) DB::table('ledger_entries')->where('source_id', 'LATE')->value('entry_date'), 0, 10));

        $this->expectException(RuleViolation::class);
        $bus->dispatch(new ClosePeriod($admin->id, 2026, 3));
    }

    public function test_closing_a_year_closes_every_month(): void
    {
        $admin = $this->financeAdmin();
        $this->app->make(CommandBus::class)->dispatch(new ClosePeriod($admin->id, 2025, null));

        $this->assertSame(12, DB::table('ledger_periods')->where('year', 2025)->where('status', 'closed')->count());
        $this->assertSame('closed', DB::table('ledger_fiscal_years')->where('year', 2025)->value('status'));
        $this->assertSame(1, DB::table('ledger_audit')->where('action', 'year.closed')->count());

        $this->expectException(RuleViolation::class);
        $this->manual($admin->id, '2025-12-31');
    }

    public function test_reversal_nets_to_zero_and_only_once(): void
    {
        $admin = $this->financeAdmin();
        $id = $this->manual($admin->id, '2026-03-01');
        $bus = $this->app->make(CommandBus::class);
        $reversal = $bus->dispatch(new ReverseEntry($admin->id, $id, 'erreur de saisie'));

        $this->assertSame($id, (int) DB::table('ledger_entries')->where('id', $reversal)->value('reversal_of'));
        $this->assertSame([], array_filter($this->balances()));

        $this->expectException(RuleViolation::class);
        $bus->dispatch(new ReverseEntry($admin->id, $id, 'again'));
    }

    public function test_trial_balance_totals_are_equal_and_balance_sheet_balances(): void
    {
        config(['revenue_share.post_to_ledger' => false]); // the operator's share is covered in tests/Feature/RevenueSharing
        $this->publish('dues.invoice.issued.v1', ['invoice_id' => 'D1', 'member_id' => 7, 'year' => 2026, 'amount_minor' => 25000, 'currency' => 'XAF', 'issued_at' => '2026-03-01']);
        $this->publish('payments.payment.succeeded.v1', $this->payment());
        $this->publish('projects.expense.recorded.v1', ['expense_id' => 'E1', 'project_id' => 3, 'amount_minor' => 7000, 'currency' => 'XAF', 'category' => 'x', 'recorded_by' => 1, 'recorded_at' => '2026-03-04']);
        $this->manual($this->financeAdmin()->id, '2026-03-05');

        $q = $this->app->make(QueryBus::class);
        $admin = $this->financeAdmin()->id;
        $tb = $q->ask(new GetFinanceReport($admin, 'trial-balance', ['from' => '2026-01-01', 'to' => '2026-12-31']));
        $this->assertSame($tb['totals']['debit_minor'], $tb['totals']['credit_minor']);
        $this->assertSame($tb['totals']['balance_debit_minor'], $tb['totals']['balance_credit_minor']);

        $bs = $q->ask(new GetFinanceReport($admin, 'balance-sheet', ['to' => '2026-12-31']));
        $this->assertSame($bs['totals']['assets_minor'], $bs['totals']['liabilities_minor']);

        $is = $q->ask(new GetFinanceReport($admin, 'income-statement', ['from' => '2026-01-01', 'to' => '2026-12-31']));
        $this->assertSame($is['totals']['result_minor'], $bs['totals']['result_minor']);
        $this->assertSame(25000 + 7000 - 7000, $is['totals']['result_minor']); // dues + released funds - project expense

        $gl = $q->ask(new GetFinanceReport($admin, 'general-ledger', ['account' => '5521', 'from' => '2026-01-01', 'to' => '2026-12-31']));
        $this->assertSame(25000 + 1000, $gl['totals']['closing_minor']);

        $cash = $q->ask(new GetFinanceReport($admin, 'cash-position', ['to' => '2026-12-31']));
        $this->assertSame(25000, collect($cash['rows'])->firstWhere('code', '5521')['balance_minor'] - 1000);
    }

    public function test_postgres_rejects_unbalanced_and_mutated_rows(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Database-level ledger constraints are PostgreSQL only.');
        }

        $id = $this->manual($this->financeAdmin()->id, '2026-03-01');

        foreach ([
            fn () => DB::table('ledger_lines')->where('entry_id', $id)->update(['debit_minor' => 1]),
            fn () => DB::table('ledger_entries')->where('id', $id)->delete(),
            fn () => DB::table('ledger_lines')->insert(['entry_id' => $id, 'account_id' => DB::table('ledger_lines')->value('account_id'), 'account_code' => '5210',
                'debit_minor' => 5, 'credit_minor' => 0, 'currency' => 'XAF', 'entry_date' => '2026-03-01']),
        ] as $i => $mutation) {
            try {
                DB::transaction(function () use ($mutation): void {
                    $mutation();
                    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
                });
                $this->fail("Mutation {$i} should have been rejected.");
            } catch (Throwable $e) {
                $this->assertStringContainsString('ledger', $e->getMessage());
            }
        }
    }

    private function manual(int $actor, string $date, int $credit = 1000): int
    {
        return (int) $this->app->make(CommandBus::class)->dispatch(new PostManualEntry($actor, 'OD', $date, 'Apport', [
            ['account_code' => '5521', 'debit_minor' => 1000],
            ['account_code' => '1010', 'credit_minor' => $credit],
        ]));
    }
}
