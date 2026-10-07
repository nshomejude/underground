<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

use Application\Investment\Support\InvestmentAccess;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Investment\Models\InvestmentDocument;

final class SetDocumentStaffVisibilityHandler
{
    public function __construct(private readonly InvestmentAccess $access) {}

    public function __invoke(SetDocumentStaffVisibility $command): void
    {
        $document = InvestmentDocument::query()->find($command->documentId) ?? throw RuleViolation::notFound('Document not found.');
        $opportunity = $this->access->manage((int) $document->opportunity_id, $command->actorId);

        $document->forceFill(['staff_visible' => $command->staffVisible])->save();

        $this->access->log($opportunity->id, $command->actorId, $command->staffVisible ? 'document.staff_shared' : 'document.staff_unshared', 'document', $document->id);
    }
}
