<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Eloquent\Network;

use App\Models\Connection as Record;
use DateTimeImmutable;
use Domain\Network\Connections\Connection;
use Domain\Network\Repositories\ConnectionRepository;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class EloquentConnectionRepository implements ConnectionRepository
{
    public function find(int $id): ?Connection
    {
        $record = Record::query()->find($id);

        return $record === null ? null : $this->toDomain($record);
    }

    public function between(int $a, int $b): ?Connection
    {
        $record = Record::query()->between($a, $b)->first();

        return $record === null ? null : $this->toDomain($record);
    }

    public function pendingOutgoingCount(int $userId): int
    {
        return Record::query()->where('requester_id', $userId)->where('status', 'pending')->count();
    }

    public function save(Connection $connection): void
    {
        $attributes = [
            'requester_id' => $connection->requesterId(),
            'addressee_id' => $connection->addresseeId(),
            'kind' => $connection->kind(),
            'status' => $connection->status(),
            'blocked_by' => $connection->blockedBy(),
            'message' => $connection->message(),
            'topic' => $connection->topic(),
            'shared_sectors' => $connection->sharedSectors(),
            'match_score' => $connection->matchScore(),
            'responded_at' => $connection->respondedAt(),
        ];

        if ($connection->id() === null) {
            try {
                // Savepoint: on PostgreSQL a failed insert would otherwise abort the outer transaction.
                $record = DB::transaction(fn () => Record::query()->create($attributes));
            } catch (UniqueConstraintViolationException) {
                throw RuleViolation::conflict('There is already a connection between you two.');
            }

            $connection->assignId((int) $record->id);

            return;
        }

        Record::query()->whereKey($connection->id())->firstOrFail()->update($attributes);
    }

    public function delete(Connection $connection): void
    {
        if ($connection->id() !== null) {
            Record::query()->whereKey($connection->id())->delete();
        }
    }

    private function toDomain(Record $record): Connection
    {
        return new Connection(
            id: (int) $record->id,
            requesterId: (int) $record->requester_id,
            addresseeId: (int) $record->addressee_id,
            kind: (string) $record->kind,
            status: (string) $record->status,
            blockedBy: $record->blocked_by === null ? null : (int) $record->blocked_by,
            message: $record->message,
            topic: $record->topic,
            sharedSectors: $record->shared_sectors,
            matchScore: $record->match_score === null ? null : (int) $record->match_score,
            respondedAt: $record->responded_at === null ? null : DateTimeImmutable::createFromInterface($record->responded_at),
        );
    }
}
