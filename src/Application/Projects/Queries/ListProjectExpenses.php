<?php

declare(strict_types=1);

namespace Application\Projects\Queries;

/** Recorded (approved) expenses, newest first: how the money was spent. */
final readonly class ListProjectExpenses
{
    public function __construct(public string $project, public ?string $cursor = null, public ?int $limit = null) {}
}
