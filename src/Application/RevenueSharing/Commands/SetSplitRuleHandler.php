<?php

declare(strict_types=1);

namespace Application\RevenueSharing\Commands;

use Application\RevenueSharing\Services\RevenueShareAccess;
use Application\RevenueSharing\Services\RevenueShareAudit;
use Application\RevenueSharing\Services\SplitRules;
use DateTimeImmutable;
use Domain\RevenueSharing\Events\RevenueShareEvent;
use Domain\RevenueSharing\SplitCalculator;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Shared\Outbox\Outbox;

final class SetSplitRuleHandler
{
    public function __construct(
        private readonly RevenueShareAccess $access,
        private readonly SplitRules $rules,
        private readonly RevenueShareAudit $audit,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(SetSplitRule $command): int
    {
        $this->access->finance($command->actorId);

        if (! preg_match('/^[a-z][a-z0-9_]{1,59}$/', $command->purpose)) {
            throw RuleViolation::invalid('The purpose is a lowercase identifier (e.g. dues).', 'purpose');
        }
        $from = DateTimeImmutable::createFromFormat('!Y-m-d', $command->effectiveFrom);
        if ($from === false || $from->format('Y-m-d') !== $command->effectiveFrom) {
            throw RuleViolation::invalid('The effective date must be YYYY-MM-DD.', 'effective_from');
        }
        if ($command->effectiveFrom < now()->format('Y-m-d')) {
            throw RuleViolation::invalid('A rule cannot take effect in the past; history is never rewritten.', 'effective_from');
        }
        if (trim($command->reason) === '') {
            throw RuleViolation::invalid('Explain why the split changes.', 'reason');
        }

        $beneficiaries = array_column($this->rules->beneficiaries(), null, 'code');
        $residual = $this->rules->residualCode();
        $bps = [];
        foreach ($command->shares as $code => $percent) {
            if (! isset($beneficiaries[$code]) || $code === $residual) {
                throw RuleViolation::invalid("Unknown or residual beneficiary {$code}.", 'shares');
            }
            try {
                $bps[$code] = SplitCalculator::percentToBp($percent);
            } catch (InvalidArgumentException $e) {
                throw RuleViolation::invalid($e->getMessage(), 'shares');
            }
        }
        if (array_sum($bps) > SplitCalculator::FULL) {
            throw RuleViolation::invalid('The percentages add up to more than 100.', 'shares');
        }
        $bps[$residual] = SplitCalculator::FULL - array_sum($bps);

        if (DB::table('revenue_split_rules')->where('purpose', $command->purpose)->where('effective_from', $command->effectiveFrom)->exists()) {
            throw RuleViolation::conflict('A rule for this purpose already takes effect on that date.', 'effective_from');
        }

        $previous = $this->rules->effective($command->purpose, $from->modify('-1 day'));
        $now = now();
        $id = (int) DB::table('revenue_split_rules')->insertGetId([
            'purpose' => $command->purpose, 'effective_from' => $command->effectiveFrom,
            'reason' => mb_substr(trim($command->reason), 0, 500), 'created_by' => $command->actorId,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        foreach ($bps as $code => $bp) {
            DB::table('revenue_split_rule_shares')->insert(['rule_id' => $id, 'beneficiary_id' => $beneficiaries[$code]['id'], 'percent_bp' => $bp]);
        }

        $this->audit->record('rule.set', 'split_rule', $id, [
            'purpose' => $command->purpose, 'effective_from' => $command->effectiveFrom, 'shares_bp' => $bps,
            'previous_rule_id' => $previous['id'] ?? null, 'previous_shares_bp' => $previous['shares'] ?? null, 'reason' => $command->reason,
        ], $command->actorId);
        $this->outbox->record(RevenueShareEvent::ruleChanged([
            'rule_id' => (string) $id, 'purpose' => $command->purpose, 'effective_from' => $command->effectiveFrom, 'shares' => $bps,
        ], (string) $command->actorId));

        return $id;
    }
}
