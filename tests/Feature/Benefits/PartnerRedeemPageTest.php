<?php

declare(strict_types=1);

namespace Tests\Feature\Benefits;

use App\Models\User;
use Application\Benefits\Commands\ClaimBenefit;
use Illuminate\Support\Facades\DB;
use Shared\Bus\CommandBus;

final class PartnerRedeemPageTest extends BenefitsTestCase
{
    public function test_a_partner_operator_redeems_a_voucher_for_its_own_benefit_once(): void
    {
        $clerk = User::factory()->create();
        $benefit = $this->benefit([], $this->partner($clerk));
        $member = $this->listed('Member', 'micro-small-enterprise');
        $this->actingAs($member);
        $this->app->make(CommandBus::class)->dispatch(new ClaimBenefit($benefit->id, $member->id));
        $code = (string) DB::table('benefit_vouchers')->value('code');

        $this->actingAs($clerk)->get(route('account.show'))->assertOk()->assertSee(route('partner.vouchers.redeem'), false);
        $this->actingAs($clerk)->get(route('partner.vouchers.redeem'))->assertOk();
        $this->actingAs($clerk)->post(route('partner.vouchers.redeem.store'), ['code' => $code])
            ->assertRedirect(route('partner.vouchers.redeem'))->assertSessionHas('status');
        $this->assertSame('redeemed', DB::table('benefit_vouchers')->value('status'));

        $this->actingAs($clerk)->from(route('partner.vouchers.redeem'))->post(route('partner.vouchers.redeem.store'), ['code' => $code])
            ->assertSessionHasErrors('code');
    }

    public function test_other_users_cannot_open_the_counter_or_learn_foreign_codes(): void
    {
        $other = User::factory()->create();
        $this->actingAs($other)->get(route('partner.vouchers.redeem'))->assertForbidden();

        $clerk = User::factory()->create();
        $this->partner($clerk);
        $foreign = $this->benefit();
        $member = $this->listed('Member', 'micro-small-enterprise');
        $this->actingAs($member);
        $this->app->make(CommandBus::class)->dispatch(new ClaimBenefit($foreign->id, $member->id));

        $this->actingAs($clerk)->post(route('partner.vouchers.redeem.store'), ['code' => (string) DB::table('benefit_vouchers')->value('code')])
            ->assertSessionHasErrors('code');
        $this->assertSame('issued', DB::table('benefit_vouchers')->value('status'));
    }
}
