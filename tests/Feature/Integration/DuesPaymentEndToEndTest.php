<?php

declare(strict_types=1);

namespace Tests\Feature\Integration;

use Application\Dues\Commands\IssueDuesInvoices;
use Application\Payments\Support\PaymentSecrets;
use Domain\Payments\Gateway\ProviderStatus;
use Illuminate\Support\Facades\DB;
use Infrastructure\Payments\FakeGateway;
use Infrastructure\Persistence\Eloquent\Dues\DuesInvoiceRecord;
use Infrastructure\Persistence\Eloquent\Dues\DuesScheduleRecord;
use Shared\Bus\CommandBus;
use Tests\Feature\Network\NetworkTestCase;

/**
 * Cross-context wiring with no fakes between contexts: a member pays dues through the
 * FakeGateway, the webhook settles the payment, and the outbox relay fans the events out to
 * Dues (invoice paid), Accounting (balanced ledger, suspense nets to zero) and Analytics.
 */
final class DuesPaymentEndToEndTest extends NetworkTestCase
{
    public function test_member_pays_dues_and_every_context_reacts(): void
    {
        config(['payments.default' => 'fake', 'payments.channels' => ['mtn_momo' => null, 'orange_money' => null]]);
        DuesScheduleRecord::query()->create([
            'tier_slug' => 'micro-small-enterprise', 'year' => 2026, 'amount_minor' => 50_000, 'currency' => 'XAF',
            'due_date' => '2026-03-31', 'grace_days' => 30,
        ]);
        $alice = $this->member('Alice', 'micro-small-enterprise');
        $this->app->make(CommandBus::class)->dispatch(new IssueDuesInvoices(2026));
        $invoice = DuesInvoiceRecord::query()->firstOrFail();

        // 1. The member starts the payment from the dues page.
        $this->actingAs($alice)->post(route('account.dues.pay', $invoice->id), ['msisdn' => '6 70 00 00 00', 'channel' => 'mtn_momo'])
            ->assertRedirect();
        $intentId = (string) $invoice->fresh()->intent_id;
        $intent = DB::table('payment_intents')->where('id', $intentId)->first();
        $this->assertNotNull($intent);

        // 2. The payer approves on the phone, and the provider calls back.
        FakeGateway::settle((string) $intent->provider_reference, ProviderStatus::SUCCEEDED);
        $signature = $this->app->make(PaymentSecrets::class)->signature((string) $intent->provider, $intentId);
        $this->postJson("/webhooks/payments/{$intent->provider}/{$intentId}/{$signature}", [
            'reference' => $intent->provider_reference, 'status' => 'succeeded', 'event_id' => 'evt-e2e',
        ], ['X-Fake-Secret' => (string) FakeGateway::secretFor((string) $intent->provider_reference)])->assertSuccessful();
        $this->assertSame('succeeded', DB::table('payment_intents')->where('id', $intentId)->value('status'));

        // 3. The scheduler relays the outbox; reactions emit further events, so relay until quiet.
        for ($i = 0; $i < 4; $i++) {
            $this->relay();
        }

        // Dues: invoice paid.
        $this->assertSame('paid', $invoice->fresh()->status);

        // Accounting: every entry balances and the payment suspense nets to zero.
        $this->assertGreaterThan(0, DB::table('ledger_lines')->count());
        $unbalanced = DB::table('ledger_lines')->groupBy('entry_id')
            ->selectRaw('entry_id, SUM(debit_minor) - SUM(credit_minor) as diff')->get()
            ->filter(fn ($r) => (int) $r->diff !== 0);
        $this->assertCount(0, $unbalanced, 'every ledger entry balances');
        $suspense = (string) config('accounting.map.'.config('accounting.chart', 'syscohada').'.payments_suspense', '4710');
        $net = (int) DB::table('ledger_lines')->where('account_code', $suspense)->selectRaw('COALESCE(SUM(debit_minor) - SUM(credit_minor), 0) as n')->value('n');
        $this->assertSame(0, $net, 'payments suspense nets to zero');
        $this->assertTrue(DB::table('ledger_lines')->where('account_code', $suspense)->exists(), 'the payment went through suspense');

        // Analytics: the payment and the dues settlement are counted once.
        $this->assertSame(1, (int) DB::table('analytics_daily_events')->where('metric', 'payments.succeeded')->sum('count'));
        $this->assertSame(1, (int) DB::table('analytics_daily_events')->where('metric', 'dues.paid')->sum('count'));
        $this->assertSame(50_000, (int) DB::table('analytics_daily_events')->where('metric', 'dues.paid')->sum('amount_minor'));
    }
}
