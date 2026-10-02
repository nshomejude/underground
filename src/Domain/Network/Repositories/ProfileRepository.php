<?php

declare(strict_types=1);

namespace Domain\Network\Repositories;

use Domain\Network\Profile\MemberProfile;

interface ProfileRepository
{
    public function findByUserId(int $userId): ?MemberProfile;

    /** The owner of a profile slug, or null. */
    public function userIdForSlug(string $slug): ?int;

    public function slugExists(string $slug): bool;

    /** Persists the aggregate (assigning its id when new). */
    public function save(MemberProfile $profile): void;
}
