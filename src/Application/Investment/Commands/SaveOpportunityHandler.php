<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

use Application\Companies\Support\CompanyAccess;
use Application\Investment\Support\InvestmentAccess;
use Application\Investment\Support\OpportunityInput;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Investment\Models\InvestmentOpportunity;

final class SaveOpportunityHandler
{
    public function __construct(
        private readonly InvestmentAccess $access,
        private readonly CompanyAccess $companies,
    ) {}

    public function __invoke(SaveOpportunity $command): int
    {
        $data = OpportunityInput::columns($command->data);

        if ($command->opportunityId === null) {
            $companyId = $this->access->myCompanyId($command->actorId);
            $this->companies->manage($companyId, $command->actorId);
            $opportunity = new InvestmentOpportunity(['company_id' => $companyId, 'created_by' => $command->actorId, 'status' => 'draft', 'currency' => 'XAF']);
        } else {
            $opportunity = $this->access->manage($command->opportunityId, $command->actorId);

            if (! $opportunity->statusEnum()->isEditable()) {
                throw RuleViolation::conflict('A closed round cannot be changed.', 'status');
            }
        }

        $opportunity->fill($data);

        $min = $opportunity->min_ticket_minor;
        if ($min !== null && $min > $opportunity->amount_sought_minor) {
            throw RuleViolation::invalid('The minimum ticket cannot exceed the amount sought.', 'min_ticket_minor');
        }

        $uses = array_sum(array_map(static fn (array $u): int => (int) $u['amount_minor'], (array) ($opportunity->use_of_funds ?? [])));
        if ($uses > $opportunity->amount_sought_minor) {
            throw RuleViolation::invalid('The use of funds adds up to more than the amount sought.', 'use_of_funds');
        }

        $opportunity->save();

        return $opportunity->id;
    }
}
