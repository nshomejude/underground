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
        $content = self::publicContent();
        foreach (self::tiers() as $tier) {
            $record = MembershipTierRecord::query()->updateOrCreate(['slug' => $tier['slug']], $tier);
            // Never overwrite copy an admin has already edited.
            if ($record->public_content === null && isset($content[$tier['slug']])) {
                $record->forceFill(['public_content' => $content[$tier['slug']]])->save();
            }
        }
    }

    /**
     * Default public copy per tier (turnover band, audience line, feature checklist), FR + EN.
     * Editorial defaults only: admins change them under Admin > Membership tiers.
     *
     * @return array<string, array<string, array{band: string, audience: string, features: list<string>}>>
     */
    public static function publicContent(): array
    {
        return [
            'micro-small-enterprise' => [
                'fr' => ['band' => 'CA ≤ 10 millions FCFA', 'audience' => 'TPE et micro-entreprises', 'features' => ['Accompagnement personnalisé', 'Formations et ateliers', 'Réseautage', 'Carte de membre']],
                'en' => ['band' => 'Turnover ≤ 10 million FCFA', 'audience' => 'Very small and micro-enterprises', 'features' => ['Personal support', 'Training and workshops', 'Networking', 'Membership card']],
            ],
            'startup' => [
                'fr' => ['band' => 'Moins de 5 ans d’existence', 'audience' => 'Jeunes entreprises innovantes', 'features' => ['Mentorat', 'Visibilité', 'Mise en relation investisseurs', 'Carte de membre']],
                'en' => ['band' => 'Less than 5 years old', 'audience' => 'Young innovative companies', 'features' => ['Mentoring', 'Visibility', 'Investor introductions', 'Membership card']],
            ],
            'standard-company' => [
                'fr' => ['band' => 'CA de 10 à 1 000 millions FCFA', 'audience' => 'PME et sociétés enregistrées', 'features' => ['Répertoire des membres', 'Avantages membres', 'Droit de vote', 'Carte de membre']],
                'en' => ['band' => 'Turnover 10–1,000 million FCFA', 'audience' => 'Registered SMEs and companies', 'features' => ['Member directory', 'Member benefits', 'Voting rights', 'Membership card']],
            ],
            'cooperative-association' => [
                'fr' => ['band' => 'Groupements structurés', 'audience' => 'Coopératives, associations et groupements', 'features' => ['Représentation sectorielle', 'Projets collectifs', 'Plaidoyer']],
                'en' => ['band' => 'Structured groups', 'audience' => 'Cooperatives, associations and business groups', 'features' => ['Sector representation', 'Collective projects', 'Advocacy']],
            ],
            'institutional-partner' => [
                'fr' => ['band' => 'Grandes organisations et institutions', 'audience' => 'Institutions, chambres et partenaires stratégiques', 'features' => ['Partenariats stratégiques', 'Programmes conjoints', 'Visibilité']],
                'en' => ['band' => 'Large organisations and institutions', 'audience' => 'Institutions, chambers and strategic partners', 'features' => ['Strategic partnerships', 'Joint programmes', 'Visibility']],
            ],
            'honorary-special' => [
                'fr' => ['band' => 'Sur décision de la fédération', 'audience' => 'Personnalités et organisations distinguées', 'features' => ['Distinction honorifique', 'Invitations aux événements']],
                'en' => ['band' => 'By decision of the federation', 'audience' => 'Distinguished individuals and organisations', 'features' => ['Honorary distinction', 'Event invitations']],
            ],
        ];
    }
}
