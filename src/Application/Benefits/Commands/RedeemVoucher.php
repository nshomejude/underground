<?php

declare(strict_types=1);

namespace Application\Benefits\Commands;

/** A partner operator (for their own benefits) or a staff admin redeems a voucher by code. Returns the voucher id. */
final readonly class RedeemVoucher
{
    public function __construct(public string $code, public int $actorId, public ?string $note = null) {}
}
