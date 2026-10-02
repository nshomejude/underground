<?php

declare(strict_types=1);

namespace Application\Governance\ViewModels;

use App\Models\Motion;
use Illuminate\Support\Collection;

/** The member's voting dashboard. */
final readonly class MemberMotionList
{
    /**
     * @param  Collection<int, Motion>  $open
     * @param  Collection<int, Motion>  $decided
     * @param  Collection<int, Motion>  $mine
     * @param  Collection<int, string>  $myVotes  choice by motion id (the member's own ballots only)
     */
    public function __construct(
        public Collection $open,
        public Collection $decided,
        public Collection $mine,
        public Collection $myVotes,
        public bool $canCreate,
    ) {}

    /** @return array<string, mixed> */
    public function toViewData(): array
    {
        return [
            'open' => $this->open,
            'decided' => $this->decided,
            'mine' => $this->mine,
            'myVotes' => $this->myVotes,
            'canCreate' => $this->canCreate,
        ];
    }
}
