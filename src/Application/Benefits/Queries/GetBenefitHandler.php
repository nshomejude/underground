<?php

declare(strict_types=1);

namespace Application\Benefits\Queries;

use Application\Benefits\Support\BenefitPresenter;
use Application\Benefits\Support\MemberEligibility;
use Domain\Shared\Exceptions\RuleViolation;

final class GetBenefitHandler
{
    public function __construct(private readonly MemberEligibility $eligibility) {}

    /** @return array<string, mixed> */
    public function __invoke(GetBenefit $query): array
    {
        $benefit = OpenBenefits::query()
            ->where(ctype_digit($query->idOrSlug) ? 'id' : 'slug', $query->idOrSlug)
            ->first() ?? throw RuleViolation::notFound('Benefit not found.');

        return BenefitPresenter::benefit($benefit, $this->eligibility->for($query->memberId, [$benefit])[$benefit->id]);
    }
}
