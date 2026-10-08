<?php

declare(strict_types=1);

namespace Tests\Feature\ContentGaps;

use App\Models\User;
use Database\Seeders\MembershipTierSeeder;
use Domain\Membership\ValueObjects\TierPublicContent;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Infrastructure\Persistence\Eloquent\Models\MembershipTierRecord;
use Tests\TestCase;

final class TierPublicContentTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Standard Company',
            'slug' => 'standard-company',
            'audience' => 'Registered SMEs.',
            'icon' => 'building-2',
            'position' => 3,
            'self_apply' => '1',
            'band_fr' => 'CA de 10 à 1 000 millions FCFA',
            'band_en' => 'Turnover 10–1,000 million FCFA',
            'audience_fr' => 'PME enregistrées',
            'audience_en' => 'Registered SMEs',
            'features_fr' => "Répertoire\nDroit de vote\n\n",
            'features_en' => "Directory\nVoting rights",
        ];
    }

    public function test_non_admins_cannot_edit_tier_content(): void
    {
        MembershipTierRecord::factory()->create(['slug' => 'standard-company']);
        $member = User::factory()->create(['is_admin' => false]);

        $this->actingAs($member)->put(route('admin.membership-tiers.update', 'standard-company'), $this->payload())->assertForbidden();
    }

    public function test_an_admin_saves_bilingual_band_audience_and_features(): void
    {
        MembershipTierRecord::factory()->create(['slug' => 'standard-company']);
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->put(route('admin.membership-tiers.update', 'standard-company'), $this->payload())
            ->assertRedirect(route('admin.membership-tiers.index'));

        $content = MembershipTierRecord::query()->where('slug', 'standard-company')->value('public_content');
        $content = is_string($content) ? json_decode($content, true) : $content;
        $this->assertSame('CA de 10 à 1 000 millions FCFA', $content['fr']['band']);
        $this->assertSame(['Répertoire', 'Droit de vote'], $content['fr']['features']);
        $this->assertSame(['Directory', 'Voting rights'], $content['en']['features']);

        $this->actingAs($admin)->get(route('admin.membership-tiers.edit', 'standard-company'))
            ->assertOk()->assertSee('Turnover 10–1,000 million FCFA');
    }

    public function test_too_many_features_or_long_band_are_rejected(): void
    {
        MembershipTierRecord::factory()->create(['slug' => 'standard-company']);
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->put(route('admin.membership-tiers.update', 'standard-company'), $this->payload([
            'features_en' => implode("\n", array_map(fn ($i) => "Feature {$i}", range(1, 9))),
        ]))->assertSessionHasErrors('features_en');

        $this->actingAs($admin)->put(route('admin.membership-tiers.update', 'standard-company'), $this->payload([
            'band_fr' => str_repeat('x', 81),
        ]))->assertSessionHasErrors('band_fr');
    }

    public function test_english_falls_back_to_french(): void
    {
        $c = TierPublicContent::fromArray(['fr' => ['band' => 'CA ≤ 10 M', 'features' => ['A']], 'en' => ['band' => ' ']]);

        $this->assertSame('CA ≤ 10 M', $c->band('en'));
        $this->assertSame(['A'], $c->features('en'));
        $this->assertNull($c->audience('fr'));

        $this->expectException(RuleViolation::class);
        TierPublicContent::fromArray(['fr' => ['audience' => str_repeat('a', 161)]]);
    }

    public function test_public_pages_render_the_seeded_tier_content_in_both_languages(): void
    {
        $this->seed(MembershipTierSeeder::class);

        $this->get(route('adhesion.index'))->assertOk()
            ->assertSee('Turnover ≤ 10 million FCFA')
            ->assertSee('Less than 5 years old')
            ->assertSee('Investor introductions');

        $this->get(route('membership.index'))->assertOk()
            ->assertSee('Turnover 10–1,000 million FCFA')
            ->assertSee('Voting rights');

        $this->get(route('adhesion.index', ['lang' => 'fr']))->assertOk()
            ->assertSee('CA ≤ 10 millions FCFA')
            ->assertSee('Moins de 5 ans d’existence', false);
    }

    public function test_seeder_does_not_overwrite_admin_edits(): void
    {
        $this->seed(MembershipTierSeeder::class);
        MembershipTierRecord::query()->where('slug', 'startup')->update(['public_content' => json_encode(['fr' => ['band' => 'Édité']])]);

        $this->seed(MembershipTierSeeder::class);

        $this->assertStringContainsString('Édité', (string) json_encode(MembershipTierRecord::query()->where('slug', 'startup')->first()->public_content, JSON_UNESCAPED_UNICODE));
    }
}
