<?php

declare(strict_types=1);

namespace Domain\Benefits;

enum VoucherStatus: string
{
    case Issued = 'issued';
    case Redeemed = 'redeemed';
    case Cancelled = 'cancelled';
}
