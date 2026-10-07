<?php

declare(strict_types=1);

namespace Application\RevenueSharing\Services;

use Illuminate\Support\Facades\DB;
use Shared\Bus\Actor;

/** History row for every revenue-share admin mutation (the matching outbox event is recorded by the handler). */
final class RevenueShareAudit
{
    /** @param array<string, mixed> $data */
    public function record(string $action, string $subjectType, string|int $subjectId, array $data = [], ?int $actorId = null): void
    {
        $actor = $actorId ?? (Actor::id() === null ? null : (int) Actor::id());

        DB::table('revenue_share_audit')->insert([
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => (string) $subjectId,
            'actor_id' => $actor,
            'data' => json_encode($data, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}
