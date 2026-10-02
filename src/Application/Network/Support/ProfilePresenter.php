<?php

declare(strict_types=1);

namespace Application\Network\Support;

use App\Models\MemberProfile;
use Application\Membership\Queries\ListMembershipTiers;

/** Shapes a profile for other members: only fields that are safe to show. */
final class ProfilePresenter
{
    public function __construct(
        private readonly DirectoryReadModel $directory,
        private readonly ListMembershipTiers $tiers,
    ) {}

    /**
     * Only fields that are safe to show to other signed-in members. Never the
     * account email (only public_email when set), never a phone number, never
     * verification documents.
     *
     * @return array<string, mixed>
     */
    public function publicPayload(MemberProfile $profile): array
    {
        $profile->loadMissing('user');
        $user = $profile->user;
        $name = $profile->display_name ?: (string) $user?->name;
        $tierSlug = $user !== null ? ($this->directory->tierSlugs([$user])[$user->id] ?? null) : null;

        $labels = static fn (?array $keys, array $map): array => collect($keys ?? [])->map(fn ($k) => $map[$k] ?? null)->filter()->values()->all();

        return [
            'slug' => $profile->slug,
            'name' => $name,
            'initials' => $this->initials($name),
            'headline' => $profile->headline,
            'bio' => $profile->bio,
            'avatar_url' => $profile->avatarUrl(),
            'city' => $profile->city,
            'country' => $profile->country,
            'languages' => $profile->languages ?? [],
            'sectors' => $profile->sectors ?? [],
            'sector_labels' => $labels($profile->sectors, (array) config('network.sectors')),
            'supply_chain_roles' => $profile->supply_chain_roles ?? [],
            'supply_chain_role_labels' => $labels($profile->supply_chain_roles, (array) config('network.supply_chain_roles')),
            'seeking_kinds' => $profile->seeking_kinds ?? [],
            'seeking_kind_labels' => $labels($profile->seeking_kinds, (array) config('network.seeking_kinds')),
            'seeking_summary' => $profile->seeking_summary,
            'offering_summary' => $profile->offering_summary,
            'services' => $profile->services ?? [],
            'portfolio' => $profile->portfolio ?? [],
            'website' => $profile->website,
            'linkedin_url' => $profile->linkedin_url,
            'public_email' => $profile->public_email,
            'organisation' => [
                'name' => $profile->organisation_name,
                'role' => $profile->organisation_role,
                'size' => $profile->organisation_size,
                'website' => $profile->organisation_website,
            ],
            'open_to_collaboration' => (bool) $profile->open_to_collaboration,
            'tier_slug' => $tierSlug,
            'tier_name' => $tierSlug !== null ? $this->tiers->bySlug($tierSlug)?->name : null,
            'identity_verified' => $user?->isIdentityVerified() ?? false,
            'company_verified' => $user?->isCompanyVerified() ?? false,
            'completeness' => (int) $profile->completeness,
        ];
    }

    public function initials(string $name): string
    {
        $letters = collect(preg_split('/\s+/', trim($name)) ?: [])
            ->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');

        return $letters !== '' ? $letters : 'U';
    }
}
