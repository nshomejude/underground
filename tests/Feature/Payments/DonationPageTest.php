<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class DonationPageTest extends PaymentsTestCase
{
    public function test_a_member_donates_from_the_payments_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('account.payments'))->assertOk()
            ->assertSee('action="'.route('account.payments.donate').'"', false);

        $response = $this->actingAs($user)->post(route('account.payments.donate'), [
            'amount_minor' => 10000, 'msisdn' => '6 77 12 34 56', 'channel' => 'mtn_momo', 'form_token' => 'tok-1',
        ]);

        $intent = DB::table('payment_intents')->where('payer_user_id', $user->id)->first();
        $this->assertNotNull($intent);
        $this->assertSame('donation', $intent->purpose);
        $this->assertSame(10000, (int) $intent->amount_minor);
        $response->assertRedirect(route('payments.status', $intent->id));

        // A double submit of the same form starts no second payment.
        $this->actingAs($user)->post(route('account.payments.donate'), [
            'amount_minor' => 10000, 'msisdn' => '6 77 12 34 56', 'channel' => 'mtn_momo', 'form_token' => 'tok-1',
        ]);
        $this->assertSame(1, DB::table('payment_intents')->where('payer_user_id', $user->id)->count());
    }

    public function test_the_donation_form_validates_its_input(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from(route('account.payments'))->post(route('account.payments.donate'), [
            'amount_minor' => 0, 'msisdn' => 'abc', 'form_token' => 'tok-2',
        ])->assertRedirect(route('account.payments'))->assertSessionHasErrors(['amount_minor', 'msisdn']);

        $this->post(route('account.payments.donate'))->assertRedirect();
        $this->assertSame(0, DB::table('payment_intents')->count());
    }
}
