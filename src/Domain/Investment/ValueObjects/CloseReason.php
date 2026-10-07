<?php

declare(strict_types=1);

namespace Domain\Investment\ValueObjects;

enum CloseReason: string
{
    case Funded = 'funded';
    case Withdrawn = 'withdrawn';
}
