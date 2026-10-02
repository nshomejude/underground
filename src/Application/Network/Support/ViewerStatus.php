<?php

declare(strict_types=1);

namespace Application\Network\Support;

use App\Models\MemberProfile;
use App\Models\User;
use Domain\Network\Access\MemberStanding;
use Domain\Network\Access\MemberStandingReader;
use Domain\Network\Policies\NetworkAccessPolicy;
use Domain\Shared\Exceptions\RuleViolation;

/** What the directory pages need to know about the person looking at them. */
final class ViewerStatus
{
    public function __construct(
        private readonly MemberStandingReader $members,
        private readonly NetworkAccessPolicy $access,
    ) {}

    /** The viewer's standing, or a 403 when they may not use the network area. */
    public function requireNetworkAccess(int $viewerId): MemberStanding
    {
        $standing = $this->members->standing($viewerId);

        if ($standing === null || ! $this->access->canUseNetwork($standing)) {
            throw RuleViolation::forbidden('The member network is open to approved members with a verified email address.');
        }

        return $standing;
    }

    /** @return array{profile: ?MemberProfile, verified: bool, listed: bool, hidden: bool} */
    public function of(User $viewer, MemberStanding $standing): array
    {
        $profile = $viewer->profile;

        return [
            'profile' => $profile,
            'verified' => $standing->identityVerified,
            'listed' => $this->access->canBeListed($standing),
            'hidden' => ($profile?->visibility ?? 'members') === 'hidden',
        ];
    }
}
