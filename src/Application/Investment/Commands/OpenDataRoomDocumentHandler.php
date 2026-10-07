<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

use Application\Investment\Support\InvestmentAccess;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Investment\Models\InvestmentDocument;
use Infrastructure\Investment\Models\InvestmentOpportunity;

final class OpenDataRoomDocumentHandler
{
    public function __construct(private readonly InvestmentAccess $access) {}

    /** @return array{path: string, name: string, mime: string} */
    public function __invoke(OpenDataRoomDocument $command): array
    {
        $document = InvestmentDocument::query()->find($command->documentId) ?? throw RuleViolation::notFound('Document not found.');
        $opportunity = InvestmentOpportunity::query()->findOrFail($document->opportunity_id);

        if (! $this->access->canOpenDocument($opportunity, $document, $command->viewerId)) {
            throw RuleViolation::notFound('Document not found.');
        }

        $this->access->log($opportunity->id, $command->viewerId, 'document.downloaded', 'document', $document->id);

        return ['path' => $document->path, 'name' => $document->original_name, 'mime' => $document->mime];
    }
}
