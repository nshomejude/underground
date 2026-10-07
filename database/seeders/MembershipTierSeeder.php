<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Infrastructure\Persistence\Eloquent\Models\MembershipTierRecord;

/**
 * Seeds FECAPME's six membership categories (client decision). Each issues its
 * own membership certificate type. Honorary/Special is admin-assigned only
 * (self_apply = false) and never appears on the public apply pages. Access
 * ranks live in config('network.tier_ranks').
 */
final class MembershipTierSeeder extends Seeder
{
    /** @return list<array{slug: string, name: string, audience: string, certificate_title: string, self_apply: bool, icon: string, position: int}> */
    public static function tiers(): array
    {
        return [
            [
                'slug' => 'micro-small-enterprise',
                'name' => 'Micro/Small Enterprise',
                'audience' => 'For very small businesses and micro-enterprises (TPEs) that want the backing of the federation, access to its network and a recognised membership status.',
                'certificate_title' => 'Micro/Small Enterprise Membership Certificate',
                'self_apply' => true,
                'icon' => 'briefcase',
                'position' => 1,
            ],
            [
                'slug' => 'startup',
                'name' => 'Startup',
                'audience' => 'For recognised startups building innovative products or services, looking for partners, mentors, investors and visibility among established businesses.',
                'certificate_title' => 'Startup Membership Certificate',
                'self_apply' => true,
                'icon' => 'target',
                'position' => 2,
            ],
            [
                'slug' => 'standard-company',
                'name' => 'Standard Company',
                'audience' => 'For registered SMEs and companies. The standard membership category, with full access to the member directory, networking, member benefits and federation votes.',
                'certificate_title' => 'Standard Company Membership Certificate',
                'self_apply' => true,
                'icon' => 'building-2',
                'position' => 3,
            ],
            [
                'slug' => 'cooperative-association',
                'name' => 'Cooperative/Association',
                'audience' => 'For cooperatives, associations and structured business groups that represent several enterprises and want to work with the federation on their behalf.',
                'certificate_title' => 'Cooperative/Association Membership Certificate',
                'self_apply' => true,
                'icon' => 'users',
                'position' => 4,
            ],
            [
                'slug' => 'institutional-partner',
                'name' => 'Institutional/Corporate Partner',
                'audience' => 'For larger organisations, institutions, chambers, support organisations and strategic partners admitted under a special category after review by the federation.',
                'certificate_title' => 'Institutional/Corporate Partner Membership Certificate',
                'self_apply' => true,
                'icon' => 'landmark',
                'position' => 5,
            ],
            [
                'slug' => 'honorary-special',
                'name' => 'Honorary/Special',
                'audience' => 'Conferred by the federation on distinguished individuals and organisations in recognition of their contribution. Not open to applications.',
                'certificate_title' => 'Honorary/Special Membership Certificate',
                'self_apply' => false,
                'icon' => 'gem',
                'position' => 6,
            ],
        ];
    }

    public function run(): void
    {
        foreach (self::tiers() as $tier) {
            MembershipTierRecord::query()->updateOrCreate(['slug' => $tier['slug']], $tier);
        }
    }
}
