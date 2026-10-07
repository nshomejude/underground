<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Commands;

/**
 * A member says whether a suggested match was useful. `subject` is a profile
 * slug for member matches or an opportunity id for opportunity matches.
 * Rating the same match again replaces the earlier rating. Returns the feedback id.
 */
final readonly class RateMatch
{
    public const REASONS = ['relevant_sector', 'right_role', 'right_location', 'wrong_sector', 'wrong_role', 'too_far', 'not_active', 'already_known'];

    /**
     * @param  'member'|'opportunity'  $subjectType
     * @param  list<string>  $reasons
     */
    public function __construct(
        public int $raterId,
        public string $subjectType,
        public string $subject,
        public bool $useful,
        public array $reasons = [],
    ) {}
}
