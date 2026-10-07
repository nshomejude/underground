<?php

declare(strict_types=1);

namespace Application\Companies\Commands;

use Application\Companies\Support\CompanyAccess;
use Domain\Companies\Events\CompanyUpdated;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Infrastructure\Companies\CompanyDocumentVault;
use Infrastructure\Companies\Models\CompanyDocument;
use Shared\Outbox\Outbox;

final class RemoveCompanyDocumentHandler
{
    public function __construct(
        private readonly CompanyAccess $access,
        private readonly CompanyDocumentVault $vault,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(RemoveCompanyDocument $command): void
    {
        $company = $this->access->manage($command->companyId, $command->actorId);

        $document = CompanyDocument::query()->where('company_id', $company->id)->whereKey($command->documentId)->lockForUpdate()->first()
            ?? throw RuleViolation::notFound('Document not found.');

        if ($document->status === 'accepted' && ! $this->access->isAdmin($command->actorId)) {
            throw RuleViolation::conflict('An accepted document is part of the record; ask the federation to remove it.');
        }

        $path = (string) $document->path;
        $document->delete();
        $this->outbox->record(new CompanyUpdated($company->id, $company->ownerId(), 'document', $command->actorId));

        DB::afterCommit(fn () => $this->vault->delete($path));
    }
}
