<?php

declare(strict_types=1);

namespace Infrastructure\Petitions;

use App\Services\Verification\MembershipCertificateResolver;
use Infrastructure\Petitions\Models\PetitionCertificateModel;
use Shared\Certificates\CertificateIssuer;
use Shared\Verification\VerifiableResolver;
use Shared\Verification\VerifiedDocument;

/** Petition record and participation certificates on the /verify/{token} chain. */
final class PetitionCertificateResolver implements VerifiableResolver
{
    public function resolve(string $token): ?VerifiedDocument
    {
        if (! CertificateIssuer::looksLikeToken($token)) {
            return null;
        }

        $certificate = PetitionCertificateModel::query()->with(['petition', 'signatureRow'])->where('verify_token', $token)->first();

        if ($certificate === null || $certificate->petition === null) {
            return null;
        }

        $petition = $certificate->petition;
        $revoked = $certificate->revoked_at !== null;
        $record = $certificate->kind === PetitionCertificateModel::RECORD;

        $facts = [
            '_state' => $revoked ? 'revoked' : 'valid',
            '_fingerprint' => substr($certificate->content_hash, 0, 12),
            'Petition' => $petition->title,
            'Addressed to' => $petition->target_authority,
        ];

        if (! $record && $certificate->signatureRow !== null) {
            $facts['Signatory'] = MembershipCertificateResolver::displayName($certificate->signatureRow->signer_name, null);
            $facts['Signed'] = $certificate->signatureRow->signed_at->format('j M Y');
        }

        $facts += [
            'Certificate serial' => (string) $certificate->serial,
            'Status' => '',
            'Signatures' => number_format($certificate->signatures_count).' (goal '.number_format($petition->signature_goal).')',
            'Issued' => $certificate->issued_at->format('j M Y'),
        ];

        if ($petition->delivered_at !== null) {
            $facts['Delivered'] = $petition->delivered_at->format('j M Y');
        }

        $facts['Content hash (SHA-256)'] = $certificate->content_hash;

        return new VerifiedDocument(
            kind: 'petition_certificate',
            title: $record ? 'Petition record certificate' : 'Petition participation certificate',
            valid: ! $revoked,
            facts: $facts,
        );
    }
}
