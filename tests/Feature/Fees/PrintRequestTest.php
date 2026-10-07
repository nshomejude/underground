<?php

declare(strict_types=1);

namespace Tests\Feature\Fees;

use App\Models\User;
use Domain\Fees\FeeCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Infrastructure\Notifications\Fees\PrintRequestUpdated;
use Infrastructure\Persistence\Eloquent\Fees\PrintRequestRecord;
use Shared\Api\OpenApi\Registry;

final class PrintRequestTest extends FeesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake((string) config('certificates.disk'));
        Notification::fake();
    }

    private function order(array $overrides = []): array
    {
        return $overrides + ['document' => 'membership_certificate', 'fee_code' => 'certificate_print_framed', 'msisdn' => '670000000'];
    }

    public function test_print_options_and_prices_are_only_served_by_the_options_endpoint(): void
    {
        $alice = $this->member('Alice', 'micro-small-enterprise');
        $key = $this->keyFor($alice, ['printing:read']);

        $response = $this->getJson('/api/v1/print-requests/options', $key)->assertOk();
        $options = collect($response->json('data.options'))->pluck('amount_minor', 'code')->all();
        $this->assertSame(['certificate_print_security_paper' => 10000, 'certificate_print_framed' => 25000, 'card_print' => 5000], $options);
        $this->assertSame(['membership_certificate', 'membership_card'], collect($response->json('data.documents'))->pluck('document')->all());

        $this->getJson('/api/v1/print-requests/options', $this->keyFor($alice, ['fees:read']))->assertForbidden();
        $this->getJson('/api/v1/print-requests/options', $this->keyFor(User::factory()->create(), ['printing:read']))
            ->assertForbidden()->assertHeader('Content-Type', 'application/problem+json');

        // Printing prices never appear on the general pricing pages.
        $this->actingAs($alice)->get(route('account.dues.index'))->assertOk()->assertDontSee('25 000 FCFA');
        $this->actingAs($alice)->get(route('account.print-requests.index'))->assertOk()->assertSee('25 000 FCFA')->assertSee('10 000 FCFA')->assertSee('5 000 FCFA');
    }

    public function test_ordering_a_certificate_print_starts_a_certificate_printing_payment(): void
    {
        $this->captureOutbox();
        $alice = $this->member('Alice', 'micro-small-enterprise');

        $this->actingAs($alice)->post(route('account.print-requests.store'), $this->order(['delivery_method' => 'delivery']))
            ->assertSessionHasErrors(['delivery_address', 'delivery_phone']);
        $this->actingAs($alice)->post(route('account.print-requests.store'), $this->order(['fee_code' => 'card_print']))->assertSessionHasErrors('fee_code');

        $response = $this->actingAs($alice)->post(route('account.print-requests.store'), $this->order());
        $request = PrintRequestRecord::query()->sole();
        $response->assertRedirect('/payments/'.$request->intent_id);

        $this->assertSame(['pending_payment', 'pickup', 25000, 'XAF', 'certificate_print_framed'], [$request->status, $request->delivery_method, $request->amount_minor, $request->currency, $request->fee_code]);
        $command = $this->initiatedPayments[0];
        $this->assertSame(['certificate_printing', 'print_request', (string) $request->id, $alice->id, 25000, 'XAF'],
            [$command->purpose, $command->payableType, $command->payableId, $command->payerUserId, $command->amountMinor, $command->currency]);
        $this->assertStringContainsString('certificate_print_framed', $command->description);

        $created = $this->recordedEvents('printing.request.created.v1');
        $this->assertCount(1, $created);
        $this->assertSame(['request_id' => (string) $request->id, 'member_id' => $alice->id, 'document' => 'membership_certificate', 'fee_code' => 'certificate_print_framed', 'amount_minor' => 25000, 'currency' => 'XAF'], $created[0]['payload']);
    }

    public function test_api_creates_lists_shows_and_cancels_only_own_requests(): void
    {
        $alice = $this->member('Alice', 'micro-small-enterprise');
        $bob = $this->member('Bob', 'micro-small-enterprise');
        $key = $this->keyFor($alice, ['printing:read', 'printing:write']);

        $this->postJson('/api/v1/print-requests', $this->order(), $this->keyFor($alice, ['printing:read']))->assertForbidden();
        $this->postJson('/api/v1/print-requests', $this->order(['fee_code' => 'donation']), $key)->assertStatus(422);

        $created = $this->postJson('/api/v1/print-requests', $this->order([
            'document' => 'membership_card', 'fee_code' => 'card_print', 'delivery_method' => 'delivery', 'delivery_address' => 'Rue 1, Douala', 'delivery_phone' => '+237 670 00 00 00',
        ]), $key)->assertStatus(202);
        $id = (int) $created->json('data.id');
        $this->assertSame('card_printing', $this->initiatedPayments[0]->purpose);
        $this->assertStringContainsString('card_print', $this->initiatedPayments[0]->description);

        $this->getJson('/api/v1/print-requests', $key)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.amount_display', '5 000 FCFA')->assertJsonPath('data.0.delivery_method', 'delivery');
        $this->getJson('/api/v1/print-requests/'.$id, $key)->assertOk()->assertJsonPath('data.status', 'pending_payment');

        $bobKey = $this->keyFor($bob, ['printing:read', 'printing:write']);
        $this->getJson('/api/v1/print-requests/'.$id, $bobKey)->assertNotFound()->assertHeader('Content-Type', 'application/problem+json');
        $this->postJson('/api/v1/print-requests/'.$id.'/cancel', [], $bobKey)->assertNotFound();
        $this->postJson('/api/v1/print-requests/'.$id.'/pay', ['msisdn' => '670000000'], $bobKey)->assertNotFound();

        $this->postJson('/api/v1/print-requests/'.$id.'/pay', ['msisdn' => '690000000'], $key)->assertStatus(202);
        $this->postJson('/api/v1/print-requests/'.$id.'/cancel', [], $key)->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->postJson('/api/v1/print-requests/'.$id.'/cancel', [], $key)->assertStatus(409);
        $this->postJson('/api/v1/print-requests/'.$id.'/pay', ['msisdn' => '670000000'], $key)->assertStatus(409);
    }

    public function test_petition_certificates_can_only_be_ordered_by_signatories(): void
    {
        $alice = $this->member('Alice', 'micro-small-enterprise');
        $key = $this->keyFor($alice, ['printing:write']);
        $order = $this->order(['document' => 'petition_certificate', 'document_ref' => '1', 'fee_code' => 'certificate_print_security_paper']);

        $this->postJson('/api/v1/print-requests', $order, $key)->assertNotFound();

        $petitionId = DB::table('petitions')->insertGetId([
            'slug' => 'roads', 'title' => 'Better roads', 'summary' => 'Roads', 'demands' => 'Roads now', 'target_authority' => 'Ministry',
            'created_by' => $alice->id, 'status' => 'closed', 'signature_goal' => 10, 'closes_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('petition_signatures')->insert(['petition_id' => $petitionId, 'user_id' => $alice->id, 'signer_name' => 'Alice', 'signed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        $this->postJson('/api/v1/print-requests', ['document_ref' => (string) $petitionId] + $order, $key)->assertStatus(202);
        $this->assertSame('certificate_printing', $this->initiatedPayments[0]->purpose);
        $this->assertSame((string) $petitionId, PrintRequestRecord::query()->sole()->document_ref);
    }

    public function test_payment_settles_the_request_generates_the_card_and_staff_fulfil_it(): void
    {
        $this->captureOutbox();
        $alice = $this->member('Alice', 'micro-small-enterprise');
        $admin = $this->admin();
        $this->actingAs($alice)->post(route('account.print-requests.store'), $this->order(['document' => 'membership_card', 'fee_code' => 'card_print']));
        $request = PrintRequestRecord::query()->sole();

        $this->publishPayment('succeeded', 'card_printing', 'print_request', $request->id, (string) $request->intent_id, 4000, $alice->id);
        $this->assertSame('pending_payment', $request->fresh()->status, 'a wrong amount is not applied');
        $this->publishPayment('succeeded', 'card_printing', 'print_request', $request->id, (string) $request->intent_id, 5000, $alice->id);
        $this->publishPayment('succeeded', 'card_printing', 'print_request', $request->id, (string) $request->intent_id, 5000, $alice->id);

        $request->refresh();
        $this->assertSame('paid', $request->status);
        $this->assertNotNull($request->card_path);
        Storage::disk((string) config('certificates.disk'))->assertExists($request->card_path);
        $paid = $this->recordedEvents('printing.request.paid.v1');
        $this->assertCount(1, $paid);
        $this->assertSame(['request_id' => (string) $request->id, 'member_id' => $alice->id, 'fee_code' => FeeCode::CARD_PRINT, 'amount_minor' => 5000, 'currency' => 'XAF', 'intent_id' => (string) $request->intent_id], $paid[0]['payload']);
        Notification::assertSentTo($alice, PrintRequestUpdated::class);

        // Members cannot cancel once paid; non-staff cannot fulfil.
        $this->actingAs($alice)->post(route('account.print-requests.cancel', $request->id))->assertSessionHasErrors('status');
        $this->actingAs($alice)->post(route('admin.print-requests.status', $request->id), ['status' => 'printing'])->assertForbidden();
        $this->actingAs($alice)->get(route('admin.print-requests.card', $request->id))->assertForbidden();

        $this->actingAs($admin)->get(route('admin.print-requests.index', ['status' => 'paid']))->assertOk()->assertSee('Card PDF')->assertSee('5 000 FCFA');
        $this->actingAs($admin)->get(route('admin.print-requests.card', $request->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($admin)->post(route('admin.print-requests.status', $request->id), ['status' => 'ready'])->assertSessionHasErrors('status');
        $this->actingAs($admin)->post(route('admin.print-requests.status', $request->id), ['status' => 'printing'])->assertSessionHas('status');
        $this->actingAs($admin)->post(route('admin.print-requests.status', $request->id), ['status' => 'ready', 'note' => 'At the front desk'])->assertSessionHas('status');
        $this->actingAs($admin)->post(route('admin.print-requests.status', $request->id), ['status' => 'delivered'])->assertSessionHasErrors('status');
        $this->actingAs($admin)->post(route('admin.print-requests.status', $request->id), ['status' => 'collected'])->assertSessionHas('status');
        $this->assertSame('collected', $request->fresh()->status);

        $changes = array_map(fn (array $e) => $e['payload']['from'].'>'.$e['payload']['to'], $this->recordedEvents('printing.request.status_changed.v1'));
        $this->assertSame(['pending_payment>paid', 'paid>printing', 'printing>ready', 'ready>collected'], $changes);
        $this->assertSame(4, DB::table('fee_history')->where('subject_type', 'print_request')->where('action', 'status_changed')->count());

        $csv = $this->actingAs($admin)->get(route('admin.print-requests.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('card_print', $csv);
        $this->assertStringContainsString('collected', $csv);
    }

    public function test_finance_staff_cancel_a_paid_request_with_a_refund(): void
    {
        $this->fakeRefunds();
        $alice = $this->member('Alice', 'micro-small-enterprise');
        $this->actingAs($alice)->post(route('account.print-requests.store'), $this->order());
        $request = PrintRequestRecord::query()->sole();
        $this->publishPayment('succeeded', 'certificate_printing', 'print_request', $request->id, (string) $request->intent_id, 25000, $alice->id);

        $this->actingAs($this->admin(finance: false))->post(route('admin.print-requests.refund', $request->id), ['reason' => 'Out of frames'])->assertSessionHasErrors();
        $this->assertSame([], $this->refunds);

        $finance = $this->admin();
        $this->actingAs($finance)->post(route('admin.print-requests.refund', $request->id), ['reason' => 'Out of frames'])->assertSessionHas('status');
        $this->assertSame('refunded', $request->fresh()->status);
        $this->assertCount(1, $this->refunds);
        $this->assertSame([(string) $request->intent_id, $finance->id, 25000, 'Out of frames'],
            [$this->refunds[0]->intentId, $this->refunds[0]->actorId, $this->refunds[0]->amountMinor, $this->refunds[0]->reason]);
        $this->actingAs($finance)->post(route('admin.print-requests.refund', $request->id), ['reason' => 'Again please'])->assertSessionHasErrors('status');
    }

    public function test_admin_api_manages_prices_and_the_queue_and_operations_are_documented(): void
    {
        $alice = $this->member('Alice', 'micro-small-enterprise');
        // API keys belong to approved members; this one is also staff.
        $admin = $this->member('Staff', 'micro-small-enterprise');
        $admin->forceFill(['is_admin' => true, 'is_finance' => true])->save();

        $this->putJson('/api/v1/admin/fees/prices/card_print', ['amount_minor' => 6000], $this->keyFor($alice, ['fees:write']))->assertForbidden();
        $this->putJson('/api/v1/admin/fees/prices/card_print', ['amount_minor' => 6000], $this->keyFor($admin, ['fees:read']))->assertForbidden();
        $this->putJson('/api/v1/admin/fees/prices/card_print', ['amount_minor' => 6000], $this->keyFor($admin, ['fees:write']))->assertOk();
        $this->putJson('/api/v1/admin/fees/prices/membership_fee', ['amount_minor' => 6000], $this->keyFor($admin, ['fees:write']))->assertStatus(422);
        $this->assertSame(6000, (int) DB::table('fee_prices')->where('code', 'card_print')->value('amount_minor'));

        $this->putJson('/api/v1/admin/fees/tiers/micro-small-enterprise', ['registration_fee_minor' => 30000, 'membership_fee_minor' => 90000, 'year' => 2026], $this->keyFor($admin, ['fees:write']))->assertOk();
        $this->getJson('/api/v1/admin/fees', $this->keyFor($admin, ['fees:read']))->assertForbidden(); // staff routes need the staff scope
        $this->getJson('/api/v1/admin/fees', $this->keyFor($admin, ['fees:write']))->assertOk()->assertJsonPath('data.printing.2.amount_minor', 6000);

        $this->actingAs($alice)->post(route('account.print-requests.store'), $this->order(['document' => 'membership_card', 'fee_code' => 'card_print']));
        $this->getJson('/api/v1/admin/print-requests?status=pending_payment', $this->keyFor($alice, ['fees:write']))->assertForbidden();
        $this->getJson('/api/v1/admin/print-requests?status=pending_payment', $this->keyFor($admin, ['fees:write']))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.amount_minor', 6000)->assertJsonPath('data.0.member_id', $alice->id);
        $id = PrintRequestRecord::query()->value('id');
        $this->postJson('/api/v1/admin/print-requests/'.$id.'/status', ['status' => 'printing'], $this->keyFor($admin, ['fees:write']))->assertStatus(409);
        $this->postJson('/api/v1/admin/print-requests/'.$id.'/status', ['status' => 'cancelled'], $this->keyFor($admin, ['fees:write']))->assertOk()->assertJsonPath('data.status', 'cancelled');

        $paths = collect($this->app->make(Registry::class)->operations())->map(fn ($op) => $op->method.' '.$op->path)->all();
        foreach (['GET /fees', 'GET /print-requests/options', 'GET /print-requests', 'POST /print-requests', 'GET /print-requests/{id}', 'POST /print-requests/{id}/cancel', 'PUT /admin/fees/prices/{code}', 'GET /admin/print-requests'] as $op) {
            $this->assertContains($op, $paths);
        }
    }
}
