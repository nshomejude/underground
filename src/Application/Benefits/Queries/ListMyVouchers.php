<?php

declare(strict_types=1);

namespace Application\Benefits\Queries;

/** The member's own vouchers, newest first. */
final readonly class ListMyVouchers
{
    public function __construct(public int $memberId, public ?string $cursor = null, public ?int $limit = null) {}
}
