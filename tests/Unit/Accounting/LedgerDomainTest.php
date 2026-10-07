<?php

declare(strict_types=1);

namespace Tests\Unit\Accounting;

use DateTimeImmutable;
use Domain\Accounting\Chart\ChartCatalogue;
use Domain\Accounting\Entries\EntryDraft;
use Domain\Accounting\Entries\EntryLine;
use Domain\Accounting\Posting\PostingRules;
use Domain\Shared\Exceptions\RuleViolation;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class LedgerDomainTest extends TestCase
{
    private function draft(array $lines): EntryDraft
    {
        return new EntryDraft('OD', new DateTimeImmutable('2026-03-01'), 'Test', $lines, 'XAF', 'test', '1');
    }

    public function test_a_balanced_entry_is_accepted(): void
    {
        $draft = $this->draft([EntryLine::debit('bank', 5000), EntryLine::credit('dues_revenue', 3000), EntryLine::credit('subscription_revenue', 2000)]);

        $this->assertSame(5000, $draft->totalDebit());
        $this->assertSame(5000, $draft->totalCredit());
    }

    public function test_an_unbalanced_entry_is_rejected(): void
    {
        $this->expectException(RuleViolation::class);
        $this->draft([EntryLine::debit('bank', 5000), EntryLine::credit('dues_revenue', 4999)]);
    }

    public function test_a_single_line_entry_is_rejected(): void
    {
        $this->expectException(RuleViolation::class);
        $this->draft([EntryLine::debit('bank', 0 + 1)]);
    }

    public function test_a_line_is_one_sided_and_positive(): void
    {
        $this->expectException(RuleViolation::class);
        EntryLine::debit('bank', 0);
    }

    public function test_a_negative_amount_is_rejected(): void
    {
        $this->expectException(RuleViolation::class);
        EntryLine::credit('bank', -10);
    }

    public function test_property_random_balanced_entries_always_balance_and_mirrors_net_to_zero(): void
    {
        mt_srand(42);
        for ($i = 0; $i < 200; $i++) {
            $lines = [];
            $total = 0;
            for ($n = mt_rand(1, 6); $n > 0; $n--) {
                $amount = mt_rand(1, 10_000_000);
                $total += $amount;
                $lines[] = EntryLine::debit('bank', $amount);
            }
            $remaining = $total;
            while ($remaining > 0) {
                $part = $remaining === 1 ? 1 : mt_rand(1, $remaining);
                $lines[] = EntryLine::credit('dues_revenue', $part);
                $remaining -= $part;
            }

            $draft = $this->draft($lines);
            $mirror = $this->draft(array_map(static fn (EntryLine $l) => $l->mirrored(), $lines));

            $this->assertSame($draft->totalDebit(), $draft->totalCredit());
            $this->assertSame(0, $draft->totalDebit() - $mirror->totalCredit());
        }
    }

    /** @return array<string, array{string, array<string, mixed>}> */
    public static function events(): array
    {
        $payment = ['intent_id' => 'I1', 'purpose' => 'dues', 'payable_type' => 'dues_invoice', 'payable_id' => '9', 'member_id' => 7,
            'amount_minor' => 25000, 'currency' => 'XAF', 'channel' => 'mobile', 'provider' => 'mtn_momo', 'provider_transaction_id' => 'MTN-1', 'succeeded_at' => '2026-03-02T10:00:00Z'];

        return [
            'payment succeeded' => ['payments.payment.succeeded.v1', $payment],
            'payment refunded' => ['payments.payment.refunded.v1', $payment + ['refunded_amount_minor' => 5000, 'refunded_at' => '2026-03-03T10:00:00Z']],
            'dues issued' => ['dues.invoice.issued.v1', ['invoice_id' => 'D1', 'member_id' => 7, 'company_id' => null, 'year' => 2026, 'amount_minor' => 25000, 'currency' => 'XAF', 'due_date' => '2026-03-31']],
            'dues paid' => ['dues.invoice.paid.v1', ['invoice_id' => 'D1', 'member_id' => 7, 'company_id' => null, 'amount_minor' => 25000, 'currency' => 'XAF', 'intent_id' => 'I1', 'paid_at' => '2026-03-02']],
            'plan activated' => ['plans.subscription.activated.v1', ['subscription_id' => 'S1', 'member_id' => 7, 'plan_id' => 2, 'period_start' => '2026-03-01', 'period_end' => '2027-02-28', 'amount_minor' => 100000, 'currency' => 'XAF', 'intent_id' => 'I2']],
            'contribution' => ['projects.contribution.confirmed.v1', ['contribution_id' => 'C1', 'project_id' => 3, 'member_id' => null, 'amount_minor' => 50000, 'currency' => 'XAF', 'intent_id' => 'I3', 'confirmed_at' => '2026-03-02']],
            'expense' => ['projects.expense.recorded.v1', ['expense_id' => 'E1', 'project_id' => 3, 'amount_minor' => 20000, 'currency' => 'XAF', 'category' => 'materiel', 'recorded_by' => 1, 'recorded_at' => '2026-03-04']],
        ];
    }

    #[DataProvider('events')]
    public function test_every_posting_rule_produces_a_balanced_entry_on_mapped_accounts(string $type, array $payload): void
    {
        $rules = new PostingRules((array) config('accounting.providers'));
        $draft = $rules->draftFor($type, $payload, new DateTimeImmutable('2026-03-05'));

        $this->assertNotNull($draft);
        $this->assertSame($draft->totalDebit(), $draft->totalCredit());

        foreach (array_keys(ChartCatalogue::CHARTS) as $chart) {
            $codes = array_map('strval', array_keys(ChartCatalogue::accounts($chart)));
            foreach ($draft->lines as $line) {
                $code = config("accounting.map.{$chart}.{$line->account}");
                $this->assertNotNull($code, "{$line->account} is not mapped in {$chart}");
                $this->assertContains($code, $codes, "{$code} is not seeded in {$chart}");
            }
        }
    }

    public function test_payment_clearing_account_follows_the_provider(): void
    {
        $rules = new PostingRules((array) config('accounting.providers'));
        $base = ['intent_id' => 'I', 'amount_minor' => 100, 'currency' => 'XAF', 'purpose' => 'dues'];

        $mtn = $rules->draftFor('payments.payment.succeeded.v1', $base + ['provider' => 'mtn_momo'], new DateTimeImmutable);
        $orange = $rules->draftFor('payments.payment.succeeded.v1', $base + ['provider' => 'orange_money'], new DateTimeImmutable);
        $other = $rules->draftFor('payments.payment.succeeded.v1', $base + ['provider' => 'fake'], new DateTimeImmutable);

        $this->assertSame(['MTN', 'mtn_clearing'], [$mtn->journal, $mtn->lines[0]->account]);
        $this->assertSame(['OM', 'orange_clearing'], [$orange->journal, $orange->lines[0]->account]);
        $this->assertSame(['BQ', 'bank'], [$other->journal, $other->lines[0]->account]);
    }

    public function test_every_logical_account_is_mapped_in_both_charts_and_seeded(): void
    {
        $sys = (array) config('accounting.map.syscohada');
        $nbl = (array) config('accounting.map.sycebnl');

        $this->assertSame(array_keys($sys), array_keys($nbl));
        foreach (['syscohada' => $sys, 'sycebnl' => $nbl] as $chart => $map) {
            $codes = array_map('strval', array_keys(ChartCatalogue::accounts($chart)));
            foreach ($map as $logical => $code) {
                $this->assertContains($code, $codes, "{$chart}: {$logical} => {$code} not seeded");
            }
        }
        $this->assertNotSame($sys['dues_revenue'], $nbl['dues_revenue']);
    }

    public function test_zero_amount_events_post_nothing(): void
    {
        $rules = new PostingRules((array) config('accounting.providers'));

        $this->assertNull($rules->draftFor('dues.invoice.issued.v1', ['invoice_id' => 'x', 'amount_minor' => 0], new DateTimeImmutable));
        $this->assertNull($rules->draftFor('network.connection.accepted.v1', ['amount_minor' => 10], new DateTimeImmutable));
    }
}
