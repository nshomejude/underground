<?php

declare(strict_types=1);

namespace Application\Network\Queries;

use App\Models\MemberProfile;
use Illuminate\Support\Collection;

final readonly class MatchesPage
{
    /**
     * @param  Collection<int, array{profile: MemberProfile, score: int, reasons: list<string>, tier: ?string}>  $cards
     * @param  array<string, string>  $tierNames
     * @param  array<int, true>  $company
     * @param  array{profile: ?MemberProfile, verified: bool, listed: bool, hidden: bool}  $viewer
     */
    public function __construct(
        public Collection $cards,
        public array $tierNames,
        public array $company,
        public array $viewer,
    ) {}
}
