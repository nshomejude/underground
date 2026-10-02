<?php

declare(strict_types=1);

namespace Application\Network\Support;

use Application\Membership\Queries\FindMembershipApplicationByEmail;
use DateTimeImmutable;
use Domain\Network\Access\MemberStandingReader;
use Domain\Network\Profile\MemberProfile;
use Domain\Network\Repositories\ProfileRepository;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Str;

/** Makes sure a member has a profile with a safe, unique slug; created on first use and prefilled from their application. */
final class ProfileProvisioner
{
    public function __construct(
        private readonly ProfileRepository $profiles,
        private readonly MemberStandingReader $members,
        private readonly FindMembershipApplicationByEmail $findApplication,
    ) {}

    public function ensure(int $userId): MemberProfile
    {
        $existing = $this->profiles->findByUserId($userId);

        if ($existing !== null) {
            if (! $existing->hasSlug()) {
                $existing->repairSlug($this->uniqueSlug((string) ($existing->displayName() ?: $this->members->standing($userId)?->name)));
                $this->profiles->save($existing);
            }

            return $existing;
        }

        $member = $this->members->standing($userId) ?? throw RuleViolation::notFound('Member not found.');
        $application = ($this->findApplication)($member->email);

        $profile = MemberProfile::start(
            userId: $userId,
            slug: $this->uniqueSlug($member->name),
            displayName: $member->name,
            country: $application?->country,
            organisation: $application?->organisation,
            now: new DateTimeImmutable,
        );
        $this->profiles->save($profile);

        return $profile;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug(Str::limit($name, 60, '')) ?: 'member';
        $slug = $base;
        $i = 2;

        while ($this->profiles->slugExists($slug)) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
