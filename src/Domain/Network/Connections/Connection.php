<?php

declare(strict_types=1);

namespace Domain\Network\Connections;

use DateTimeImmutable;
use Domain\Network\Events\ConnectionAccepted;
use Domain\Network\Events\ConnectionRequested;
use Domain\Network\Events\ConnectionWithdrawn;
use Domain\Network\Events\MemberBlocked;
use Domain\Network\Events\MemberUnblocked;
use Domain\Shared\Concerns\RecordsDomainEvents;
use Domain\Shared\Exceptions\RuleViolation;

/**
 * A connection or collaboration request between two members and where it
 * stands: pending, accepted, declined or blocked. One row per pair of members;
 * a declined or blocked row is reused when the pair interacts again.
 */
final class Connection
{
    use RecordsDomainEvents;

    public const PENDING = 'pending';

    public const ACCEPTED = 'accepted';

    public const DECLINED = 'declined';

    public const BLOCKED = 'blocked';

    /**
     * @param  list<string>|null  $sharedSectors
     */
    public function __construct(
        private ?int $id,
        private int $requesterId,
        private int $addresseeId,
        private string $kind,
        private string $status,
        private ?int $blockedBy = null,
        private ?string $message = null,
        private ?string $topic = null,
        private ?array $sharedSectors = null,
        private ?int $matchScore = null,
        private ?DateTimeImmutable $respondedAt = null,
    ) {}

    /**
     * Open a request. Pass the pair's existing row (declined, past its cooldown) to reuse it.
     *
     * @param  list<string>  $sectors  sectors in common to highlight on a collaboration request
     */
    public static function request(
        int $fromId,
        int $toId,
        string $kind,
        string $message,
        ?string $topic,
        array $sectors,
        ?int $matchScore,
        ?self $existing = null,
    ): self {
        $connection = $existing ?? new self(null, $fromId, $toId, $kind, self::PENDING);

        $connection->requesterId = $fromId;
        $connection->addresseeId = $toId;
        $connection->kind = $kind;
        $connection->status = self::PENDING;
        $connection->blockedBy = null;
        $connection->message = $message;
        $connection->topic = $kind === 'collaborate' ? $topic : null;
        $connection->sharedSectors = $kind === 'collaborate' ? array_values($sectors) : null;
        $connection->matchScore = $matchScore;
        $connection->respondedAt = null;

        $connection->recordThat(static fn () => new ConnectionRequested(
            connectionId: (int) $connection->id,
            requesterId: $fromId,
            addresseeId: $toId,
            kind: $kind,
        ));

        return $connection;
    }

    /** The addressee answers a pending request. Accepting needs them to be allowed to connect. */
    public function respond(int $actorId, bool $accept, bool $actorMayConnect, DateTimeImmutable $now): void
    {
        if ($this->addresseeId !== $actorId) {
            throw RuleViolation::forbidden('This request is no longer waiting for your reply.');
        }

        if (! $this->isPending()) {
            throw RuleViolation::conflict('This request is no longer waiting for your reply.');
        }

        if ($accept && ! $actorMayConnect) {
            throw RuleViolation::forbidden('Verify your identity before accepting connections.');
        }

        $this->status = $accept ? self::ACCEPTED : self::DECLINED;
        $this->respondedAt = $now;

        if ($accept) {
            $this->recordThat(fn () => new ConnectionAccepted(
                connectionId: (int) $this->id,
                requesterId: $this->requesterId,
                addresseeId: $this->addresseeId,
                kind: $this->kind,
            ));
        }
    }

    /** The requester takes back a pending request. The caller then deletes the row. */
    public function withdraw(int $actorId): void
    {
        if ($this->requesterId !== $actorId) {
            throw RuleViolation::forbidden('Only your own pending requests can be withdrawn.');
        }

        if (! $this->isPending()) {
            throw RuleViolation::conflict('Only your own pending requests can be withdrawn.');
        }

        $this->recordThat(fn () => new ConnectionWithdrawn(
            connectionId: (int) $this->id,
            requesterId: $this->requesterId,
            addresseeId: $this->addresseeId,
        ));
    }

    /** Either side ends an accepted connection. The caller then deletes the row (the conversation goes with it). */
    public function assertCanBeRemovedBy(int $actorId): void
    {
        if (! $this->involves($actorId) || $this->status !== self::ACCEPTED) {
            throw RuleViolation::conflict('That connection cannot be removed.');
        }
    }

    /** Block a member: reuses the pair's row when there is one, otherwise creates it. */
    public static function block(int $blockerId, int $targetId, ?self $existing, DateTimeImmutable $now): self
    {
        if ($blockerId === $targetId) {
            throw RuleViolation::invalid('You cannot block yourself.');
        }

        // 404, not 409: a blocked member must not learn they are blocked.
        if ($existing !== null && $existing->status === self::BLOCKED && $existing->blockedBy !== $blockerId) {
            throw RuleViolation::notFound('Member not found.');
        }

        if ($existing !== null && $existing->isBlockedBy($blockerId)) {
            return $existing;
        }

        $connection = $existing ?? new self(null, $blockerId, $targetId, 'connect', self::BLOCKED);
        $connection->status = self::BLOCKED;
        $connection->blockedBy = $blockerId;
        $connection->respondedAt = $now;

        $connection->recordThat(static fn () => new MemberBlocked(
            connectionId: (int) $connection->id,
            blockerId: $blockerId,
            blockedId: $targetId,
        ));

        return $connection;
    }

    /** The blocker lifts their block. The caller then deletes the row. */
    public function unblockBy(int $actorId): void
    {
        if (! $this->isBlockedBy($actorId)) {
            throw RuleViolation::notFound('Member not found.');
        }

        $this->recordThat(fn () => new MemberUnblocked(
            connectionId: (int) $this->id,
            blockerId: $actorId,
            blockedId: $this->requesterId === $actorId ? $this->addresseeId : $this->requesterId,
        ));
    }

    public function isBlockedBy(int $userId): bool
    {
        return $this->status === self::BLOCKED && $this->blockedBy === $userId;
    }

    public function involves(int $userId): bool
    {
        return $this->requesterId === $userId || $this->addresseeId === $userId;
    }

    public function assignId(int $id): void
    {
        $this->id = $id;
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function requesterId(): int
    {
        return $this->requesterId;
    }

    public function addresseeId(): int
    {
        return $this->addresseeId;
    }

    public function kind(): string
    {
        return $this->kind;
    }

    public function status(): string
    {
        return $this->status;
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    public function blockedBy(): ?int
    {
        return $this->blockedBy;
    }

    public function message(): ?string
    {
        return $this->message;
    }

    public function topic(): ?string
    {
        return $this->topic;
    }

    /** @return list<string>|null */
    public function sharedSectors(): ?array
    {
        return $this->sharedSectors;
    }

    public function matchScore(): ?int
    {
        return $this->matchScore;
    }

    public function respondedAt(): ?DateTimeImmutable
    {
        return $this->respondedAt;
    }
}
