<?php

declare(strict_types=1);

namespace App\Services\Verification;

use App\Services\CertificateService;
use Application\Membership\Queries\ListMembershipTiers;
use Application\Membership\Queries\TrackMembershipApplication;
use Domain\Shared\Exceptions\DomainException;
use Shared\Verification\VerifiableResolver;
use Shared\Verification\VerifiedDocument;

/**
 * The membership certificate on the /verify/{token} chain. Shows the minimum needed to verify:
 * a display name (first name and last initial for individuals), tier, serial, status and dates,
 * never contact details or the member id.
 *
 * Facts keys starting with "_" are meta for the verify page ("_state", "_fingerprint", "_through").
 */
final class MembershipCertificateResolver implements VerifiableResolver
{
    public function __construct(
        private readonly CertificateService $certificates,
        private readonly TrackMembershipApplication $track,
        private readonly ListMembershipTiers $tiers,
    ) {}

    public function resolve(string $token): ?VerifiedDocument
    {
        $certificate = $this->certificates->findByToken($token);

        if ($certificate === null) {
            return null;
        }

        try {
            $application = ($this->track)($certificate->application_reference);
        } catch (DomainException) {
            return null;
        }

        if ($application === null) {
            return null;
        }

        $state = $certificate->status();
        $tier = $this->tiers->bySlug($application->tier->value);

        return new VerifiedDocument(
            kind: 'membership_certificate',
            title: $tier?->certificateTitle() ?? 'Membership certificate',
            valid: $state === 'valid',
            facts: [
                '_state' => $state,
                '_fingerprint' => substr(hash('sha256', $certificate->serial.'|'.$certificate->verify_token), 0, 12),
                'Holder' => self::displayName($application->name, $application->organisation),
                'Tier' => $tier?->name ?? 'Member',
                'Credential serial' => (string) $certificate->serial,
                'Status' => '',
                'Issued' => $certificate->issued_at->format('j M Y'),
                '_through' => $certificate->valid_through->format('j M Y'),
            ],
        );
    }

    /** Organisations show their name; individuals show first name and last initial. */
    public static function displayName(string $name, ?string $organisation): string
    {
        if ($organisation !== null) {
            return $organisation;
        }

        $parts = preg_split('/\s+/', trim($name)) ?: [];

        if (count($parts) < 2) {
            return $parts[0] ?? 'Member';
        }

        return $parts[0].' '.mb_strtoupper(mb_substr(end($parts), 0, 1)).'.';
    }
}
