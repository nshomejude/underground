<?php

declare(strict_types=1);

namespace Domain\Petitions;

enum PetitionOutcome: string
{
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    public static function for(int $signatures, int $goal): self
    {
        return $signatures >= $goal ? self::Succeeded : self::Failed;
    }
}
