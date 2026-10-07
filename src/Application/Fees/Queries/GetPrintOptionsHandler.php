<?php

declare(strict_types=1);

namespace Application\Fees\Queries;

use App\Models\User;
use App\Services\MemberAccess;
use Application\Fees\Support\FeeSchedule;
use Application\Fees\Support\PrintEligibility;
use Domain\Fees\PrintDocument;
use Domain\Shared\Exceptions\RuleViolation;

final class GetPrintOptionsHandler
{
    public function __construct(
        private readonly FeeSchedule $fees,
        private readonly PrintEligibility $eligibility,
        private readonly MemberAccess $access,
    ) {}

    /** @return array{documents: list<array<string, mixed>>, options: list<array<string, mixed>>, petitions: list<array{id: string, title: string}>, pickup: string} */
    public function __invoke(GetPrintOptions $query): array
    {
        $user = User::query()->find($query->userId) ?? throw RuleViolation::notFound();
        if (! $this->access->isApprovedMember($user)) {
            throw RuleViolation::forbidden('Only approved members can order printed documents.');
        }

        $prices = [];
        foreach ($this->fees->printing() as $p) {
            $prices[$p['code']] = $p;
        }

        $petitions = $this->eligibility->petitionsFor($user);
        $documents = [];
        foreach (PrintDocument::cases() as $document) {
            if ($document === PrintDocument::PetitionCertificate && $petitions === []) {
                continue;
            }
            $documents[] = ['document' => $document->value, 'label' => $document->label(), 'fee_codes' => $document->options()];
        }

        return [
            'documents' => $documents,
            'options' => array_values(array_filter($prices, static fn (array $p): bool => $p['amount_minor'] > 0)),
            'petitions' => $petitions,
            'pickup' => (string) config('fees.pickup_location'),
        ];
    }
}
