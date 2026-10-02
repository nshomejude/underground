<?php

declare(strict_types=1);

namespace Domain\Network\Events;

use DateTimeImmutable;
use Illuminate\Support\Str;
use Shared\Events\DomainEvent;

/**
 * network.profile.updated.v1: a member changed their profile. The payload names
 * the fields that changed, never their values (profiles hold personal data).
 */
final class ProfileUpdated implements DomainEvent
{
    private readonly string $uuid;

    private readonly DateTimeImmutable $occurredAt;

    /** @param  list<string>  $changedFields */
    public function __construct(
        public readonly int $profileId,
        public readonly int $userId,
        public readonly string $slug,
        public readonly array $changedFields,
        public readonly int $completeness,
        public readonly int $actorId,
    ) {
        $this->uuid = (string) Str::uuid();
        $this->occurredAt = new DateTimeImmutable;
    }

    public function uuid(): string
    {
        return $this->uuid;
    }

    public function type(): string
    {
        return 'network.profile.updated.v1';
    }

    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function aggregateType(): string
    {
        return 'member_profile';
    }

    public function aggregateId(): string
    {
        return (string) $this->profileId;
    }

    public function actorId(): ?string
    {
        return (string) $this->actorId;
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return [
            'profile_id' => $this->profileId,
            'user_id' => $this->userId,
            'slug' => $this->slug,
            'changed_fields' => $this->changedFields,
            'completeness' => $this->completeness,
        ];
    }
}
