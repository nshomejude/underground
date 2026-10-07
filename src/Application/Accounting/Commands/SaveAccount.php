<?php

declare(strict_types=1);

namespace Application\Accounting\Commands;

/** Adds an account to the active chart, or renames / (de)activates one. Returns its id. */
final readonly class SaveAccount
{
    public function __construct(public int $actorId, public string $code, public string $name, public bool $active = true) {}
}
