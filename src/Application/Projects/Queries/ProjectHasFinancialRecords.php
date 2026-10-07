<?php

declare(strict_types=1);

namespace Application\Projects\Queries;

/**
 * PUBLIC QUERY for the Content admin: whether a project (by slug) holds contributions or expenses.
 * Such a project is part of the financial record and cannot be deleted. Handler returns bool.
 */
final readonly class ProjectHasFinancialRecords
{
    public function __construct(public string $slug) {}
}
