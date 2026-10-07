<?php

declare(strict_types=1);

namespace Domain\Governance\Repositories;

use Domain\Governance\ValueObjects\MotionSnapshot;

/** Persistence port for motions, their ballots and their audit trail. */
interface MotionRepository
{
    /** @param bool $forUpdate lock the row for the surrounding transaction (ballots serialise per motion) */
    public function snapshot(int $motionId, bool $forUpdate = false): ?MotionSnapshot;

    /** @param array<string, mixed> $attributes */
    public function insert(array $attributes): int;

    /** @param array<string, mixed> $attributes */
    public function update(int $motionId, array $attributes): void;

    /** Append-only audit entry. @param array<string, mixed>|null $data */
    public function log(int $motionId, string $event, ?int $userId = null, ?array $data = null): void;

    /**
     * Ballots without member ids, aggregated per choice (summed weight and
     * number of voters): all the tally needs.
     *
     * @return list<array{choice: string, weight: int, voters: int}>
     */
    public function ballots(int $motionId): array;

    /** @return array{id: int, choice: string}|null */
    public function findVote(int $motionId, int $userId, bool $forUpdate = false): ?array;

    /** One ballot per member per motion: returns null when the member already has one. */
    public function insertVote(int $motionId, int $userId, string $choice, int $weight, ?string $comment): ?int;

    public function updateVote(int $voteId, string $choice, int $weight, ?string $comment): void;

    public function countVotes(int $motionId): int;

    /** @return list<int> open motions past their closing time */
    public function dueToClose(): array;

    /** @return list<int> open, started, not yet announced */
    public function dueToAnnounceOpening(): array;

    /** @return list<int> open, started, closing within 24 hours, reminder not yet decided */
    public function dueForReminder(): array;

    /** @return list<int> decided motions whose outcome has not been announced */
    public function decidedNotAnnounced(): array;
}
