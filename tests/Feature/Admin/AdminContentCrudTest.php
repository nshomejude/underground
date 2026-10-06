<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\MembershipPlan;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Infrastructure\Persistence\Eloquent\Models\EventRecord;
use Infrastructure\Persistence\Eloquent\Models\PartnerCategoryRecord;
use Infrastructure\Persistence\Eloquent\Models\PortfolioEngagementRecord;
use Infrastructure\Persistence\Eloquent\Models\ProjectRecord;
use Infrastructure\Persistence\Eloquent\Models\TeamMemberRecord;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class AdminContentCrudTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: class-string<Model>, 2: string, 3: array<string, mixed>, 4: list<string>}>
     */
    public static function resources(): array
    {
        return [
            'events' => ['events', EventRecord::class, 'events', [
                'slug' => 'annual-summit', 'name' => 'Annual Summit', 'date' => '2026-12-01',
                'location' => 'Geneva', 'description' => 'Members convene.', 'position' => 1,
            ], ['slug', 'name', 'date', 'location', 'description', 'position']],
            'partners' => ['partners', PartnerCategoryRecord::class, 'partner_categories', [
                'slug' => 'sovereign-funds', 'icon' => 'globe', 'title' => 'Sovereign Funds',
                'body' => 'Long-horizon capital.', 'position' => 1,
            ], ['slug', 'icon', 'title', 'body', 'position']],
            'portfolio' => ['portfolio', PortfolioEngagementRecord::class, 'portfolio_engagements', [
                'slug' => 'port-expansion', 'sector' => 'Maritime', 'title' => 'Port Expansion',
                'summary' => 'Deep-water berth.', 'outcome' => 'Delivered on time', 'position' => 1,
            ], ['slug', 'sector', 'title', 'summary', 'outcome', 'position']],
            'projects' => ['projects', ProjectRecord::class, 'projects', [
                'slug' => 'grid-upgrade', 'icon' => 'target', 'title' => 'Grid Upgrade',
                'sector' => 'Energy', 'body' => 'Transmission build-out.', 'position' => 1,
            ], ['slug', 'icon', 'title', 'sector', 'body', 'position']],
            'team' => ['team', TeamMemberRecord::class, 'team_members', [
                'slug' => 'jane-doe', 'name' => 'Jane Doe', 'title' => 'Managing Partner',
                'background' => 'Twenty years in infrastructure.', 'icon' => 'target', 'position' => 1,
            ], ['slug', 'name', 'title', 'background', 'icon', 'position']],
            'plans' => ['plans', MembershipPlan::class, 'membership_plans', [
                'name' => 'Gold Circle', 'slug' => 'gold-circle', 'tagline' => 'For principals',
                'tier_slug' => 'principal-circle', 'price' => '1200', 'currency' => 'USD',
                'billing_interval' => 'year', 'features' => "Forum access\nPriority desk",
                'connection_requests_per_month' => 20, 'vote_rank' => 2,
                'forum_access' => 'all', 'inquiry_response' => 'priority', 'position' => 1,
            ], ['name', 'slug', 'tier_slug', 'currency', 'billing_interval', 'vote_rank', 'forum_access', 'inquiry_response', 'position']],
        ];
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    private function routeKey(Model $record): mixed
    {
        return $record instanceof MembershipPlan ? $record : $record->getAttribute('slug');
    }

    #[DataProvider('resources')]
    public function test_guests_are_redirected_to_login(string $name): void
    {
        $this->get(route("admin.$name.create"))->assertRedirect(route('login'));
        $this->post(route("admin.$name.store"), [])->assertRedirect(route('login'));
    }

    #[DataProvider('resources')]
    public function test_non_admins_are_forbidden(string $name, string $model, string $table, array $payload): void
    {
        $member = User::factory()->create(['is_admin' => false]);

        $this->actingAs($member)->get(route("admin.$name.create"))->assertForbidden();
        $this->actingAs($member)->post(route("admin.$name.store"), $payload)->assertForbidden();
        $this->assertDatabaseMissing($table, ['slug' => $payload['slug']]);
    }

    #[DataProvider('resources')]
    public function test_admin_can_open_the_create_form(string $name): void
    {
        $this->actingAs($this->admin())->get(route("admin.$name.create"))->assertOk();
    }

    #[DataProvider('resources')]
    public function test_admin_can_store_a_record(string $name, string $model, string $table, array $payload): void
    {
        $this->actingAs($this->admin())->post(route("admin.$name.store"), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route("admin.$name.index"));

        $this->assertDatabaseHas($table, ['slug' => $payload['slug']]);
    }

    #[DataProvider('resources')]
    public function test_store_validates_input(string $name, string $model, string $table, array $payload, array $required): void
    {
        $invalid = array_fill_keys($required, '');
        $invalid['slug'] = 'Not A Slug!';

        $this->actingAs($this->admin())->post(route("admin.$name.store"), $invalid)
            ->assertSessionHasErrors($required);

        $this->assertDatabaseCount($table, 0);
    }

    #[DataProvider('resources')]
    public function test_admin_can_open_the_edit_form(string $name, string $model): void
    {
        $record = $model::factory()->create();

        $this->actingAs($this->admin())->get(route("admin.$name.edit", $this->routeKey($record)))->assertOk();
    }

    #[DataProvider('resources')]
    public function test_non_admins_cannot_update(string $name, string $model, string $table, array $payload): void
    {
        $record = $model::factory()->create();
        $member = User::factory()->create(['is_admin' => false]);

        $this->actingAs($member)->put(route("admin.$name.update", $this->routeKey($record)), $payload)->assertForbidden();
        $this->assertDatabaseMissing($table, ['slug' => $payload['slug']]);
    }

    #[DataProvider('resources')]
    public function test_admin_can_update_a_record(string $name, string $model, string $table, array $payload): void
    {
        $record = $model::factory()->create();

        $this->actingAs($this->admin())->put(route("admin.$name.update", $this->routeKey($record)), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route("admin.$name.index"));

        $this->assertDatabaseHas($table, ['slug' => $payload['slug']]);
        $this->assertDatabaseCount($table, 1);
    }

    #[DataProvider('resources')]
    public function test_update_validates_input(string $name, string $model, string $table, array $payload, array $required): void
    {
        $record = $model::factory()->create();
        $invalid = array_fill_keys($required, '');

        $this->actingAs($this->admin())->put(route("admin.$name.update", $this->routeKey($record)), $invalid)
            ->assertSessionHasErrors($required);

        $this->assertDatabaseHas($table, ['slug' => $record->getAttribute('slug')]);
    }

    /**
     * @return array<string, mixed>
     */
    private function settingsPayload(): array
    {
        return [
            'site_name' => 'FECAPME Test',
            'site_tagline' => 'Tagline',
            'contact_email' => 'desk@example.com',
            'contact_phone' => '',
            'social_links' => [['label' => 'LinkedIn', 'url' => 'https://example.com/in']],
            'footer_note' => '',
            'meta_title' => 'Meta title',
            'meta_description' => 'Meta description',
            'og_image_url' => '',
            'twitter_handle' => '',
            'maintenance_message' => '',
        ];
    }

    public function test_settings_guest_is_redirected(): void
    {
        $this->get(route('admin.settings.edit'))->assertRedirect(route('login'));
        $this->put(route('admin.settings.update'), $this->settingsPayload())->assertRedirect(route('login'));
    }

    public function test_settings_non_admin_is_forbidden(): void
    {
        $member = User::factory()->create(['is_admin' => false]);

        $this->actingAs($member)->get(route('admin.settings.edit'))->assertForbidden();
        $this->actingAs($member)->put(route('admin.settings.update'), $this->settingsPayload())->assertForbidden();
        $this->assertDatabaseMissing('site_settings', ['site_name' => 'FECAPME Test']);
    }

    public function test_admin_can_view_and_update_settings(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.settings.edit'))->assertOk();

        $this->actingAs($admin)->put(route('admin.settings.update'), $this->settingsPayload())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.settings.edit'));

        $this->assertDatabaseHas('site_settings', ['site_name' => 'FECAPME Test', 'contact_email' => 'desk@example.com']);
    }

    public function test_settings_update_validates_input(): void
    {
        $this->actingAs($this->admin())->put(route('admin.settings.update'), [
            'site_name' => '', 'site_tagline' => '', 'contact_email' => 'not-an-email',
            'meta_title' => '', 'meta_description' => '', 'og_image_url' => 'nope',
        ])->assertSessionHasErrors(['site_name', 'site_tagline', 'contact_email', 'meta_title', 'meta_description', 'og_image_url']);

        $this->assertDatabaseMissing('site_settings', ['contact_email' => 'not-an-email']);
    }
}
