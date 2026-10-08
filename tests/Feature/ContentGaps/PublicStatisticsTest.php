<?php

declare(strict_types=1);

namespace Tests\Feature\ContentGaps;

use App\Models\User;
use Application\Content\Queries\PublicStatistics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PublicStatisticsTest extends TestCase
{
    use RefreshDatabase;

    private function company(string $name, string $status = 'active', ?string $region = 'centre'): void
    {
        DB::table('companies')->insert([
            'legal_name' => $name,
            'slug' => str($name)->slug()->value(),
            'status' => $status,
            'region' => $region,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @return array<string, array{mode: string, value: string, as_of: string}> */
    private function form(array $overrides = []): array
    {
        $rows = [];
        foreach (['members', 'regions', 'sectors', 'programmes', 'partnerships'] as $key) {
            $rows[$key] = ['mode' => 'live', 'value' => '', 'as_of' => ''];
        }
        foreach (['years' => '20+', 'satisfaction' => '95 %', 'secure' => '100 %'] as $key => $value) {
            $rows[$key] = ['mode' => 'manual', 'value' => $value, 'as_of' => '2026-01-01'];
        }

        return ['stats' => array_replace_recursive($rows, $overrides)];
    }

    public function test_only_admins_reach_the_statistics_screen(): void
    {
        $this->get(route('admin.public-statistics.edit'))->assertRedirect(route('login'));
        $member = User::factory()->create(['is_admin' => false]);
        $this->actingAs($member)->get(route('admin.public-statistics.edit'))->assertForbidden();
        $this->actingAs($member)->put(route('admin.public-statistics.update'), $this->form())->assertForbidden();

        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->get(route('admin.public-statistics.edit'))->assertOk()->assertSee('Public statistics');
    }

    public function test_live_mode_counts_real_data_by_default(): void
    {
        $this->company('Alpha SARL', 'active', 'centre');
        $this->company('Beta SA', 'active', 'littoral');
        $this->company('Gamma SA', 'active', 'littoral');
        $this->company('Dormant SA', 'lapsed', 'ouest');

        $stats = app(PublicStatistics::class)->all();

        $this->assertSame('live', $stats['members']['mode']);
        $this->assertSame('3', $stats['members']['value']);
        $this->assertSame('2', $stats['regions']['value']);
        $this->assertSame('manual', $stats['years']['mode']);

        $this->get('/')->assertOk()->assertSee('Members');
    }

    public function test_live_zero_falls_back_to_the_config_figure(): void
    {
        config(['fecapme.stats' => [['key' => 'members', 'value' => '2 500+', 'icon' => 'users']]]);

        $this->assertSame('2 500+', app(PublicStatistics::class)->value('members'));
    }

    public function test_manual_mode_shows_the_admin_value_on_public_pages(): void
    {
        $this->company('Alpha SARL');
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->put(route('admin.public-statistics.update'), $this->form([
            'members' => ['mode' => 'manual', 'value' => '4 321+', 'as_of' => '2026-09-30'],
            'satisfaction' => ['value' => '97 %'],
        ]))->assertRedirect(route('admin.public-statistics.edit'));

        $this->assertDatabaseHas('public_statistics', ['key' => 'members', 'mode' => 'manual', 'value' => '4 321+']);

        $this->get('/')->assertOk()->assertSee('4 321+');
        $this->get(route('adhesion.index'))->assertOk()->assertSee('4 321');
        $this->get(route('services.digital'))->assertOk()->assertSee('97 %');
    }

    public function test_validation_rejects_live_without_source_and_manual_without_value(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->put(route('admin.public-statistics.update'), $this->form([
            'years' => ['mode' => 'live'],
        ]))->assertSessionHasErrors('stats.years.mode');

        $this->actingAs($admin)->put(route('admin.public-statistics.update'), $this->form([
            'members' => ['mode' => 'manual', 'value' => ''],
        ]))->assertSessionHasErrors('stats.members.value');

        $this->actingAs($admin)->put(route('admin.public-statistics.update'), $this->form([
            'members' => ['mode' => 'manual', 'value' => '1', 'as_of' => now()->addDays(3)->toDateString()],
        ]))->assertSessionHasErrors('stats.members.as_of');

        $this->assertDatabaseCount('public_statistics', 0);
    }

    public function test_french_labels_on_the_admin_screen(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'locale' => 'fr']);

        $this->actingAs($admin)->get(route('admin.public-statistics.edit', ['lang' => 'fr']))
            ->assertOk()->assertSee('Statistiques publiques')->assertSee('En direct (données réelles)', false);
    }
}
