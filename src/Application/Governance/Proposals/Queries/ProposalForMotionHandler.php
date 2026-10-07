<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Queries;

use Infrastructure\Governance\Proposals\Models\ProposalRecord;

final class ProposalForMotionHandler
{
    /** @return array{id: int, title: string}|null */
    public function __invoke(ProposalForMotion $query): ?array
    {
        $row = ProposalRecord::query()->where('motion_id', $query->motionId)->orderBy('id')->first(['id', 'title']);

        return $row === null ? null : ['id' => (int) $row->id, 'title' => (string) $row->title];
    }
}
