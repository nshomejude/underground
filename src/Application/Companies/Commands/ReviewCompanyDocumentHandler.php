<?php

declare(strict_types=1);

namespace Application\Companies\Commands;

use Application\Companies\Support\CompanyAccess;
use Domain\Companies\Events\CompanyUpdated;
use Domain\Companies\ValueObjects\DocumentStatus;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Companies\Models\CompanyDocument;
use Shared\Outbox\Outbox;

final class ReviewCompanyDocumentHandler
{
    public function __construct(
        private readonly CompanyAccess $access,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(ReviewCompanyDocument $command): void
    {
        $this->access->adminOnly($command->actorId);

        $document = CompanyDocument::query()->whereKey($command->documentId)->lockForUpdate()->first()
            ?? throw RuleViolation::notFound('Document not found.');

        DocumentStatus::from((string) $document->status)->assertReviewable();

        $note = $command->note === null ? null : trim($command->note);
        if (! $command->accept && ($note === null || $note === '')) {
            throw RuleViolation::invalid('Say why the document is rejected.', 'note');
        }

        $document->forceFill([
            'status' => $command->accept ? DocumentStatus::Accepted->value : DocumentStatus::Rejected->value,
            'review_note' => $note === '' ? null : mb_substr((string) $note, 0, 2000),
            'reviewed_by' => $command->actorId,
            'reviewed_at' => now(),
        ])->save();

        $company = $this->access->find((int) $document->company_id);
        $this->outbox->record(new CompanyUpdated($company->id, $company->ownerId(), 'document_review', $command->actorId));
    }
}
