<?php

declare(strict_types=1);

namespace Domain\Verification;

use Domain\Verification\Exceptions\NotPermitted;
use Domain\Verification\Exceptions\RuleViolated;

/**
 * Pure rules of identity and company verification (moved from the old VerificationService).
 * No I/O: every method takes the facts it needs.
 */
final class VerificationRules
{
    /** Document types that have a back side. */
    public const TWO_SIDED = ['national_id', 'drivers_licence', 'residence_permit'];

    public const COMPANY_REQUIRED = ['registration_certificate', 'proof_of_address'];

    public const OPEN_STATUSES = ['draft', 'submitted', 'in_review'];

    public const REVIEWABLE_STATUSES = ['submitted', 'in_review'];

    /** @return list<string> */
    public static function identitySlots(?string $documentType): array
    {
        return in_array($documentType, self::TWO_SIDED, true) ? ['front', 'back'] : ['front'];
    }

    /**
     * @param  array<string, array<string, mixed>>  $files
     * @return list<string>
     */
    public static function missingIdentityFiles(?string $documentType, array $files): array
    {
        return array_values(array_filter(self::identitySlots($documentType), fn ($s) => empty($files[$s]['path'])));
    }

    /**
     * @param  array<string, array<string, mixed>>  $files
     * @return list<string>
     */
    public static function missingCompanyDocuments(array $files): array
    {
        return array_values(array_filter(self::COMPANY_REQUIRED, fn ($s) => empty($files[$s]['path'])));
    }

    /**
     * Public status of one kind for a member: none|draft|submitted|in_review|approved|rejected|expired.
     *
     * @param  list<array{status: string, current_approval: bool}>  $newestFirst
     */
    public static function summarise(array $newestFirst): string
    {
        foreach ($newestFirst as $row) {
            if ($row['current_approval']) {
                return 'approved';
            }
        }

        $latest = $newestFirst[0] ?? null;
        if ($latest === null || $latest['status'] === 'withdrawn') {
            return 'none';
        }

        return $latest['status'] === 'approved' ? 'expired' : $latest['status'];
    }

    /** May the member begin a new submission (none open; not currently approved for long)? */
    public static function canStart(bool $hasOpenSubmission, ?\DateTimeInterface $currentApprovalExpiresAt, \DateTimeInterface $now, int $renewWindowDays = 60): bool
    {
        if ($hasOpenSubmission) {
            return false;
        }
        if ($currentApprovalExpiresAt === null) {
            return true;
        }

        return $currentApprovalExpiresAt <= (new \DateTimeImmutable('@'.$now->getTimestamp()))->modify("+{$renewWindowDays} days");
    }

    public static function assertReviewable(int $ownerId, int $reviewerId, bool $reviewerIsAdmin, string $status): void
    {
        if ($ownerId === $reviewerId) {
            throw NotPermitted::because('You cannot review your own submission.');
        }
        if (! $reviewerIsAdmin) {
            throw NotPermitted::because('Only staff may review submissions.');
        }
        if (! in_array($status, self::REVIEWABLE_STATUSES, true)) {
            throw new RuleViolated('This submission is not awaiting review.');
        }
    }
}
