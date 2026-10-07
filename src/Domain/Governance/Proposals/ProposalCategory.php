<?php

declare(strict_types=1);

namespace Domain\Governance\Proposals;

enum ProposalCategory: string
{
    case Policy = 'policy';
    case Statute = 'statute';
    case Advocacy = 'advocacy';
    case Service = 'service';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
