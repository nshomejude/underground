<?php

declare(strict_types=1);

namespace Application\Verification\Queries;

use Domain\Verification\Repositories\SubmissionRepository;
use Illuminate\Support\Collection;

final class ListVerificationReviewQueueHandler
{
    public function __construct(private readonly SubmissionRepository $repository) {}

    public function __invoke(ListVerificationReviewQueue $query): Collection
    {
        $rows = $this->repository->queue($query->type, $query->status, trim($query->search));

        return $query->oldestFirst ? $rows->sortBy('at')->values() : $rows->sortByDesc('at')->values();
    }
}
