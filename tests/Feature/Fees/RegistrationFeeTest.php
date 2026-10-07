<?php

declare(strict_types=1);

namespace Tests\Feature\Fees;

use Application\Fees\Commands\SaveTierFees;
use Domain\Shared\Contracts\CompanyStanding;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Infrastructure\Fees\RegistrationAwareCompanyStanding;
use Infrastructure\Persistence\Eloquent\Dues\DuesScheduleRecord;
use Infrastructure\Persistence\Eloquent\Fees\RegistrationInvoiceRecord;
use Shared\Bus\CommandBus;

final class RegistrationFeeTest extends FeesTestCase
{
    public function test_admin_prices_a_tier_in_one_place_and_the_membership_fee_is_the_dues_schedule(): void
    {
        $this->captureOutbox();
        $admin = $this->admin();
        $alice = $this->member('Alice', 'micro-small-enterprise');

        $this->actingAs($alice)->get(route('admin.fees.index'))->assertForbidden();
        $this->actingAs($alice)->post(route('admin.fees.tiers.update', 'micro-small-enterprise'), ['registration_fee_minor' => 1, 'year' => 2026])->assertForbidden();
        $this->expectViolation(fn () => $this->app->make(CommandBus::class)->dispatch(new SaveTierFees($alice->id, 'micro-small-enterprise', 1, null, 2026)), 403);

        $this->actingAs($admin)->get(route('admin.fees.index', ['year' => 2026]))->assertOk()->assertSee('Not configured')->assertSee('0 FCFA');

        $this->actingAs($admin)->post(route('admin.fees.tiers.update', 'micro-small-enterprise'), [
            'registration_fee_minor' => 25000, 'membership_fee_minor' => 100000, 'year' => 2026,
        ])->assertRedirect(route('admin.fees.index', ['year' => 2026]));

        $this->assertSame(25000, (int) DB::table('tier_fees')->where('tier_slug', 'micro-small-enterprise')->value('registration_fee_minor'));
        $schedule = DuesScheduleRecord::query()->where('tier_slug', 'micro-small-enterprise')->where('year', 2026)->firstOrFail();
        $this->assertSame(100000, $schedule->amount_minor);
        $this->assertSame('XAF', $schedule->currency);

        // Changing the membership fee updates the same dues schedule.
        $this->actingAs($admin)->post(route('admin.fees.tiers.update', 'micro-small-enterprise'), [
            'registration_fee_minor' => 25000, 'membership_fee_minor' => 120000, 'year' => 2026,
        ]);
        $this->assertSame(1, DuesScheduleRecord::query()->count());
        $this->assertSame(120000, $schedule->fresh()->amount_minor);

        $this->actingAs($admin)->get(route('admin.fees.index', ['year' => 2026]))->assertOk()->assertSee('25 000 FCFA')->assertSee('120 000 FCFA');
        $this->assertSame(3, DB::table('fee_history')->where('action', 'price_changed')->count());
        $this->assertCount(3, $this->recordedEvents('fees.price.updated.v1'));

        $this->actingAs($admin)->post(route('admin.fees.tiers.update', 'no-such-tier'), ['registration_fee_minor' => 1, 'year' => 2026])->assertSessionHasErrors('tier_slug');
        $this->actingAs($admin)->post(route('admin.fees.tiers.update', 'micro-small-enterprise'), ['registration_fee_minor' => -1, 'year' => 2026])->assertSessionHasErrors('registration_fee_minor');
    }

    public function test_approval_issues_the_registration_invoice_and_the_member_is_not_in_good_standing_until_paid(): void
    {
        $this->captureOutbox();
        $this->registrationFee('micro-small-enterprise', 25000);
        $alice = $this->member('Alice', 'micro-small-enterprise');
        $bruno = $this->member('Bruno', 'standard-company'); // tier fee still 0: nothing issued

        $invoice = RegistrationInvoiceRecord::query()->sole();
        $this->assertSame($alice->id, $invoice->user_id);
        $this->assertSame(25000, $invoice->amount_minor);
        $this->assertSame('issued', $invoice->status);
        $this->assertStringStartsWith('FECAPME-REG-', $invoice->number);

        $issued = $this->recordedEvents('fees.registration.invoiced.v1');
        $this->assertCount(1, $issued);
        $this->assertSame(['invoice_id' => (string) $invoice->id, 'member_id' => $alice->id, 'amount_minor' => 25000, 'currency' => 'XAF'],
            array_intersect_key($issued[0]['payload'], array_flip(['invoice_id', 'member_id', 'amount_minor', 'currency'])));

        $standing = $this->app->make(CompanyStanding::class);
        $this->assertInstanceOf(RegistrationAwareCompanyStanding::class, $standing);
        $this->assertFalse($standing->isInGoodStanding($alice->id));
        $this->assertTrue($standing->isInGoodStanding($bruno->id));

        // Paying: InitiatePayment with the registration purpose and the fee code in the description.
        $this->actingAs($bruno)->post(route('account.registration-fee.pay', $invoice->id), ['msisdn' => '670000000'])->assertNotFound();
        $this->actingAs($alice)->get(route('account.registration-fee.index'))->assertOk()->assertSee('25 000 FCFA');
        $response = $this->actingAs($alice)->post(route('account.registration-fee.pay', $invoice->id), ['msisdn' => '6 70 00 00 00', 'channel' => 'mtn_momo']);
        $command = $this->initiatedPayments[0];
        $this->assertSame(['registration', 'registration_invoice', (string) $invoice->id, $alice->id, 25000, 'XAF'],
            [$command->purpose, $command->payableType, $command->payableId, $command->payerUserId, $command->amountMinor, $command->currency]);
        $this->assertStringContainsString('registration_fee', $command->description);
        $intentId = (string) $invoice->fresh()->intent_id;
        $response->assertRedirect('/payments/'.$intentId);

        // Wrong amount is not applied; the right one settles once.
        $this->publishPayment('succeeded', 'registration', 'registration_invoice', $invoice->id, $intentId, 1, $alice->id);
        $this->assertSame('issued', $invoice->fresh()->status);
        $uuid = (string) Str::uuid();
        $this->publishPayment('succeeded', 'registration', 'registration_invoice', $invoice->id, $intentId, 25000, $alice->id, uuid: $uuid);
        $this->publishPayment('succeeded', 'registration', 'registration_invoice', $invoice->id, $intentId, 25000, $alice->id, uuid: $uuid);
        $this->publishPayment('succeeded', 'registration', 'registration_invoice', $invoice->id, $intentId, 25000, $alice->id);

        $this->assertSame('paid', $invoice->fresh()->status);
        $paid = $this->recordedEvents('fees.registration.paid.v1');
        $this->assertCount(1, $paid);
        $this->assertSame(['invoice_id' => (string) $invoice->id, 'member_id' => $alice->id, 'amount_minor' => 25000, 'currency' => 'XAF', 'intent_id' => $intentId], $paid[0]['payload']);
        $this->assertTrue($standing->isInGoodStanding($alice->id));

        $this->actingAs($alice)->post(route('account.registration-fee.pay', $invoice->id), ['msisdn' => '670000000'])->assertSessionHasErrors('status');
    }

    public function test_admin_waives_an_open_registration_invoice_with_an_audit_trail(): void
    {
        $this->registrationFee('micro-small-enterprise', 25000);
        $alice = $this->member('Alice', 'micro-small-enterprise');
        $invoice = RegistrationInvoiceRecord::query()->sole();
        $admin = $this->admin();

        $this->actingAs($alice)->post(route('admin.fees.registration.waive', $invoice->id), ['reason' => 'Founding member'])->assertForbidden();
        $this->actingAs($admin)->post(route('admin.fees.registration.waive', $invoice->id), ['reason' => 'Founding member'])->assertSessionHas('status');
        $this->assertSame('waived', $invoice->fresh()->status);
        $this->assertTrue($this->app->make(CompanyStanding::class)->isInGoodStanding($alice->id));
        $this->assertSame($admin->id, (int) DB::table('fee_history')->where('subject_type', 'registration_invoice')->where('action', 'waived')->value('actor_id'));
        $this->actingAs($admin)->post(route('admin.fees.registration.waive', 999), ['reason' => 'Founding member'])->assertNotFound();
    }

    public function test_the_api_publishes_registration_and_membership_fees_per_tier_but_never_printing_prices(): void
    {
        $this->registrationFee('micro-small-enterprise', 25000);
        $this->schedule('micro-small-enterprise', (int) now()->year, 100000, now()->year.'-03-31');
        $alice = $this->member('Alice', 'micro-small-enterprise');

        $this->getJson('/api/v1/fees', $this->keyFor($alice, ['dues:read']))->assertForbidden();
        $response = $this->getJson('/api/v1/fees', $this->keyFor($alice, ['fees:read']))->assertOk();
        $row = collect($response->json('data'))->firstWhere('tier', 'micro-small-enterprise');
        $this->assertSame(['fee_code' => 'registration_fee', 'amount_minor' => 25000, 'currency' => 'XAF'], $row['registration_fee']);
        $this->assertSame(100000, $row['membership_fee']['amount_minor']);
        $this->assertSame('membership_fee', $row['membership_fee']['fee_code']);
        $this->assertStringNotContainsString('certificate_print', $response->getContent());
        $this->assertStringNotContainsString('card_print', $response->getContent());
    }

    private function expectViolation(\Closure $run, int $status): void
    {
        try {
            $run();
        } catch (RuleViolation $violation) {
            $this->assertSame($status, $violation->status());

            return;
        }
        $this->fail('Expected a rule violation.');
    }
}
