<?php

declare(strict_types=1);

namespace Application\Network\Queries;

use App\Models\MemberProfile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

final readonly class DirectoryPage
{
    /**
     * @param  Collection<int, array{profile: MemberProfile, score: ?int, reasons: list<string>, tier: ?string}>  $cards
     * @param  Collection<int, array{profile: MemberProfile, score: int, reasons: list<string>, tier: ?string}>  $top
     * @param  array<string, string>  $tierNames
     * @param  array<int, true>  $company
     * @param  list<string>  $countries
     * @param  array{profile: ?MemberProfile, verified: bool, listed: bool, hidden: bool}  $viewer
     */
    public function __construct(
        public Collection $cards,
        public LengthAwarePaginator $paginator,
        public Collection $top,
        public array $tierNames,
        public array $company,
        public array $countries,
        public array $viewer,
    ) {}
}
