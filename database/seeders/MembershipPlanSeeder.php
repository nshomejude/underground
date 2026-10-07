<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\MembershipPlan;
use Illuminate\Database\Seeder;

/**
 * One comparable plan per membership tier. Idempotent: keyed on slug, and it
 * never overwrites a plan staff have already edited (price, copy) once it
 * exists. Plans carry no price of their own: every tier pays the fee catalogue
 * (10 000 FCFA registration + 50 000 FCFA/year, see FeeCatalogueSeeder). The
 * Honorary/Special plan is inactive: that tier is conferred by staff, never
 * requested by a member.
 */
final class MembershipPlanSeeder extends Seeder
{
    public function run(): void
    {
        foreach (self::plans() as $plan) {
            MembershipPlan::firstOrCreate(['slug' => $plan['slug']], $plan);
        }
    }

    /** @return list<array<string, mixed>> */
    public static function plans(): array
    {
        $plan = static fn (string $slug, string $name, string $tagline, int $rank, int $position, bool $active = true): array => [
            'slug' => $slug,
            'tier_slug' => $slug,
            'name' => $name,
            'tagline' => $tagline,
            'price_cents' => null,
            'currency' => 'XAF',
            'billing_interval' => 'year',
            'features' => self::features($rank),
            'limits' => self::limits($rank),
            'is_featured' => $slug === 'standard-company',
            'is_active' => $active,
            'position' => $position,
        ];

        return [
            $plan('micro-small-enterprise', 'Micro/Small Enterprise', 'For very small businesses taking their first step into the federation.', 1, 1),
            $plan('startup', 'Startup', 'For recognised startups looking for partners, mentors and investors.', 1, 2),
            $plan('standard-company', 'Standard Company', 'The standard membership for registered SMEs and companies.', 2, 3),
            $plan('cooperative-association', 'Cooperative/Association', 'For cooperatives and structured business groups acting for their members.', 2, 4),
            $plan('institutional-partner', 'Institutional/Corporate Partner', 'For institutions, chambers and strategic partners admitted under a special category.', 3, 5),
            $plan('honorary-special', 'Honorary/Special', 'Conferred by the federation on distinguished members. Not open to requests.', 3, 6, false),
        ];
    }

    /** @return list<string> */
    private static function features(int $rank): array
    {
        return match ($rank) {
            1 => [
                'Membership card and certificate of membership',
                'Listing in the member directory once identity is verified',
                'Up to 10 connection requests per month',
                'Private messaging with your accepted connections',
                'Votes on motions open to all members',
                'Verified identity and verified company badges',
                'Standard response to private inquiries',
            ],
            2 => [
                'Membership card and certificate of membership',
                'Listing in the member directory once identity is verified',
                'Up to 30 connection requests per month',
                'Private messaging with your accepted connections',
                'Votes on motions open to level 2 members and above',
                'Consideration for selected invitation-only forums',
                'Verified identity and verified company badges',
                'Priority response to private inquiries',
            ],
            default => [
                'Membership card and certificate of membership',
                'Listing in the member directory once identity is verified',
                'Unlimited connection requests',
                'Private messaging with your accepted connections',
                'Votes on every motion, and the right to open motions',
                'Standing access to invitation-only forums',
                'Verified identity and verified company badges',
                'Priority response to private inquiries, with a named contact',
            ],
        };
    }

    /** @return array<string, mixed> */
    private static function limits(int $rank): array
    {
        return match ($rank) {
            1 => ['connection_requests_per_month' => 10, 'vote_rank' => 1, 'can_create_motions' => false, 'forum_access' => 'none', 'inquiry_response' => 'standard'],
            2 => ['connection_requests_per_month' => 30, 'vote_rank' => 2, 'can_create_motions' => false, 'forum_access' => 'selected', 'inquiry_response' => 'priority'],
            default => ['connection_requests_per_month' => null, 'vote_rank' => 3, 'can_create_motions' => true, 'forum_access' => 'all', 'inquiry_response' => 'dedicated'],
        };
    }
}
