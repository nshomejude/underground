<?php

declare(strict_types=1);

namespace Application\Fees\Queries;

use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Persistence\Eloquent\Fees\PrintRequestRecord;

final class GetMyPrintRequestHandler
{
    public function __invoke(GetMyPrintRequest $query): PrintRequestRecord
    {
        return PrintRequestRecord::query()->where('user_id', $query->userId)->find($query->requestId)
            ?? throw RuleViolation::notFound('Print request not found.');
    }
}
