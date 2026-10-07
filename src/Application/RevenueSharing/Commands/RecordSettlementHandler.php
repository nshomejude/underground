<?php

declare(strict_types=1);

namespace Application\RevenueSharing\Commands;

use Application\RevenueSharing\Services\Balances;
use Application\RevenueSharing\Services\RevenueShareAccess;
use Application\RevenueSharing\Services\RevenueShareAudit;
use DateTimeImmutable;
use Domain\RevenueSharing\Events\RevenueShareEvent;
use Domain\RevenueSharing\RevenueLedger;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Shared\Outbox\Outbox;

final class RecordSettlementHandler
{
    public function __construct(
        private readonly RevenueShareAccess $access,
        private readonly Balances $balances,
        private readonly RevenueLedger $ledger,
        private readonly RevenueShareAudit $audit,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(RecordSettlement $command): int
    {
        $this->access->finance($command->actorId);

        $beneficiary = DB::table('revenue_beneficiaries')->where('code', $command->beneficiary)->lockForUpdate()->first();
        if ($beneficiary === null || $beneficiary->is_residual || $beneficiary->payable_account === null) {
            throw RuleViolation::invalid('Choose a beneficiary that is owed a share.', 'beneficiary');
        }
        if (! array_key_exists($command->method, (array) config('revenue_share.settlement_methods'))) {
            throw RuleViolation::invalid('Unknown settlement method.', 'method');
        }
        if ($command->amountMinor <= 0) {
            throw RuleViolation::invalid('The amount must be positive.', 'amount_minor');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $command->settledOn);
        if ($date === false || $date->format('Y-m-d') !== $command->settledOn || $command->settledOn > now()->format('Y-m-d')) {
            throw RuleViolation::invalid('The settlement date must be a past or present YYYY-MM-DD date.', 'settled_on');
        }
        $reference = trim($command->reference);
        if ($reference === '') {
            throw RuleViolation::invalid('The transfer reference is required.', 'reference');
        }

        $currency = strtoupper($command->currency);
        $outstanding = $this->balances->outstanding((int) $beneficiary->id, null, $currency);
        if ($command->amountMinor > $outstanding) {
            throw RuleViolation::conflict(sprintf('The amount exceeds the outstanding balance (%d %s).', $outstanding, $currency), 'amount_minor');
        }

        $now = now();
        $id = (int) DB::table('revenue_settlements')->insertGetId([
            'beneficiary_id' => $beneficiary->id, 'amount_minor' => $command->amountMinor, 'currency' => $currency,
            'settled_on' => $command->settledOn, 'reference' => mb_substr($reference, 0, 120), 'method' => $command->method,
            'proof_path' => $command->proofPath, 'proof_name' => $command->proofName === null ? null : mb_substr($command->proofName, 0, 255),
            'notes' => $command->notes === null ? null : mb_substr($command->notes, 0, 1000),
            'recorded_by' => $command->actorId, 'created_at' => $now, 'updated_at' => $now,
        ]);

        $entry = $this->ledger->postSettlement($id, (string) $beneficiary->payable_account, $command->amountMinor, $currency,
            $command->method, $date, $reference, $command->actorId);
        if ($entry !== null) {
            DB::table('revenue_settlements')->where('id', $id)->update(['ledger_entry_id' => $entry]);
        }

        $payload = [
            'settlement_id' => (string) $id, 'beneficiary' => (string) $beneficiary->code, 'amount_minor' => $command->amountMinor,
            'currency' => $currency, 'settled_on' => $command->settledOn, 'method' => $command->method, 'reference' => $reference,
        ];
        $this->audit->record('settlement.recorded', 'settlement', $id, $payload + ['ledger_entry_id' => $entry], $command->actorId);
        $this->outbox->record(RevenueShareEvent::settlementRecorded($payload, (string) $command->actorId));

        return $id;
    }
}
