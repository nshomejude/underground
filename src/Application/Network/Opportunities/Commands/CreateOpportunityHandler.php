<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Commands;

use Application\Network\Support\ViewerStatus;
use DateTimeImmutable;
use Domain\Network\Opportunities\Events\OpportunityCreated;
use Domain\Network\Opportunities\OpportunityRules;
use Domain\Network\Opportunities\OpportunityType;
use Domain\Shared\Contracts\CurrentCompany;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\OpportunityRecord;
use Shared\Outbox\Outbox;

final class CreateOpportunityHandler
{
    public function __construct(
        private readonly ViewerStatus $viewers,
        private readonly OpportunityRules $rules,
        private readonly CurrentCompany $companies,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(CreateOpportunity $command): int
    {
        $this->viewers->requireNetworkAccess($command->memberId);
        $type = OpportunityType::tryFrom($command->type) ?? throw RuleViolation::invalid('Unknown opportunity type.', 'type');
        $now = now()->toDateTimeImmutable();
        $deadline = $command->deadline !== null ? new DateTimeImmutable($command->deadline) : null;

        $this->rules->assertValueRange($command->valueMinMinor, $command->valueMaxMinor);
        $this->rules->assertDeadline($deadline, $now);

        // Serialise concurrent posts by the same member so the open-posting cap holds.
        DB::table('users')->where('id', $command->memberId)->lockForUpdate()->first();
        $this->rules->assertCanPost(OpportunityRecord::query()
            ->where('member_id', $command->memberId)->where('status', OpportunityRules::STATUS_OPEN)->count());

        $record = OpportunityRecord::query()->create([
            'member_id' => $command->memberId,
            'company_id' => $this->companies->idFor($command->memberId),
            'type' => $type->value,
            'title' => trim($command->title),
            'description' => trim($command->description),
            'sectors' => array_values(array_unique($command->sectors)),
            'wanted_roles' => array_values(array_unique($command->wantedRoles)),
            'region' => $command->region !== null && trim($command->region) !== '' ? trim($command->region) : null,
            'value_min_minor' => $command->valueMinMinor,
            'value_max_minor' => $command->valueMaxMinor,
            'currency' => strtoupper($command->currency),
            'deadline' => $deadline?->format('Y-m-d'),
            'visibility' => $command->visibility,
            'status' => OpportunityRules::STATUS_OPEN,
        ]);

        $this->outbox->record(new OpportunityCreated((int) $record->id, $command->memberId, $type->value));

        return (int) $record->id;
    }
}
