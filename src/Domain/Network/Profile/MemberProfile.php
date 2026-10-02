<?php

declare(strict_types=1);

namespace Domain\Network\Profile;

use DateTimeImmutable;
use Domain\Network\Events\ProfileUpdated;
use Domain\Network\Matching\MatchProfile;
use Domain\Shared\Concerns\RecordsDomainEvents;

/**
 * A member's public profile: what they show other members, plus the weighted
 * completeness score derived from it. Attributes mirror the member_profiles
 * columns (JSON columns as arrays).
 */
final class MemberProfile
{
    use RecordsDomainEvents;

    public const MAX_ROWS = 12;

    /** The fields a member may change. */
    public const EDITABLE = [
        'display_name', 'headline', 'bio', 'city', 'country', 'timezone', 'languages', 'sectors',
        'supply_chain_roles', 'seeking_kinds', 'seeking_summary', 'offering_summary', 'services',
        'portfolio', 'website', 'linkedin_url', 'public_email', 'organisation_name',
        'organisation_role', 'organisation_size', 'organisation_website', 'visibility',
        'open_to_collaboration',
    ];

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __construct(
        private ?int $id,
        public readonly int $userId,
        private string $slug,
        private array $attributes,
        private int $completeness = 0,
        private ?DateTimeImmutable $completedAt = null,
    ) {}

    /** A new, mostly empty profile prefilled from what we already know about the member. */
    public static function start(int $userId, string $slug, string $displayName, ?string $country, ?string $organisation, DateTimeImmutable $now): self
    {
        $profile = new self(null, $userId, $slug, [
            'display_name' => $displayName,
            'country' => $country,
            'organisation_name' => $organisation,
            'visibility' => 'members',
            'open_to_collaboration' => true,
            'avatar_path' => null,
        ]);
        $profile->recompute($now);

        return $profile;
    }

    /** @param  array<string, mixed>  $data  already validated */
    public function update(array $data, DateTimeImmutable $now, ?int $actorId = null): void
    {
        $before = $this->attributes;
        $incoming = array_intersect_key($data, array_flip(self::EDITABLE));
        $this->attributes = array_merge($this->attributes, $incoming);

        $changed = array_keys(array_filter($incoming, fn ($value, $key) => ($before[$key] ?? null) !== $value, ARRAY_FILTER_USE_BOTH));

        $this->recompute($now);
        $this->announce($changed, $actorId);
    }

    public function changeAvatar(?string $path, DateTimeImmutable $now, ?int $actorId = null): void
    {
        $this->attributes['avatar_path'] = $path;
        $this->recompute($now);
        $this->announce(['avatar'], $actorId);
    }

    public function repairSlug(string $slug): void
    {
        $this->slug = $slug;
    }

    public function assignId(int $id): void
    {
        $this->id = $id;
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function slug(): string
    {
        return $this->slug;
    }

    public function hasSlug(): bool
    {
        return $this->slug !== '';
    }

    public function displayName(): ?string
    {
        return $this->attributes['display_name'] ?? null;
    }

    public function avatarPath(): ?string
    {
        $path = $this->attributes['avatar_path'] ?? null;

        return $path === '' ? null : $path;
    }

    public function completeness(): int
    {
        return $this->completeness;
    }

    public function completedAt(): ?DateTimeImmutable
    {
        return $this->completedAt;
    }

    /** @return array<string, mixed> */
    public function attributes(): array
    {
        return $this->attributes;
    }

    public function toMatchProfile(): MatchProfile
    {
        return MatchProfile::fromArray($this->attributes);
    }

    /** Recompute and keep completeness and completed_at in step with the content. */
    public function recompute(DateTimeImmutable $now): void
    {
        $this->completeness = ProfileCompleteness::score($this->attributes);
        $this->completedAt = $this->completeness >= ProfileCompleteness::COMPLETE_THRESHOLD
            ? ($this->completedAt ?? $now)
            : null;
    }

    /** @param  list<string>  $changedFields */
    private function announce(array $changedFields, ?int $actorId): void
    {
        if ($changedFields === []) {
            return;
        }

        $this->recordThat(fn () => new ProfileUpdated(
            profileId: (int) $this->id,
            userId: $this->userId,
            slug: $this->slug,
            changedFields: $changedFields,
            completeness: $this->completeness,
            actorId: $actorId ?? $this->userId,
        ));
    }
}
