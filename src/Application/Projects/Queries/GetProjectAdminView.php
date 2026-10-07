<?php

declare(strict_types=1);

namespace Application\Projects\Queries;

/** Admin management view: includes drafts, pending expenses, all named beneficiaries and history. */
final readonly class GetProjectAdminView
{
    public function __construct(public int $actorId, public string $slug) {}
}
