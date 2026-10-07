<?php

declare(strict_types=1);

namespace Domain\Dues;

/** FECAPME-DUES-YYYY-NNNNN, gapless per year (the sequence comes from a locked counter row). */
final class InvoiceNumber
{
    public static function format(int $year, int $sequence): string
    {
        return sprintf('FECAPME-DUES-%04d-%05d', $year, $sequence);
    }
}
