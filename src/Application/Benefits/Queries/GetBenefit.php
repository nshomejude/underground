<?php

declare(strict_types=1);

namespace Application\Benefits\Queries;

/** One open benefit (by id or slug) with the member's eligibility. 404 when not visible. */
final readonly class GetBenefit
{
    public function __construct(public int $memberId, public string $idOrSlug) {}
}
