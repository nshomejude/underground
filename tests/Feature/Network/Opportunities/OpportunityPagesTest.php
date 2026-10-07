<?php

declare(strict_types=1);

namespace Tests\Feature\Network\Opportunities;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class OpportunityPagesTest extends OpportunitiesTestCase
{
    public function test_guests_and_non_members_are_kept_out(): void
    {
        $this->get(route('opportunities.index'))->assertRedirect(route('login'));
        $this->get(route('deals.index'))->assertRedirect(route('login'));

        $outsider = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($outsider)->get(route('opportunities.index'))->assertRedirect();
    }

    public function test_a_member_posts_an_opportunity_from_the_page_and_another_responds(): void
    {
        $alice = $this->listed('Alice');
        $bruno = $this->listed('Bruno', 'principal-circle', ['sectors' => ['energy-natural-resources'], 'supply_chain_roles' => ['producer']]);

        $this->actingAs($alice)->get(route('opportunities.index'))->assertOk()->assertSee('Post an opportunity');

        $this->actingAs($alice)->post(route('opportunities.store'), [
            'type' => 'buy', 'title' => 'Transformers for a mini-grid', 'description' => 'Looking for 40 distribution transformers for a mini-grid.',
            'sectors' => ['energy-natural-resources'], 'value_min_minor' => 50, 'value_max_minor' => 10,
        ])->assertSessionHasErrors('value_max_minor');

        $this->actingAs($alice)->post(route('opportunities.store'), [
            'type' => 'buy', 'title' => 'Transformers for a mini-grid', 'description' => 'Looking for 40 distribution transformers for a mini-grid.',
            'sectors' => ['energy-natural-resources'], 'wanted_roles' => ['producer'],
        ])->assertRedirect();
        $id = (int) DB::table('opportunities')->value('id');

        $this->actingAs($alice)->get(route('opportunities.show', $id))->assertOk()->assertSee('Companies that fit')->assertSee('Bruno');

        $this->actingAs($bruno)->get(route('opportunities.index'))->assertOk()->assertSee('Transformers for a mini-grid');
        $this->actingAs($bruno)->get(route('opportunities.show', $id))->assertOk()->assertSee('Why this fits you');
        $this->actingAs($bruno)->post(route('opportunities.respond', $id), ['message' => 'We produce transformers locally.'])
            ->assertRedirect(route('opportunities.show', $id));

        $responseId = (int) DB::table('opportunity_responses')->value('id');
        $this->actingAs($alice)->post(route('opportunities.decide', [$id, $responseId]), ['action' => 'accept'])->assertRedirect(route('deals.index'));

        $this->actingAs($bruno)->get(route('deals.index'))->assertOk()->assertSee('Transformers for a mini-grid')->assertSee('My last 90 days');
        $dealId = (int) DB::table('deals')->value('id');
        $this->actingAs($bruno)->post(route('deals.stage', $dealId), ['stage' => 'won', 'value_minor' => 1200])->assertRedirect(route('deals.index'));
        $this->assertDatabaseHas('deals', ['id' => $dealId, 'stage' => 'won', 'value_minor' => 1200]);

        $this->actingAs($alice)->post(route('opportunities.status', $id), ['status' => 'closed'])->assertRedirect();
        $this->actingAs($bruno)->get(route('opportunities.show', $id))->assertOk()->assertSee('Buying · Closed')->assertSee('accepted');
    }

    public function test_blocked_members_get_404_on_each_others_pages(): void
    {
        $alice = $this->listed('Alice');
        $bruno = $this->listed('Bruno', 'principal-circle');
        $id = $this->postOpportunity($alice);
        $this->connect($alice, $bruno, 'blocked');

        $this->actingAs($bruno)->get(route('opportunities.show', $id))->assertNotFound();
        $this->actingAs($bruno)->post(route('opportunities.respond', $id), ['message' => 'Please consider our offer.'])->assertNotFound();
    }

    public function test_logging_a_deal_and_rating_a_match_from_the_web(): void
    {
        $alice = $this->listed('Alice');
        $bruno = $this->listed('Bruno', 'principal-circle');
        $this->connect($alice, $bruno);

        $this->actingAs($alice)->post(route('deals.store'), ['member' => 'nobody-here', 'title' => 'Ghost'])->assertSessionHasErrors('member');
        $this->actingAs($alice)->post(route('deals.store'), ['member' => $bruno->profile->slug, 'title' => 'Grid finance'])->assertRedirect(route('deals.index'));
        $this->assertDatabaseHas('deals', ['owner_id' => $alice->id, 'counterparty_id' => $bruno->id, 'stage' => 'lead']);

        $this->actingAs($alice)->from(route('network.matches'))->post(route('network.matches.feedback'), [
            'subject_type' => 'member', 'subject' => $bruno->profile->slug, 'useful' => '1',
        ])->assertRedirect(route('network.matches'));
        $this->assertDatabaseHas('match_feedback', ['rater_id' => $alice->id, 'subject_id' => $bruno->id]);
    }
}
