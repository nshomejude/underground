<?php

declare(strict_types=1);

namespace Shared\Certificates;

/** The outcome of CertificateIssuer::issue(): where the PDF lives and how to prove it was not altered. */
final readonly class IssuedCertificate
{
    public function __construct(
        /** Unguessable token encoded in the QR code (/verify/{token}). */
        public string $verifyToken,
        /** Path of the PDF on the certificates disk. */
        public string $path,
        /** SHA-256 (hex) of the exact PDF bytes stored. */
        public string $sha256,
        /** HMAC-SHA256 (hex) of $sha256 with certificates.signing_key, or null when no key is configured. */
        public ?string $signature,
        public int $bytes,
    ) {}
}
