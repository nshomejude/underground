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

        $data = $this->data($request, $application, $certificate);
        // Fingerprint of everything printed (art and signatures included) — a change re-issues the PDF.
        $dataHash = $issuer->contentHash(array_map(static fn (mixed $v): mixed => is_string($v) && strlen($v) > 512 ? hash('sha256', $v) : $v, $data));
        $stored = $certificate->pdf_path !== null && $certificate->pdf_data_hash === $dataHash
            && $issuer->isIntact((string) $certificate->pdf_path, (string) $certificate->pdf_sha256, $certificate->pdf_signature)
            ? $issuer->read((string) $certificate->pdf_path) : null;

        if ($stored === null) {
            $stored = $issuer->render('certificates.membership', $data, (string) $certificate->verify_token);
            $path = 'certificates/membership/'.$certificate->id.'/'.substr($dataHash, 0, 16).'.pdf';
            $issuer->disk()->put($path, $stored);
            $sha = hash('sha256', $stored);
            $certificate->forceFill([
                'pdf_path' => $path,
                'pdf_sha256' => $sha,
                'pdf_signature' => $issuer->sign($sha),
                'pdf_data_hash' => $dataHash,
                'pdf_issued_at' => now(),
            ])->save();
        }

        return response($stored, 200, self::privateHeaders() + [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="certificat-'.$certificate->serial.'.pdf"',
            'X-Content-SHA256' => (string) $certificate->pdf_sha256,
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
        $tier = $this->tiers->bySlug($application->tier->value);

        return $this->sheet->build($application, $certificate, (int) $request->user()->id, $tier?->name ?? 'Member', $tier?->certificateTitle());
    }

    /** @return array<string, string> */
    private static function privateHeaders(): array
    {
        return ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow'];
    }
}
