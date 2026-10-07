<?php

declare(strict_types=1);

namespace Tests\Feature\Voting;

use App\Models\IdentityVerification;
use App\Models\Motion;
use App\Models\User;
use Tests\Feature\Messaging\MessagingTestCase;

final class VotePagesTest extends MessagingTestCase
{
    private function verified(string $name = 'Voter', string $tier = 'institutional-partner'): User
    {
        $u = $this->member($name, $tier);
        $u->forceFill(['email_verified_at' => now()])->save();
        IdentityVerification::factory()->approved()->create(['user_id' => $u->id]);

        return $u;
    }

    private function payload(array $over = []): array
    {
        return $over + [
            'intent' => 'draft', 'title' => 'Revised charter', 'summary' => 'Short', 'body' => 'Long text',
            'kind' => 'decision', 'min_tier_rank' => 2, 'quorum' => 3, 'pass_threshold' => 60,
            'show_results' => 'after_close', 'closes_at' => now()->addDays(5)->format('Y-m-d\TH:i'),
        ];
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $motion = Motion::factory()->create();

        $this->get(route('votes.index'))->assertRedirect(route('login'));
        $this->get(route('votes.show', $motion))->assertRedirect(route('login'));
        $this->post(route('votes.cast', $motion), ['choice' => 'For'])->assertRedirect(route('login'));
        $this->put(route('votes.update', $motion), $this->payload())->assertRedirect(route('login'));
        $this->post(route('votes.publish', $motion))->assertRedirect(route('login'));
        $this->post(route('votes.cancel', $motion))->assertRedirect(route('login'));
        $this->assertDatabaseCount('votes', 0);
    }

    public function test_index_and_show_render_for_a_member(): void
    {
        $user = $this->verified();
        $motion = Motion::factory()->create(['title' => 'Budget approval 2027']);

        $this->actingAs($user)->get(route('votes.index'))->assertOk()->assertSee('Budget approval 2027');
        $this->actingAs($user)->get(route('votes.show', $motion))->assertOk()->assertSee('Budget approval 2027');
    }

    public function test_show_of_a_missing_motion_is_404(): void
    {
        $this->actingAs($this->verified())->get(route('votes.show', 999999))->assertNotFound();
    }

    public function test_member_can_cast_a_vote(): void
    {
        $user = $this->verified();
        $motion = Motion::factory()->create();

        $this->actingAs($user)->post(route('votes.cast', $motion), ['choice' => 'For'])
            ->assertRedirect(route('votes.show', $motion))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('votes', ['motion_id' => $motion->id, 'user_id' => $user->id, 'choice' => 'For']);
    }

    public function test_cast_validates_choice(): void
    {
        $user = $this->verified();
        $motion = Motion::factory()->create();

        $this->actingAs($user)->post(route('votes.cast', $motion), [])->assertSessionHasErrors('choice');
        $this->actingAs($user)->post(route('votes.cast', $motion), ['choice' => 'Maybe'])->assertSessionHasErrors('vote');
        $this->assertDatabaseCount('votes', 0);
    }

    public function test_owner_can_update_publish_and_cancel_a_draft(): void
    {
        $owner = $this->verified();
        $motion = Motion::factory()->draft()->create(['created_by' => $owner->id, 'min_tier_rank' => 2]);

        $this->actingAs($owner)->put(route('votes.update', $motion), $this->payload())
            ->assertRedirect(route('votes.show', $motion))->assertSessionHasNoErrors();
        $this->assertSame('Revised charter', $motion->fresh()->title);

        $this->actingAs($owner)->post(route('votes.publish', $motion))->assertRedirect(route('votes.show', $motion));
        $this->assertSame(Motion::OPEN, $motion->fresh()->status);

        $this->actingAs($owner)->post(route('votes.cancel', $motion), ['reason' => 'Superseded'])->assertRedirect(route('votes.index'));
        $this->assertSame(Motion::CANCELLED, $motion->fresh()->status);
    }

    public function test_update_validates_input(): void
    {
        $owner = $this->verified();
        $motion = Motion::factory()->draft()->create(['created_by' => $owner->id]);

        $this->actingAs($owner)->put(route('votes.update', $motion), $this->payload(['title' => '']))->assertSessionHasErrors('title');
        $this->actingAs($owner)->post(route('votes.cancel', $motion), ['reason' => str_repeat('x', 301)])->assertSessionHasErrors('reason');
        $this->assertSame(Motion::DRAFT, $motion->fresh()->status);
    }

    public function test_non_owner_cannot_update_publish_or_cancel(): void
    {
        $owner = $this->verified('Owner');
        $other = $this->verified('Other');
        $motion = Motion::factory()->draft()->create(['created_by' => $owner->id, 'title' => 'Original']);

        $this->assertContains($this->actingAs($other)->put(route('votes.update', $motion), $this->payload())->status(), [403, 404]);
        $this->assertContains($this->actingAs($other)->post(route('votes.publish', $motion))->status(), [403, 404]);
        $this->assertContains($this->actingAs($other)->post(route('votes.cancel', $motion))->status(), [403, 404]);

        $fresh = $motion->fresh();
        $this->assertSame('Original', $fresh->title);
        $this->assertSame(Motion::DRAFT, $fresh->status);
    }
}
