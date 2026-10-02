<?php

declare(strict_types=1);

namespace Application\ApiProduct;

/** A secret shown to the member exactly once (API key or webhook signing secret). Only a hash/encrypted copy is stored. */
final readonly class IssuedSecret
{
    public function __construct(public int $id, public string $plainText) {}
}
