<?php

declare(strict_types=1);

namespace Application\Network\Queries;

use App\Models\MemberProfile;
use Domain\Network\Access\MemberStandingReader;
use Domain\Network\Policies\NetworkAccessPolicy;
use Domain\Network\Profile\ProfileCompleteness;
use Domain\Shared\Exceptions\RuleViolation;

final class GetOwnProfileHandler
{
    public function __construct(
        private readonly MemberStandingReader $members,
        private readonly NetworkAccessPolicy $access,
    ) {}

    public function __invoke(GetOwnProfile $query): OwnProfileView
    {
        $profile = MemberProfile::query()->where('user_id', $query->userId)->with('user')->first()
            ?? throw RuleViolation::notFound('Profile not found.');
        $standing = $this->members->standing($query->userId) ?? throw RuleViolation::notFound('Member not found.');

        $attributes = $profile->only([...\Domain\Network\Profile\MemberProfile::EDITABLE, 'avatar_path']);

        return new OwnProfileView(
            profile: $profile,
            checklist: ProfileCompleteness::checklist($attributes),
            score: ProfileCompleteness::score($attributes),
            canUseNetwork: $this->access->canUseNetwork($standing),
            isMember: $this->access->isApprovedMember($standing),
            identityVerified: $standing->identityVerified,
        );
    }
}
