<?php

declare(strict_types=1);

namespace Application\Verification\Queries;

final readonly class MemberSubmissionView
{
    public const HUB = 'hub';

    public const STATUS = 'status';

    public const FLOW = 'flow';

    /** @param  array<string, mixed>  $data  view data (empty for HUB) */
    public function __construct(public string $mode, public array $data = []) {}
}
