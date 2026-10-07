<?php

declare(strict_types=1);

namespace Infrastructure\Fees;

use App\Models\MembershipCertificate;
use App\Models\User;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Shared\Certificates\CertificateIssuer;

/**
 * Generates a printable CR80 (85.6 x 54 mm) membership card PDF through the shared
 * CertificateIssuer. The QR code points at /verify with the member's certificate token,
 * so a scanned card resolves to the live membership status.
 */
final class MembershipCardIssuer
{
    public function __construct(private readonly CertificateIssuer $issuer) {}

    /** @return string the private-disk path of the card PDF */
    public function issueFor(int $userId, int $requestId): string
    {
        return $this->issuer->issue('fees.membership-card', $this->data($userId), 'cards/'.$userId, $this->tokenFor($userId))->path;
    }

    /** @return array<string, string> */
    public function data(int $userId): array
    {
        $user = User::query()->find($userId) ?? throw RuleViolation::notFound('Member not found.');
        $application = $this->application($user);
        $certificate = MembershipCertificate::query()->where('application_reference', $application->reference)->whereNull('revoked_at')->latest('issued_at')->first();

        return [
            'name' => (string) ($application->applicant_name ?: $user->name),
            'company' => (string) ($application->organisation ?? ''),
            'memberNumber' => (string) ($application->member_id ?? ''),
            'tier' => (string) $application->tier_name,
            'validThrough' => $certificate?->valid_through?->format('d/m/Y') ?? now()->endOfYear()->format('d/m/Y'),
        ];
    }

    private function tokenFor(int $userId): string
    {
        $user = User::query()->find($userId);
        $reference = $user === null ? null : $this->application($user)->reference;
        $token = MembershipCertificate::query()->where('application_reference', $reference)->whereNull('revoked_at')->latest('issued_at')->value('verify_token');

        return is_string($token) && CertificateIssuer::looksLikeToken($token) ? $token : $this->issuer->newToken();
    }

    private function application(User $user): object
    {
        return DB::table('membership_applications as a')
            ->join('membership_tiers as t', 't.id', '=', 'a.tier_id')
            ->whereRaw('lower(a.email) = ?', [mb_strtolower((string) $user->email)])
            ->where('a.status', 'approved')
            ->orderByDesc('a.id')
            ->first(['a.reference', 'a.applicant_name', 'a.organisation', 'a.member_id', 't.name as tier_name'])
            ?? throw RuleViolation::notFound('Approved membership not found.');
    }
}
