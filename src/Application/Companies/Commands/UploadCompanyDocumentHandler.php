<?php

declare(strict_types=1);

namespace Application\Companies\Commands;

use Application\Companies\Support\CompanyAccess;
use Domain\Companies\Events\CompanyUpdated;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Infrastructure\Companies\CompanyDocumentVault;
use Infrastructure\Companies\Models\CompanyDocument;
use Shared\Outbox\Outbox;
use Throwable;

final class UploadCompanyDocumentHandler
{
    public const MAX_DOCUMENTS = 100;

    public function __construct(
        private readonly CompanyAccess $access,
        private readonly CompanyDocumentVault $vault,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(UploadCompanyDocument $command): int
    {
        $company = $this->access->manage($command->companyId, $command->actorId);

        if (! array_key_exists($command->type, (array) config('companies.document_types'))) {
            throw RuleViolation::invalid('Choose one of the listed document types.', 'type');
        }

        $issued = $this->date($command->issuedAt, 'issued_at');
        $expires = $this->date($command->expiresAt, 'expires_at');
        if ($issued !== null && $expires !== null && $expires->lt($issued)) {
            throw RuleViolation::invalid('The expiry date must be after the issue date.', 'expires_at');
        }

        if (CompanyDocument::query()->where('company_id', $company->id)->count() >= self::MAX_DOCUMENTS) {
            throw RuleViolation::conflict('This company has reached its document limit; remove old documents first.');
        }

        $stored = $this->vault->store($company->id, $command->localPath);

        try {
            $document = CompanyDocument::query()->create([
                'company_id' => $company->id,
                'type' => $command->type,
                'path' => $stored['path'],
                'original_name' => Str::limit(preg_replace('/[^\w .()-]+/u', '', $command->originalName) ?: 'document', 120, ''),
                'mime' => $stored['mime'],
                'size' => $stored['size'],
                'issued_at' => $issued,
                'expires_at' => $expires,
                'status' => 'pending',
                'uploaded_by' => $command->actorId,
            ]);

            $this->outbox->record(new CompanyUpdated($company->id, $company->ownerId(), 'document', $command->actorId));
        } catch (Throwable $e) {
            $this->vault->delete($stored['path']);

            throw $e;
        }

        return $document->id;
    }

    private function date(?string $value, string $field): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::createFromFormat('!Y-m-d', $value) ?: throw RuleViolation::invalid('Use the YYYY-MM-DD format.', $field);
        } catch (\InvalidArgumentException) {
            throw RuleViolation::invalid('Use the YYYY-MM-DD format.', $field);
        }
    }
}
