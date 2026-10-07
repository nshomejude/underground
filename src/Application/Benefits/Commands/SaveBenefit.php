<?php

declare(strict_types=1);

namespace Application\Benefits\Commands;

/**
 * Staff create (benefitId null) or edit a benefit. $attributes are validated input:
 * partner_id, title, slug, category, summary, description, terms, kind, value, currency,
 * min_tier_rank, requires_good_standing, per_member_limit, total_limit, starts_at, ends_at.
 * New benefits start as drafts. Returns the benefit id.
 */
final readonly class SaveBenefit
{
    /** @param array<string, mixed> $attributes */
    public function __construct(public ?int $benefitId, public int $actorId, public array $attributes) {}
}
