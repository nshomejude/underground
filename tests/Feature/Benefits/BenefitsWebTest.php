<?php

declare(strict_types=1);

namespace Tests\Feature\Benefits;

use Domain\Benefits\BenefitStatus;
use Infrastructure\Benefits\Models\Benefit;
use Infrastructure\Benefits\Models\BenefitPartner;
use Infrastructure\Benefits\Models\Voucher;

final class BenefitsWebTest extends BenefitsTestCase
{
    public function test_member_browses_claims_and_sees_the_voucher(): void
    {
        $me = $this->member('Ann');
        $benefit = $this->benefit(['title' => 'Freight discount']);

        $this->actingAs($me)->get('/benefits')->assertOk()->assertSee('Freight discount');
        $this->actingAs($me)->get('/benefits/'.$benefit->slug)->assertOk()->assertSee('Claim voucher');
        $this->actingAs($me)->post('/benefits/'.$benefit->slug.'/claim')->assertRedirect('/account/benefits');
        $this->actingAs($me)->get('/account/benefits')->assertOk()->assertSee('FB-');
    }

    public function test_guests_and_non_admins_are_kept_out(): void
    {
        $this->get('/benefits')->assertRedirect('/login');
        $member = $this->member('Ann');
        $this->actingAs($member)->get('/admin/benefits')->assertForbidden();
        $this->actingAs($member)->get('/admin/analytics')->assertForbidden();
        $this->actingAs($member)->get('/benefits/'.$this->benefit(['status' => BenefitStatus::Paused])->slug)->assertNotFound();
    }

    public function test_admin_manages_partners_and_benefits_with_audit(): void
    {
        $admin = $this->admin();
        $operator = $this->member('Op');

        $this->actingAs($admin)->post('/admin/benefit-partners', [
            'name' => 'Express Union', 'slug' => 'express-union', 'operator_email' => $operator->email, 'is_active' => '1',
        ])->assertRedirect('/admin/benefit-partners');
        $partner = BenefitPartner::query()->where('slug', 'express-union')->firstOrFail();
        $this->assertSame($operator->id, $partner->user_id);

        $this->actingAs($admin)->post('/admin/benefits', [
            'partner_id' => $partner->id, 'title' => 'Free transfer', 'slug' => 'free-transfer', 'category' => 'finance',
            'summary' => 'One free transfer.', 'kind' => 'free_service', 'value' => 2000, 'currency' => 'xaf', 'min_tier_rank' => 1,
            'requires_good_standing' => '1', 'total_limit' => 10,
        ])->assertRedirect();
        $benefit = Benefit::query()->where('slug', 'free-transfer')->firstOrFail();
        $this->assertSame(BenefitStatus::Draft, $benefit->status);
        $this->assertSame('XAF', $benefit->currency);

        $this->actingAs($admin)->post("/admin/benefits/{$benefit->id}/status", ['status' => 'published'])->assertRedirect();
        $this->assertSame(BenefitStatus::Published, $benefit->fresh()->status);

        $this->actingAs($admin)->post('/admin/benefits', ['partner_id' => $partner->id, 'title' => 'X', 'slug' => 'free-transfer', 'category' => 'x', 'summary' => 'x', 'kind' => 'access', 'currency' => 'XAF', 'min_tier_rank' => 1])
            ->assertSessionHasErrors('slug');

        foreach (['benefits.partner.created.v1', 'benefits.benefit.created.v1', 'benefits.benefit.status_changed.v1'] as $type) {
            $this->assertDatabaseHas('outbox_events', ['type' => $type]);
        }
        $this->assertSame(3, \DB::table('benefit_history')->count());

        $this->actingAs($admin)->get('/admin/benefits')->assertOk()->assertSee('Free transfer');
        $this->actingAs($admin)->get("/admin/benefits/{$benefit->id}/edit")->assertOk();
        $this->actingAs($admin)->get('/admin/benefit-partners')->assertOk()->assertSee('Express Union');
    }

    public function test_redemption_report_and_csv(): void
    {
        $admin = $this->admin();
        $benefit = $this->benefit();
        $this->actingAs($this->member('Ann'))->post('/benefits/'.$benefit->slug.'/claim');
        $code = Voucher::query()->value('code');
        $this->actingAs($admin)->post('/admin/benefits/redeem', ['code' => $code])->assertSessionHas('status');

        $this->actingAs($admin)->get('/admin/benefits/report')->assertOk()->assertSee($benefit->partner->name)->assertSee('5 000 FCFA');
        $csv = $this->actingAs($admin)->get('/admin/benefits/report?format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString(',"'.$benefit->partner->name.'",1,1,5000,XAF', $csv);
    }

    public function test_redemption_csv_neutralises_formula_partner_names(): void
    {
        $admin = $this->admin();
        $benefit = $this->benefit();
        $benefit->partner->forceFill(['name' => '=HYPERLINK("http://evil")'])->save();
        $this->actingAs($this->member('Ann'))->post('/benefits/'.$benefit->slug.'/claim');
        $this->actingAs($admin)->post('/admin/benefits/redeem', ['code' => Voucher::query()->value('code')])->assertSessionHas('status');

        $csv = $this->actingAs($admin)->get('/admin/benefits/report?format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString(',"=HYPERLINK', $csv);
    }
}
