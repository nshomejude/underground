<?php

declare(strict_types=1);

namespace Tests\Feature\Network\Opportunities;

use App\Models\Connection;
use App\Models\User;
use Tests\Feature\Network\NetworkTestCase;

/** Helpers for the opportunities, deals and matchmaking analytics tests. */
abstract class OpportunitiesTestCase extends NetworkTestCase
{
    public const ALL_SCOPES = ['opportunities:read', 'opportunities:write', 'deals:read', 'deals:write', 'matches:write', 'directory:read'];

    /** @return array<string, string> */
    protected function key(User $user, array $scopes = self::ALL_SCOPES): array
    {
        return $this->keyFor($user, $scopes) + ['Accept' => 'application/json'];
    }

    /** @param  array<string, mixed>  $over */
    protected function postOpportunity(User $owner, array $over = []): int
    {
        return (int) $this->postJson('/api/v1/opportunities', $over + [
            'type' => 'buy',
            'title' => 'Solar panels for rural clinics',
            'description' => 'We are sourcing 2,000 solar panels for clinics in the Centre region.',
            'sectors' => ['energy-natural-resources'],
            'wanted_roles' => ['producer'],
            'region' => 'Cameroon',
            'value_min_minor' => 1_000_000,
            'value_max_minor' => 5_000_000,
            'currency' => 'XAF',
        ], $this->key($owner))->assertCreated()->json('data.id');
    }

    protected function connect(User $a, User $b, string $status = 'accepted', ?int $score = null): Connection
    {
        return Connection::query()->create([
            'requester_id' => $a->id,
            'addressee_id' => $b->id,
            'status' => $status,
            'match_score' => $score,
            'responded_at' => $status === 'pending' ? null : now(),
            'blocked_by' => $status === 'blocked' ? $a->id : null,
        ]);
    }
}
