<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

use Application\Investment\Support\InvestmentAccess;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Companies\CompanyDocumentVault;
use Infrastructure\Investment\Models\InvestmentDocument;

final class UploadOpportunityDocumentHandler
{
    public function __construct(
        private readonly InvestmentAccess $access,
        private readonly CompanyDocumentVault $vault,
    ) {}

    public function __invoke(UploadOpportunityDocument $command): int
    {
        if (! array_key_exists($command->kind, InvestmentDocument::KINDS)) {
            throw RuleViolation::invalid('Choose a document type.', 'kind');
        }

        $opportunity = $this->access->manage($command->opportunityId, $command->actorId);

        if (! $opportunity->statusEnum()->isEditable()) {
            throw RuleViolation::conflict('A closed round cannot be changed.', 'status');
        }

        $stored = $this->vault->store($opportunity->company_id, $command->localPath);

        $document = InvestmentDocument::query()->create([
            'opportunity_id' => $opportunity->id,
            'kind' => $command->kind,
            'path' => $stored['path'],
            'original_name' => mb_substr($command->originalName, 0, 200),
            'mime' => $stored['mime'],
            'size' => $stored['size'],
            'staff_visible' => $command->staffVisible,
            'uploaded_by' => $command->actorId,
        ]);

        $this->access->log($opportunity->id, $command->actorId, 'document.uploaded', 'document', $document->id);

        return $document->id;
    }
}
