<?php

declare(strict_types=1);

namespace Application\Plans\Queries;

use App\Models\MembershipPlan;
use App\Models\PlanChangeRequest;
use Illuminate\Support\Collection;

/** The plan comparison as one viewer sees it. */
final readonly class PlanComparison
{
    /**
     * @param  Collection<int, MembershipPlan>  $plans
     * @param  list<array{0: string, 1: array<int, string|bool>}>  $matrix
     */
    public function __construct(
        public Collection $plans,
        public int $rank,
        public bool $isMember,
        public bool $canRequest,
        public ?MembershipPlan $current,
        public ?PlanChangeRequest $pending,
        public array $matrix,
    ) {}
}
