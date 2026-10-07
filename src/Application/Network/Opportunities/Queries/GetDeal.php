<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Queries;

/** One deal (with its stage history) for one of its two parties. */
final readonly class GetDeal
{
    public function __construct(public int $viewerId, public int $dealId) {}
}
