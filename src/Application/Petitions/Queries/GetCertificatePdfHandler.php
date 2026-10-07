<?php

declare(strict_types=1);

namespace Application\Petitions\Queries;

use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Petitions\Models\PetitionCertificateModel;
use Shared\Bus\QueryBus;
use Shared\Certificates\CertificateIssuer;

final class GetCertificatePdfHandler
{
    public function __construct(
        private readonly QueryBus $queries,
        private readonly CertificateIssuer $issuer,
    ) {}

    /** @return array{filename: string, bytes: string, sha256: string} */
    public function __invoke(GetCertificatePdf $query): array
    {
        /** @var PetitionView $view */
        $view = $this->queries->ask(new GetPetition($query->petitionKey, $query->viewerId, $query->admin));

        if ($query->kind === GetCertificatePdf::PARTICIPATION) {
            $certificate = $view->mySignature === null ? null
                : PetitionCertificateModel::query()->where('signature_id', $view->mySignature->id)->first();
        } else {
            $certificate = $view->canDownloadRecord ? $view->recordCertificate : null;
        }

        if ($certificate === null || $certificate->revoked_at !== null || $certificate->pdf_path === null) {
            throw RuleViolation::notFound('Certificate not found.');
        }

        $bytes = $this->issuer->read($certificate->pdf_path);

        if ($bytes === null || ! $this->issuer->isIntact($certificate->pdf_path, (string) $certificate->pdf_sha256, $certificate->signature)) {
            throw RuleViolation::conflict('The stored certificate failed its integrity check. Contact the federation.');
        }

        return [
            'filename' => $certificate->serial.'.pdf',
            'bytes' => $bytes,
            'sha256' => (string) $certificate->pdf_sha256,
        ];
    }
}
