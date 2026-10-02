<?php

declare(strict_types=1);

namespace Domain\Network\Connections;

use Domain\Network\Access\MemberStanding;
use Domain\Network\Access\MemberStandingReader;
use Domain\Network\Policies\NetworkAccessPolicy;
use Domain\Network\Repositories\ConnectionRepository;
use Domain\Network\Repositories\ProfileRepository;
use Domain\Shared\Exceptions\RuleViolation;

/** Finds the member a profile slug points at, as far as the viewer is allowed to know they exist. */
final class ConnectionTargets
{
    public function __construct(
        private readonly ProfileRepository $profiles,
        private readonly ConnectionRepository $connections,
        private readonly MemberStandingReader $members,
        private readonly NetworkAccessPolicy $access,
    ) {}

    /**
     * Unlisted members only resolve when a connection row already exists between the two.
     *
     * @throws RuleViolation (404) when there is no such visible member
     */
    public function resolve(int $viewerId, string $slug): MemberStanding
    {
        $userId = $this->profiles->userIdForSlug($slug)
            ?? throw RuleViolation::notFound('Member not found.');

        $target = $this->members->standing($userId)
            ?? throw RuleViolation::notFound('Member not found.');

        $visible = $this->access->canBeListed($target)
            || $this->connections->between($viewerId, $userId) !== null;

        if (! $visible) {
            throw RuleViolation::notFound('Member not found.');
        }

        return $target;
    }
}
