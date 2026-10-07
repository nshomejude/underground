<?php

declare(strict_types=1);

namespace Tests\Feature\Voting;

use App\Models\Motion;
use App\Models\User;
use App\Models\Vote;
use Application\Governance\Queries\GetMotion;
use Application\Governance\Queries\GetMotionHandler;
use Domain\Governance\Repositories\MotionRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class VoteAggregationTest extends TestCase
{
    use RefreshDatabase;

    public function test_ballots_are_aggregated_per_choice_in_sql(): void
    {
        $motion = Motion::factory()->create();
        foreach (['For' => 3, 'Against' => 2, 'Abstain' => 1] as $choice => $n) {
            Vote::factory()->count($n)->create(['motion_id' => $motion->id, 'choice' => $choice, 'weight' => 2]);
        }

        $ballots = collect($this->app->make(MotionRepository::class)->ballots($motion->id))->keyBy('choice');

        $this->assertCount(3, $ballots);
        $this->assertSame(['choice' => 'For', 'weight' => 6, 'voters' => 3], $ballots['For']);
        $this->assertSame(['choice' => 'Against', 'weight' => 4, 'voters' => 2], $ballots['Against']);
        $this->assertSame(['choice' => 'Abstain', 'weight' => 2, 'voters' => 1], $ballots['Abstain']);
    }

    public function test_live_results_count_three_choices(): void
    {
        $motion = Motion::factory()->create(['show_results' => 'live']);
        foreach (['For' => 3, 'Against' => 2, 'Abstain' => 1] as $choice => $n) {
            Vote::factory()->count($n)->create(['motion_id' => $motion->id, 'choice' => $choice]);
        }
        $admin = User::factory()->create(['is_admin' => true]);

        $tally = $this->app->make(GetMotionHandler::class)(new GetMotion($motion->id, $admin->id))->tally;

        $this->assertSame(['For' => 3, 'Against' => 2, 'Abstain' => 1], $tally['counts']);
        $this->assertSame(6, $tally['voters']);
    }

    public function test_admin_voter_list_is_paginated(): void
    {
        $motion = Motion::factory()->create();
        Vote::factory()->count(30)->create(['motion_id' => $motion->id]);
        $admin = User::factory()->create(['is_admin' => true]);

        $first = $this->actingAs($admin)->get(route('admin.motions.show', $motion))->assertOk()->viewData('voters');
        $second = $this->actingAs($admin)->get(route('admin.motions.show', [$motion, 'page' => 2]))->assertOk()->viewData('voters');

        $this->assertCount(25, $first->items());
        $this->assertCount(5, $second->items());
    }

    public function test_anonymous_motion_admin_view_never_names_voters(): void
    {
        $motion = Motion::factory()->anonymous()->create();
        $voter = User::factory()->create(['name' => 'Zebedee Secretvoter']);
        Vote::factory()->create(['motion_id' => $motion->id, 'user_id' => $voter->id]);
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->get(route('admin.motions.show', $motion))
            ->assertOk()->assertDontSee('Zebedee Secretvoter');
    }

    public function test_votes_have_a_motion_choice_index(): void
    {
        $indexes = collect(DB::select("PRAGMA index_list('votes')"))->pluck('name');

        $this->assertContains('votes_motion_id_choice_index', $indexes);
    }
}
