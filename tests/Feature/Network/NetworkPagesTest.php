<?php

declare(strict_types=1);

namespace Tests\Feature\Network;

use App\Models\IdentityVerification;
use App\Models\MemberProfile;
use App\Models\User;
use Tests\Feature\Messaging\MessagingTestCase;

final class NetworkPagesTest extends MessagingTestCase
{
    private function approved(string $name): User
    {
        $u = $this->member($name);
        $u->forceFill(['email_verified_at' => now()])->save();
        IdentityVerification::factory()->approved()->create(['user_id' => $u->id]);

        return $u;
    }

    private function profileFor(User $user, array $over = []): MemberProfile
    {
        return MemberProfile::factory()->complete()->create($over + ['user_id' => $user->id, 'display_name' => $user->name]);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('network.index'))->assertRedirect(route('login'));
        $this->get(route('network.matches'))->assertRedirect(route('login'));
        $this->get(route('network.show', 'anyone'))->assertRedirect(route('login'));
    }

    public function test_non_approved_users_are_turned_away(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        foreach ([route('network.index'), route('network.matches'), route('network.show', 'anyone')] as $url) {
            $this->actingAs($user)->get($url)->assertRedirect(route('account.show'));
        }
    }

    public function test_directory_lists_visible_members_and_hides_hidden_ones(): void
    {
        $viewer = $this->approved('Viewer Vee');
        $this->profileFor($viewer);
        $this->profileFor($this->approved('Visible Valentina'));
        $this->profileFor($this->approved('Hidden Hortense'), ['visibility' => 'hidden']);

        $this->actingAs($viewer)->get(route('network.index'))
            ->assertOk()->assertSee('Visible Valentina')->assertDontSee('Hidden Hortense');
        $this->actingAs($viewer)->get(route('network.index', ['q' => 'Valentina', 'sort' => 'name']))
            ->assertOk()->assertSee('Visible Valentina');
    }

    public function test_directory_rejects_invalid_filters(): void
    {
        $viewer = $this->approved('Viewer Vee');

        $this->actingAs($viewer)->get(route('network.index', ['sort' => 'bogus', 'sector' => ['not-a-sector'], 'page' => 0]))
            ->assertSessionHasErrors(['sort', 'sector.0', 'page']);
    }

    public function test_member_page_renders_and_unknown_or_hidden_profiles_are_404(): void
    {
        $viewer = $this->approved('Viewer Vee');
        $this->profileFor($viewer);
        $target = $this->profileFor($this->approved('Target Tomasz'));
        $hidden = $this->profileFor($this->approved('Hidden Hortense'), ['visibility' => 'hidden']);

        $this->actingAs($viewer)->get(route('network.show', $target->slug))->assertOk()->assertSee('Target Tomasz');
        $this->actingAs($viewer)->get(route('network.show', 'no-such-member'))->assertNotFound();
        $this->actingAs($viewer)->get(route('network.show', $hidden->slug))->assertNotFound();
    }

    public function test_matches_page_renders(): void
    {
        $viewer = $this->approved('Viewer Vee');
        $this->profileFor($viewer);
        $this->profileFor($this->approved('Match Marta'));

        $this->actingAs($viewer)->get(route('network.matches'))->assertOk();
    }
}
