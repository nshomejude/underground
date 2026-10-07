<?php

declare(strict_types=1);

namespace Application\Petitions\Commands;

/** An admin records that a successful petition was handed to its target authority. */
final readonly class DeliverPetition
{
    public function __construct(public int $petitionId, public int $adminId, public string $note) {}
}
