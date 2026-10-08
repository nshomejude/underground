<?php

declare(strict_types=1);

namespace Tests\Feature\Dues;

use App\Models\User;
use Application\Dues\Commands\IssueDuesInvoices;
use Application\Dues\Commands\PayDuesInvoice;
use Application\Dues\Commands\SendDuesReminders;
use Application\Dues\Commands\WaiveDuesInvoice;
use Domain\Shared\Contracts\CompanyStanding;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Infrastructure\Fees\RegistrationAwareCompanyStanding;
use Infrastructure\Notifications\Dues\DuesReminderNotification;
use Infrastructure\Persistence\Eloquent\Dues\DuesAwareCompanyStanding;
use Infrastructure\Persistence\Eloquent\Dues\DuesInvoiceRecord;
use Shared\Bus\CommandBus;

final class DuesInvoicesTest extends DuesTestCase
{
    private function bus(): CommandBus
    {
        return $this->app->make(CommandBus::class);
    }

    public function test_issuing_invoices_approved_members_of_scheduled_tiers_once_with_gapless_numbers(): void
    {
        $this->travelTo('2026-01-02 08:00');
        $this->captureOutbox();
        $this->schedule('micro-small-enterprise');
        $alice = $this->member('Alice', 'micro-small-enterprise');
        $this->member('Bruno', 'standard-company'); // no schedule for this tier
        User::factory()->create(); // not a member

        $this->assertSame(1, $this->bus()->dispatch(new IssueDuesInvoices(2026)));
        $this->assertSame(0, $this->bus()->dispatch(new IssueDuesInvoices(2026)));

        $carol = $this->member('Carol', 'micro-small-enterprise');
        $this->assertSame(1, $this->bus()->dispatch(new IssueDuesInvoices(2026)));

        $numbers = DuesInvoiceRecord::query()->orderBy('id')->pluck('number', 'user_id')->all();
        $this->assertSame([$alice->id => 'FECAPME-DUES-2026-00001', $carol->id => 'FECAPME-DUES-2026-00002'], $numbers);

        $events = $this->recordedEvents('dues.invoice.issued.v1');
        $this->assertCount(2, $events);
        $first = DuesInvoiceRecord::query()->where('user_id', $alice->id)->firstOrFail();
        $this->assertSame([
            'invoice_id' => (string) $first->id, 'member_id' => $alice->id, 'company_id' => null, 'year' => 2026,
            'amount_minor' => 50_000, 'currency' => 'XAF', 'due_date' => '2026-03-31',
        ], $events[0]['payload']);
        $this->assertSame('issued', DB::table('dues_invoice_history')->where('invoice_id', $first->id)->value('to_status'));
    }

    public function test_paying_starts_a_dues_payment_and_the_succeeded_event_settles_the_invoice_once(): void
    {
        $this->schedule();
        $alice = $this->member('Alice', 'micro-small-enterprise');
        $this->bus()->dispatch(new IssueDuesInvoices(2026));
        $invoice = DuesInvoiceRecord::query()->firstOrFail();

        $response = $this->actingAs($alice)->post(route('account.dues.pay', $invoice->id), ['msisdn' => '6 70 00 00 00', 'channel' => 'mtn_momo']);

        $this->assertCount(1, $this->initiatedPayments);
        $command = $this->initiatedPayments[0];
        $this->assertSame(['dues', 'dues_invoice', (string) $invoice->id, $alice->id, 50_000, 'XAF', 'mtn_momo', '+237670000000'],
            [$command->purpose, $command->payableType, $command->payableId, $command->payerUserId, $command->amountMinor, $command->currency, $command->channel, $command->msisdn]);
        $intentId = (string) $invoice->fresh()->intent_id;
        $response->assertRedirect('/payments/'.$intentId);

        $this->captureOutbox();
        $event = (string) Str::uuid();
        $this->publishPayment('succeeded', 'dues', 'dues_invoice', $invoice->id, $intentId, 50_000, $alice->id, uuid: $event);
        $this->publishPayment('succeeded', 'dues', 'dues_invoice', $invoice->id, $intentId, 50_000, $alice->id, uuid: $event);
        $this->publishPayment('succeeded', 'dues', 'dues_invoice', $invoice->id, $intentId, 50_000, $alice->id);
        // Other purposes are ignored.
        $this->publishPayment('succeeded', 'project_contribution', 'project', $invoice->id, 'X', 50_000);

        $invoice->refresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertSame('2026-02-01', $invoice->paid_at->format('Y-m-d'));
        $paid = $this->recordedEvents('dues.invoice.paid.v1');
        $this->assertCount(1, $paid);
        $this->assertSame(['invoice_id', 'member_id', 'company_id', 'amount_minor', 'currency', 'intent_id', 'paid_at'], array_keys($paid[0]['payload']));
        $this->assertSame($intentId, $paid[0]['payload']['intent_id']);

        try {
            $this->bus()->dispatch(new PayDuesInvoice($alice->id, $invoice->id, '+237670000000', null, 'k2'));
            $this->fail('a paid invoice cannot be paid again');
        } catch (RuleViolation $e) {
            $this->assertSame(409, $e->status());
        }
    }

    public function test_a_second_payment_for_a_paid_invoice_goes_to_reconciliation_for_refund(): void
    {
        $user = User::factory()->create();
        $invoice = DuesInvoiceRecord::query()->create([
            'number' => 'DUES-TEST-1', 'user_id' => $user->id, 'year' => 2026, 'tier_slug' => 'any-tier', 'amount_minor' => 50_000,
            'currency' => 'XAF', 'status' => 'issued', 'due_date' => '2026-03-31', 'grace_until' => '2026-04-30', 'issued_at' => now(),
        ]);

        $this->publishPayment('succeeded', 'dues', 'dues_invoice', $invoice->id, 'INTENT-A', 50_000, $user->id);
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->publishPayment('succeeded', 'dues', 'dues_invoice', $invoice->id, 'INTENT-B', 50_000, $user->id);

        $this->assertSame('INTENT-A', $invoice->fresh()->intent_id);
        $rows = DB::table('reconciliation_exceptions')->where('kind', 'unapplied_payment')->get()
            ->map(fn ($r) => json_decode((string) $r->details, true));
        $this->assertCount(1, $rows, 'a payment that cannot settle must reach the reconciliation queue, not just a log line');
        $this->assertSame('INTENT-B', $rows[0]['intent_id']);
        $this->assertTrue($rows[0]['refund_due']);
    }

    public function test_a_short_payment_leaves_the_invoice_open(): void
    {
        $this->schedule();
        $alice = $this->member('Alice', 'micro-small-enterprise');
        $this->bus()->dispatch(new IssueDuesInvoices(2026));
        $invoice = DuesInvoiceRecord::query()->firstOrFail();

        $this->publishPayment('succeeded', 'dues', 'dues_invoice', $invoice->id, 'I1', 10_000, $alice->id);

        $this->assertSame('issued', $invoice->fresh()->status);
    }

    public function test_members_cannot_see_or_pay_someone_elses_invoice(): void
    {
        $this->schedule();
        $this->member('Alice', 'micro-small-enterprise');
        $mallory = $this->member('Mallory', 'micro-small-enterprise');
        $this->bus()->dispatch(new IssueDuesInvoices(2026));
        $alices = DuesInvoiceRecord::query()->where('user_id', '!=', $mallory->id)->firstOrFail();

        $this->actingAs($mallory)->post(route('account.dues.pay', $alices->id), ['msisdn' => '670000000'])->assertNotFound();
        $this->actingAs($mallory)->get(route('account.dues.index'))->assertOk()->assertDontSee($alices->number)->assertSee('FECAPME-DUES-2026-');
        $this->assertSame([], $this->initiatedPayments);
    }

    public function test_the_pay_form_validates_the_mobile_number(): void
    {
        $this->schedule();
        $alice = $this->member('Alice', 'micro-small-enterprise');
        $this->bus()->dispatch(new IssueDuesInvoices(2026));
        $invoice = DuesInvoiceRecord::query()->firstOrFail();

        $this->actingAs($alice)->post(route('account.dues.pay', $invoice->id), ['msisdn' => '12345'])->assertSessionHasErrors('msisdn');
        $this->assertSame([], $this->initiatedPayments);
    }

    public function test_good_standing_needs_approval_and_no_invoice_open_past_grace(): void
    {
        $this->app->bind(CompanyStanding::class, DuesAwareCompanyStanding::class);
        $standing = $this->app->make(CompanyStanding::class);
        // The fees context decorates it with the registration-fee gate.
        $this->assertInstanceOf(DuesAwareCompanyStanding::class, $standing instanceof RegistrationAwareCompanyStanding ? $standing->inner() : $standing);

        $this->schedule(due: '2026-03-31', grace: 30);
        $alice = $this->listed('Alice', 'micro-small-enterprise');
        $outsider = User::factory()->create();
        $this->bus()->dispatch(new IssueDuesInvoices(2026));

        $this->travelTo('2026-04-15');
        $this->assertTrue($standing->isInGoodStanding($alice->id), 'overdue but within grace');
        $this->assertFalse($standing->isInGoodStanding($outsider->id));

        $this->travelTo('2026-05-01');
        $this->assertFalse($standing->isInGoodStanding($alice->id), 'past grace');

        $admin = User::factory()->create(['is_admin' => true]);
        $this->bus()->dispatch(new WaiveDuesInvoice((int) DuesInvoiceRecord::query()->value('id'), $admin->id, 'Board agreed hardship relief'));
        $this->assertTrue($standing->isInGoodStanding($alice->id));
    }

    public function test_the_provider_binds_the_dues_aware_standing(): void
    {
        $standing = $this->app->make(CompanyStanding::class);
        $this->assertInstanceOf(DuesAwareCompanyStanding::class, $standing instanceof RegistrationAwareCompanyStanding ? $standing->inner() : $standing);
    }

    public function test_reminders_are_queued_for_invoices_due_soon_and_not_repeated_within_a_week(): void
    {
        Notification::fake();
        $this->schedule(due: '2026-03-31');
        $alice = $this->member('Alice', 'micro-small-enterprise');
        $this->bus()->dispatch(new IssueDuesInvoices(2026));

        $this->travelTo('2026-02-01');
        $this->assertSame(0, $this->bus()->dispatch(new SendDuesReminders(daysAhead: 14)));

        $this->travelTo('2026-03-20');
        $this->assertSame(1, $this->bus()->dispatch(new SendDuesReminders(daysAhead: 14)));
        $this->assertSame(0, $this->bus()->dispatch(new SendDuesReminders(daysAhead: 14)));
        Notification::assertSentTo($alice, DuesReminderNotification::class);

        $this->travelTo('2026-04-10');
        $this->assertSame(1, $this->bus()->dispatch(new SendDuesReminders(daysAhead: 14)));
    }
}
