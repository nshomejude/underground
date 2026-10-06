<?php

declare(strict_types=1);

namespace Domain\Verification\Repositories;

use App\Models\CompanyVerification;
use App\Models\IdentityVerification;
use Domain\Verification\VerificationKind;
use Illuminate\Support\Collection;

/**
 * Persistence port for identity/company submissions. The Eloquent models remain the storage
 * representation; the aggregate rules live in Domain\Verification\VerificationRules and the handlers.
 */
interface SubmissionRepository
{
    public function emailVerified(int $userId): bool;

    public function isAdmin(int $userId): bool;

    /** Pass $forUpdate inside a transaction to lock the row until it commits. */
    public function find(VerificationKind $kind, int $id, bool $excludeDrafts = false, bool $forUpdate = false): IdentityVerification|CompanyVerification|null;

    public function latest(int $userId, VerificationKind $kind): IdentityVerification|CompanyVerification|null;

    /** The one open submission (draft, submitted, in review), if any. */
    public function active(int $userId, VerificationKind $kind, bool $forUpdate = false): IdentityVerification|CompanyVerification|null;

    /** Expiry of the currently valid approval that lasts longest, if any. */
    public function currentApprovalExpiry(int $userId, VerificationKind $kind): ?\DateTimeInterface;

    /**
     * Newest first, as plain facts for the status summary.
     *
     * @return list<array{status: string, current_approval: bool}>
     */
    public function history(int $userId, VerificationKind $kind): array;

    public function createDraft(int $userId, VerificationKind $kind): IdentityVerification|CompanyVerification;

    /** @param  array<string, mixed>  $attributes */
    public function update(IdentityVerification|CompanyVerification $row, array $attributes): void;

    /** Drafts vanish entirely, with their audit events. */
    public function deleteDraft(IdentityVerification|CompanyVerification $row): void;

    /** @param  array<string, mixed>  $meta */
    public function recordEvent(IdentityVerification|CompanyVerification $row, string $event, ?int $actorId = null, ?string $note = null, array $meta = []): void;

    /**
     * Review queue rows, unsorted: [kind, row, at].
     *
     * @return Collection<int, array{kind: string, row: IdentityVerification|CompanyVerification, at: \DateTimeInterface}>
     */
    public function queue(?VerificationKind $type, string $status, string $search): Collection;

    /** @return iterable<IdentityVerification|CompanyVerification> */
    public function lapsedApprovals(VerificationKind $kind): iterable;

    /** @return iterable<IdentityVerification|CompanyVerification> */
    public function purgeable(VerificationKind $kind, \DateTimeInterface $cutoff): iterable;

    /** @return iterable<IdentityVerification|CompanyVerification> */
    public function strippable(VerificationKind $kind, \DateTimeInterface $before): iterable;
}
