<?php

declare(strict_types=1);

namespace Application\Benefits\Queries;

use Application\Benefits\Support\BenefitPresenter;
use Application\Benefits\Support\MemberEligibility;
use Infrastructure\Benefits\Models\Benefit;
use Shared\Api\CursorPaginator;

final class ListBenefitsHandler
{
    public function __construct(private readonly MemberEligibility $eligibility) {}

    /** @return array{data: list<array<string, mixed>>, meta: array<string, mixed>} */
    public function __invoke(ListBenefits $query): array
    {
        $builder = OpenBenefits::query()
            ->when($query->category, fn ($q, $c) => $q->where('category', $c))
            ->when($query->withinTier, fn ($q) => $q->where('min_tier_rank', '<=', $this->eligibility->rankOf($query->memberId)));

        $page = CursorPaginator::paginate($builder, $query->cursor, $query->limit);
        $verdicts = $this->eligibility->for($query->memberId, $page['data']);

        $page['data'] = array_map(
            static fn (Benefit $b): array => BenefitPresenter::benefit($b, $verdicts[$b->id]),
            $page['data'],
        );

        return $page;
    }
}
