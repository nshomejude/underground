<?php

declare(strict_types=1);

namespace Tests\Unit\Dues;

use DateTimeImmutable;
use Domain\Dues\DuesInvoice;
use Domain\Dues\DuesSchedule;
use Domain\Dues\InvoiceNumber;
use Domain\Plans\Subscriptions\SubscriptionPeriod;
use Domain\Shared\Exceptions\RuleViolation;
use PHPUnit\Framework\TestCase;

final class DuesInvoiceTest extends TestCase
{
    private function schedule(int $amount = 50_000, int $grace = 30): DuesSchedule
    {
        return new DuesSchedule(7, 'micro-small-enterprise', 2026, $amount, 'XAF', new DateTimeImmutable('2026-03-31'), $grace);
    }

    private function invoice(): DuesInvoice
    {
        $invoice = DuesInvoice::issue('FECAPME-DUES-2026-00001', 5, null, $this->schedule(), new DateTimeImmutable('2026-01-02'));
        $invoice->assignId(11);

        return $invoice;
    }

    public function test_numbers_are_zero_padded_per_year(): void
    {
        $this->assertSame('FECAPME-DUES-2026-00042', InvoiceNumber::format(2026, 42));
        $this->assertSame('FECAPME-DUES-2027-12345', InvoiceNumber::format(2027, 12345));
    }

    public function test_issuing_records_the_contract_payload(): void
    {
        $invoice = $this->invoice();
        $events = $invoice->releaseEvents();

        $this->assertCount(1, $events);
        $this->assertSame('dues.invoice.issued.v1', $events[0]->type());
        $this->assertSame([
            'invoice_id' => '11', 'member_id' => 5, 'company_id' => null, 'year' => 2026,
            'amount_minor' => 50_000, 'currency' => 'XAF', 'due_date' => '2026-03-31',
        ], $events[0]->payload());
        $this->assertSame('2026-04-30', $invoice->graceUntil->format('Y-m-d'));
    }

    public function test_overdue_and_grace_are_derived_from_dates(): void
    {
        $invoice = $this->invoice();

        $this->assertFalse($invoice->isOverdue(new DateTimeImmutable('2026-03-31')));
        $this->assertTrue($invoice->isOverdue(new DateTimeImmutable('2026-04-01')));
        $this->assertFalse($invoice->isBeyondGrace(new DateTimeImmutable('2026-04-30')));
        $this->assertTrue($invoice->isBeyondGrace(new DateTimeImmutable('2026-05-01')));
    }

    public function test_paying_settles_once_and_duplicates_are_ignored(): void
    {
        $invoice = $this->invoice();
        $invoice->releaseEvents();

        $this->assertTrue($invoice->markPaid('01INTENT', 50_000, 'XAF', new DateTimeImmutable('2026-02-01T10:00:00+00:00')));
        $this->assertFalse($invoice->markPaid('01INTENT', 50_000, 'XAF', new DateTimeImmutable('2026-02-01T10:05:00+00:00')));
        $this->assertSame(DuesInvoice::PAID, $invoice->status());
        $this->assertFalse($invoice->isBeyondGrace(new DateTimeImmutable('2027-01-01')));

        $events = $invoice->releaseEvents();
        $this->assertCount(1, $events);
        $this->assertSame('dues.invoice.paid.v1', $events[0]->type());
        $this->assertSame('01INTENT', $events[0]->payload()['intent_id']);
        $this->assertSame('2026-02-01T10:00:00+00:00', $events[0]->payload()['paid_at']);
    }

    public function test_short_payments_and_other_currencies_do_not_settle(): void
    {
        $invoice = $this->invoice();

        foreach ([[49_999, 'XAF'], [50_000, 'USD']] as [$amount, $currency]) {
            try {
                $invoice->markPaid('01X', $amount, $currency, new DateTimeImmutable);
                $this->fail('expected a rule violation');
            } catch (RuleViolation $e) {
                $this->assertSame('amount_minor', $e->field());
            }
        }
        $this->assertSame(DuesInvoice::ISSUED, $invoice->status());
    }

    public function test_waiving_needs_a_reason_and_closes_the_invoice(): void
    {
        $invoice = $this->invoice();

        try {
            $invoice->waive(1, ' no ');
            $this->fail('expected a rule violation');
        } catch (RuleViolation $e) {
            $this->assertSame('reason', $e->field());
        }

        $invoice->waive(1, 'Hardship agreed by the board');
        $this->assertSame(DuesInvoice::WAIVED, $invoice->status());
        $this->assertSame('Hardship agreed by the board', $invoice->waivedReason());

        $this->expectException(RuleViolation::class);
        $invoice->markPaid('01Y', 50_000, 'XAF', new DateTimeImmutable);
    }

    public function test_schedules_reject_non_positive_amounts(): void
    {
        $this->expectException(RuleViolation::class);
        $this->schedule(0);
    }

    public function test_subscription_periods_extend_running_ones(): void
    {
        $fresh = SubscriptionPeriod::for('year', new DateTimeImmutable('2026-10-07 15:00'));
        $this->assertSame(['2026-10-07', '2027-10-06'], [$fresh->start->format('Y-m-d'), $fresh->end->format('Y-m-d')]);

        $renewal = SubscriptionPeriod::for('year', new DateTimeImmutable('2026-10-07'), new DateTimeImmutable('2026-12-31'));
        $this->assertSame(['2027-01-01', '2027-12-31'], [$renewal->start->format('Y-m-d'), $renewal->end->format('Y-m-d')]);

        $lapsed = SubscriptionPeriod::for('month', new DateTimeImmutable('2026-10-07'), new DateTimeImmutable('2026-01-31'));
        $this->assertSame(['2026-10-07', '2026-11-06'], [$lapsed->start->format('Y-m-d'), $lapsed->end->format('Y-m-d')]);

        $this->expectException(RuleViolation::class);
        SubscriptionPeriod::for('by_invitation', new DateTimeImmutable);
    }
}
