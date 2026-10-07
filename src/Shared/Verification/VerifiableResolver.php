<?php

declare(strict_types=1);

namespace Shared\Verification;

/**
 * One kind of publicly verifiable document (membership certificate, petition certificate, benefit voucher).
 * Implementations are tagged "verify.resolvers"; /verify/{token} asks each in turn.
 */
interface VerifiableResolver
{
    public const TAG = 'verify.resolvers';

    public function resolve(string $token): ?VerifiedDocument;
}
