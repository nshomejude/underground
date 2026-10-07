<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Models\User;
use Domain\Payments\Gateway\ProviderStatus;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Infrastructure\Payments\FakeGateway;

final class PaymentPagesTest extends PaymentsTestCase
{
    public function test_the_payer_sees_and_polls_their_status_page(): void
    {
        $payer = User::factory()->create();
        $id = $this->initiate($payer);

        $this->actingAs($payer)->get("/payments/{$id}")
            ->assertOk()->assertSee('5 000 FCFA')->assertSee('Approve the payment on your phone')->assertDontSee('677123456');
        $this->getJson("/payments/{$id}/poll")->assertOk()->assertJsonPath('data.status', 'processing');

        FakeGateway::settle('fake-'.$id, ProviderStatus::SUCCEEDED);
        $this->notify($id)->assertOk();
        $this->actingAs($payer)->get(route('payments.status', $id))->assertOk()->assertSee('Payment received');
    }

    public function test_other_members_and_guests_cannot_see_a_payment(): void
    {
        $id = $this->initiate(User::factory()->create());

        $this->actingAs(User::factory()->create())->get("/payments/{$id}")->assertNotFound();
        $this->getJson("/payments/{$id}/poll")->assertNotFound();
        $this->get('/payments/not-a-ulid')->assertNotFound();
        auth()->logout();
        $this->get("/payments/{$id}")->assertRedirect('/login');
    }

    public function test_members_list_only_their_own_payments(): void
    {
        $mine = User::factory()->create();
        $this->initiate($mine, ['description' => 'My dues']);
        $this->initiate(User::factory()->create(), ['description' => 'Their dues']);

        $this->actingAs($mine)->get('/account/payments')->assertOk()->assertSee('My dues')->assertDontSee('Their dues');
    }

    public function test_finance_sees_the_admin_payment_pages(): void
    {
        $id = $this->initiate(User::factory()->create());
        FakeGateway::settle('fake-'.$id, ProviderStatus::SUCCEEDED, amountMinor: 1);
        $this->notify($id)->assertOk();
        $finance = $this->finance();

        $this->actingAs($finance)->get('/admin/payments')->assertOk()->assertSee($id)->assertSee('Reconciliation (1)');
        $this->get("/admin/payments/{$id}")->assertOk()->assertSee('Status history');
        $this->get('/admin/payments/reconciliation')->assertOk()->assertSee('amount mismatch');
        $this->get('/admin/payments/manual/create')->assertOk();
    }

    public function test_admin_pages_need_the_finance_flag(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'is_finance' => false])->fresh();
        $member = User::factory()->create();

        $this->actingAs($admin)->get('/admin/payments')->assertForbidden();
        $this->actingAs($member)->get('/admin/payments')->assertForbidden();
    }

    public function test_finance_resolves_a_reconciliation_exception(): void
    {
        $id = $this->initiate(User::factory()->create());
        FakeGateway::settle('fake-'.$id, ProviderStatus::SUCCEEDED, amountMinor: 1);
        $this->notify($id)->assertOk();
        $exception = DB::table('reconciliation_exceptions')->value('id');

        $this->actingAs($this->finance())
            ->post("/admin/payments/reconciliation/{$exception}/resolve", ['note' => 'Payer topped up; refunded 1 XAF'])
            ->assertRedirect('/admin/payments/reconciliation');

        $this->assertSame('resolved', DB::table('reconciliation_exceptions')->value('status'));
        $this->assertSame(1, DB::table('payment_status_history')->where('intent_id', $id)->where('to_status', 'reconciled')->count());
    }

    public function test_finance_records_a_manual_payment_with_an_attachment(): void
    {
        Storage::fake('local');
        $payer = User::factory()->create();

        $response = $this->actingAs($this->finance())->post('/admin/payments/manual', [
            'purpose' => 'dues', 'payable_type' => 'dues_invoice', 'payable_id' => '12', 'payer_user_id' => $payer->id,
            'amount_minor' => 25000, 'currency' => 'XAF', 'method' => 'cash', 'reason' => 'Paid at the general assembly',
            'attachment' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
        ]);

        $row = DB::table('payment_intents')->sole();
        $response->assertRedirect("/admin/payments/{$row->id}");
        $this->assertSame('succeeded', $row->status);
        Storage::disk('local')->assertExists($row->attachment_path);
        $this->get("/admin/payments/{$row->id}/attachment")->assertOk();
    }

    public function test_a_manual_payment_requires_reason_and_attachment(): void
    {
        $this->actingAs($this->finance())->post('/admin/payments/manual', [
            'purpose' => 'dues', 'payable_type' => 'dues_invoice', 'payable_id' => '12',
            'amount_minor' => 25000, 'currency' => 'XAF', 'method' => 'cash',
        ])->assertSessionHasErrors(['reason', 'attachment']);

        $this->assertSame(0, DB::table('payment_intents')->count());
    }
}
