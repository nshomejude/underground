<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Eloquent\Network;

use App\Models\MemberProfile as Record;
use DateTimeImmutable;
use Domain\Network\Profile\MemberProfile;
use Domain\Network\Repositories\ProfileRepository;

final class EloquentProfileRepository implements ProfileRepository
{
    public function findByUserId(int $userId): ?MemberProfile
    {
        $record = Record::query()->where('user_id', $userId)->first();

        return $record === null ? null : $this->toDomain($record);
    }

    public function userIdForSlug(string $slug): ?int
    {
        $id = Record::query()->where('slug', $slug)->value('user_id');

        return $id === null ? null : (int) $id;
    }

    public function slugExists(string $slug): bool
    {
        return Record::query()->where('slug', $slug)->exists();
    }

    public function save(MemberProfile $profile): void
    {
        $attributes = array_intersect_key($profile->attributes(), array_flip([...MemberProfile::EDITABLE, 'avatar_path']));
        $attributes['slug'] = $profile->hasSlug() ? $profile->slug() : null;
        $attributes['completeness'] = $profile->completeness();
        $attributes['completed_at'] = $profile->completedAt();

        if ($profile->id() === null) {
            $record = new Record;
            $record->forceFill(['user_id' => $profile->userId] + $attributes)->save();
            $profile->assignId((int) $record->id);

            return;
        }

        Record::query()->whereKey($profile->id())->firstOrFail()->forceFill($attributes)->save();
    }

    private function toDomain(Record $record): MemberProfile
    {
        return new MemberProfile(
            id: (int) $record->id,
            userId: (int) $record->user_id,
            slug: (string) $record->slug,
            attributes: $record->only([...MemberProfile::EDITABLE, 'avatar_path']),
            completeness: (int) $record->completeness,
            completedAt: $record->completed_at === null ? null : DateTimeImmutable::createFromInterface($record->completed_at),
        );
    }
}
