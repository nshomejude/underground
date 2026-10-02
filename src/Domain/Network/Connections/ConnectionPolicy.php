<?php

declare(strict_types=1);

namespace Domain\Network\Connections;

use DateTimeImmutable;
use Domain\Network\Access\MemberStanding;
use Domain\Network\Policies\NetworkAccessPolicy;
use Domain\Shared\Exceptions\RuleViolation;

/** Whether one member may send another a connection or collaboration request. */
final class ConnectionPolicy
{
    public const COOLDOWN_DAYS = 30;

    public const MAX_PENDING_OUTGOING = 20;

    public const REQUESTS_PER_HOUR = 10;

    public function __construct(private readonly NetworkAccessPolicy $access) {}

    /**
     * The checks run in a fixed order so the member sees the most relevant reason first.
     *
     * @throws RuleViolation with a member-friendly message when a rule blocks the request
     */
    public function assertCanRequest(
        MemberStanding $from,
        MemberStanding $to,
        string $kind,
        bool $blockedPair,
        ?Connection $existing,
        int $pendingOutgoing,
        bool $rateLimited,
        DateTimeImmutable $now,
    ): void {
        if (! in_array($kind, ['connect', 'collaborate'], true)) {
            throw RuleViolation::invalid('Unknown request type.', 'kind');
        }

        if ($from->userId === $to->userId) {
            throw RuleViolation::invalid('You cannot connect with yourself.');
        }

        if (! $this->access->canConnect($from)) {
            throw RuleViolation::forbidden('Verify your identity before sending connection requests.');
        }

        if (! $this->access->canBeListed($to) || $blockedPair) {
            throw RuleViolation::notFound('This member is not available to connect.');
        }

        if ($existing !== null) {
            $this->assertCanReuse($existing, $from->userId, $now);
        }

        if ($pendingOutgoing >= self::MAX_PENDING_OUTGOING) {
            throw RuleViolation::tooManyRequests('You have '.self::MAX_PENDING_OUTGOING.' requests waiting for a reply. Withdraw one or wait for answers before sending more.');
        }

        if ($rateLimited) {
            throw RuleViolation::tooManyRequests('You are sending requests too quickly. Please try again later.');
        }
    }

    /** True when the member whose request was declined must still wait before asking again. */
    public function cooldownActive(Connection $declined, int $requesterId, DateTimeImmutable $now): bool
    {
        $at = $declined->respondedAt();

        return $declined->status() === Connection::DECLINED
            && $declined->requesterId() === $requesterId
            && $at !== null
            && $at > $now->modify('-'.self::COOLDOWN_DAYS.' days');
    }

    private function assertCanReuse(Connection $existing, int $fromId, DateTimeImmutable $now): void
    {
        switch ($existing->status()) {
            case Connection::ACCEPTED:
                throw RuleViolation::conflict('You are already connected.');
            case Connection::PENDING:
                throw RuleViolation::conflict($existing->requesterId() === $fromId
                    ? 'You already have a request waiting with this member.'
                    : 'This member has already sent you a request. Accept it from your connections.');
            case Connection::BLOCKED:
                throw RuleViolation::notFound('This member is not available to connect.');
            case Connection::DECLINED:
                if ($this->cooldownActive($existing, $fromId, $now)) {
                    $until = $existing->respondedAt()?->modify('+'.self::COOLDOWN_DAYS.' days');

                    throw RuleViolation::conflict('This member declined your last request. You can try again on '.$until?->format('j F Y').'.');
                }
        }
    }
}
