<?php

declare(strict_types=1);

namespace Infrastructure\Companies\Http\Web;

use Infrastructure\Companies\CompanyDocumentVault;
use Infrastructure\Companies\Models\CompanyDocument;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Streams a private company document as an attachment (never a public URL). Callers authorise first. */
trait ServesCompanyDocuments
{
    protected function streamDocument(int $companyId, int $documentId): StreamedResponse
    {
        $document = CompanyDocument::query()->where('company_id', $companyId)->whereKey($documentId)->first();
        $vault = app(CompanyDocumentVault::class);

        if ($document === null || ! $vault->exists((string) $document->path)) {
            throw new NotFoundHttpException;
        }

        return $vault->disk()->download((string) $document->path, (string) $document->original_name, [
            'Content-Type' => (string) $document->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
