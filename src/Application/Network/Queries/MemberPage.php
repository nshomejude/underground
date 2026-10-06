<?php

declare(strict_types=1);

namespace Application\Network\Queries;

use App\Models\Connection;
use App\Models\Conversation;
use App\Models\MemberProfile;
use Illuminate\Support\Collection;

final readonly class MemberPage
{
    /**
     * @param  array{state: string, connection: ?Connection}  $relation
     * @param  array<string, string>  $tierNames
     * @param  array{score: ?int, reasons: list<string>}  $match
     * @param  list<string>  $shared
     * @param  Collection<int, MemberProfile>  $connections  the visible strip (at most 12, mutual first)
     * @param  list<int>  $mutualIds  mutual connections within the strip
     */
    public function __construct(
        public MemberProfile $profile,
        public bool $isSelf,
        public array $relation,
        public ?Conversation $conversation,
        public ?string $tier,
        public array $tierNames,
        public bool $companyVerified,
        public array $match,
        public array $shared,
        public Collection $connections,
        public array $mutualIds,
        public bool $canConnect,
        public int $connectionCount,
        public int $mutualCount,
    ) {}
}
