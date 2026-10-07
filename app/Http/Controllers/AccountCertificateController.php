<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\MembershipCertificate;
use App\Services\Certificates\MembershipCertificateSheet;
use App\Services\CertificateService;
use Application\Membership\Queries\FindMembershipApplicationByEmail;
use Application\Membership\Queries\ListMembershipTiers;
use Domain\Membership\Entities\MembershipApplication;
use Domain\Membership\ValueObjects\MembershipApplicationStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Shared\Certificates\CertificateIssuer;

/**
 * The member's print-ready certificate of membership (A4 portrait, bilingual FR/EN), as an
 * HTML preview and as a dompdf PDF rendered through the shared CertificateIssuer. Looked up
 * only from the signed-in user's own email, so one member can never see another's.
 * Available only for an approved application whose certificate is not revoked.
 */
final class AccountCertificateController extends Controller
{
    public function __construct(
        private readonly FindMembershipApplicationByEmail $findApplication,
        private readonly ListMembershipTiers $tiers,
        private readonly CertificateService $certificates,
        private readonly MembershipCertificateSheet $sheet,
    ) {}

    public function show(Request $request): Response
    {
        [$application, $certificate] = $this->resolve($request);

        return response()->view('account.certificate', $this->data($request, $application, $certificate) + [
            'certificate' => $certificate,
            'verifyUrl' => $certificate->verificationUrl(),
        ])->withHeaders(self::privateHeaders());
    }

    public function pdf(Request $request, CertificateIssuer $issuer): Response
    {
        [$application, $certificate] = $this->resolve($request);

        $bytes = $issuer->render('certificates.membership', $this->data($request, $application, $certificate), (string) $certificate->verify_token);

        return response($bytes, 200, self::privateHeaders() + [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="certificat-'.$certificate->serial.'.pdf"',
            'X-Content-SHA256' => hash('sha256', $bytes),
        ]);
    }

    /** @return array{0: MembershipApplication, 1: MembershipCertificate} */
    private function resolve(Request $request): array
    {
        $application = ($this->findApplication)($request->user()->email);

        abort_if($application === null || $application->status() !== MembershipApplicationStatus::Approved, 404);

        $certificate = $this->certificates->ensureFor($application);

        abort_if($certificate === null || $certificate->status() === 'revoked', 404);

        return [$application, $certificate];
    }

    /** @return array<string, mixed> */
    private function data(Request $request, MembershipApplication $application, MembershipCertificate $certificate): array
    {
        $tierName = $this->tiers->bySlug($application->tier->value)?->name ?? 'Member';

        return $this->sheet->build($application, $certificate, (int) $request->user()->id, $tierName);
    }

    /** @return array<string, string> */
    private static function privateHeaders(): array
    {
        return ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow'];
    }
}
