<?php

declare(strict_types=1);

namespace Application\ApiProduct\Queries;

use App\Models\User;
use Shared\Api\ScopePolicy;

final class ListApiKeysHandler
{
    public function __construct(private readonly ScopePolicy $scopes) {}

    /** @return array<string, mixed> */
    public function __invoke(ListApiKeys $query): array
    {
        $user = User::query()->findOrFail($query->userId);
        $catalogue = (array) config('api.scopes', []);
        $allowed = $this->scopes->allowedFor($user);

        $keys = $user->tokens()->latest('id')->get()->map(fn ($t) => [
            'id' => $t->id,
            'name' => $t->name,
            'abilities' => (array) $t->abilities,
            'last_used_at' => $t->last_used_at,
            'created_at' => $t->created_at,
            'expires_at' => $t->expires_at,
        ])->all();

        return [
            'keys' => $keys,
            'scopes' => array_intersect_key($catalogue, array_flip($allowed)),
            'limit' => (int) config('api.max_keys_per_member', 10),
        ];
    }
}
