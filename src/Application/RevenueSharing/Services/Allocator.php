<?php

declare(strict_types=1);

namespace Application\RevenueSharing\Services;

use DateTimeImmutable;
use Domain\RevenueSharing\Events\RevenueShareEvent;
use Domain\RevenueSharing\RevenueLedger;
use Domain\RevenueSharing\SplitCalculator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Shared\Outbox\Outbox;
use Throwable;

/**
 * Turns payments.payment.succeeded.v1 / refunded.v1 payloads into allocation rows
 * (one per beneficiary), posts the operator's share to the ledger and records
 * revenue_share.allocation.recorded.v1. Reads the event payload only.
 */
final class Allocator
{
    public function __construct(
        private readonly SplitRules $rules,
        private readonly RevenueLedger $ledger,
        private readonly Outbox $outbox,
    ) {}

    /** @param array<string, mixed> $p */
    public function allocate(string $eventId, array $p, DateTimeImmutable $occurredAt): void
    {
        $intent = (string) ($p['intent_id'] ?? '');
        $amount = (int) ($p['amount_minor'] ?? 0);
        // A duplicate settlement (the payable was already paid) is a refund liability, not revenue.
        if ($intent === '' || $amount <= 0 || ! empty($p['duplicate_of'])) {
            return;
        }
        if (DB::table('revenue_allocations')->where('intent_id', $intent)->where('kind', 'allocation')->exists()) {
            return; // the same payment re-emitted under a new event id
        }

        $date = $this->date($p['succeeded_at'] ?? null, $occurredAt);
        $purpose = (string) ($p['purpose'] ?? '');
        $rule = $this->rules->effective($purpose, $date);
        $beneficiaries = $this->rules->beneficiaries();
        $residual = $this->rules->residualCode();

        $bps = $rule === null ? [] : $rule['shares'];
        unset($bps[$residual]);
        $shares = SplitCalculator::split($amount, $bps, $residual);
        $percents = $bps + [$residual => SplitCalculator::FULL - array_sum($bps)];

        $this->write($eventId, 'allocation', $p, $purpose, $date, $amount, $shares, $percents, $rule['id'] ?? null, $rule === null, $beneficiaries);
    }

    /** @param array<string, mixed> $p */
    public function reverse(string $eventId, array $p, DateTimeImmutable $occurredAt): void
    {
        $intent = (string) ($p['intent_id'] ?? '');
        $payment = (int) ($p['amount_minor'] ?? 0);
        $refund = (int) ($p['refunded_amount_minor'] ?? 0);
        // Refunding a duplicate settlement reverses nothing: it was never allocated.
        if ($intent === '' || $refund <= 0 || $payment <= 0 || ! empty($p['duplicate_of'])) {
            return;
        }

        $beneficiaries = $this->rules->beneficiaries();
        $byId = array_column(array_map(static fn (array $b): array => ['id' => $b['id'], 'code' => $b['code']], $beneficiaries), 'code', 'id');
        $residual = $this->rules->residualCode();
        $purpose = (string) ($p['purpose'] ?? '');

        $original = DB::table('revenue_allocations')->where('intent_id', $intent)->where('kind', 'allocation')->get();
        if ($original->isNotEmpty()) {
            $ruleId = $original->first()->rule_id === null ? null : (int) $original->first()->rule_id;
            $unmapped = (bool) $original->first()->unmapped;
            $percents = [];
            foreach ($original as $row) {
                $percents[$byId[(int) $row->beneficiary_id]] = (int) $row->percent_bp;
            }
        } else {
            $rule = $this->rules->effective($purpose, $this->date($p['succeeded_at'] ?? null, $occurredAt));
            $ruleId = $rule['id'] ?? null;
            $unmapped = $rule === null;
            $percents = ($rule['shares'] ?? []);
            unset($percents[$residual]);
            $percents[$residual] = SplitCalculator::FULL - array_sum($percents);
        }

        $previous = DB::table('revenue_allocations')->where('intent_id', $intent)->where('kind', 'reversal')->get();
        $reversedSoFar = [];
        foreach ($previous as $row) {
            $code = $byId[(int) $row->beneficiary_id];
            $reversedSoFar[$code] = ($reversedSoFar[$code] ?? 0) - (int) $row->amount_minor;
        }
        $refundedSoFar = -(int) $previous->where('beneficiary_id', $this->idOf($beneficiaries, $residual))->sum('gross_minor');

        if ($refundedSoFar + $refund > $payment) {
            Log::warning('revenue_share: refund exceeds what remains of the payment; skipped', ['intent_id' => $intent, 'event_id' => $eventId]);

            return;
        }

        $bps = $percents;
        unset($bps[$residual]);
        $shares = array_map(static fn (int $v): int => -$v, SplitCalculator::reversal($payment, $bps, $reversedSoFar, $refundedSoFar, $refund, $residual));

        $this->write($eventId, 'reversal', $p, $purpose, $this->date($p['refunded_at'] ?? null, $occurredAt), -$refund, $shares, $percents, $ruleId, $unmapped, $beneficiaries);
    }

    /**
     * @param  array<string, int>  $shares  code => signed share
     * @param  array<string, int>  $percents  code => bp
     * @param  list<array{id: int, code: string, is_residual: bool, payable_account: ?string}>  $beneficiaries
     */
    private function write(string $eventId, string $kind, array $p, string $purpose, DateTimeImmutable $date, int $gross, array $shares,
        array $percents, ?int $ruleId, bool $unmapped, array $beneficiaries): void
    {
        $currency = strtoupper((string) ($p['currency'] ?? config('revenue_share.currency', 'XAF')));
        $member = isset($p['member_id']) ? (int) $p['member_id'] : null;
        $intent = (string) $p['intent_id'];
        $channel = self::channel($p);
        $now = now();
        $rows = [];
        $payables = [];
        $out = [];

        foreach ($beneficiaries as $b) {
            $share = $shares[$b['code']] ?? 0;
            $rows[] = [
                'source_event_id' => $eventId, 'kind' => $kind, 'intent_id' => $intent, 'purpose' => mb_substr($purpose, 0, 60),
                'channel' => $channel, 'provider' => isset($p['provider']) ? mb_substr((string) $p['provider'], 0, 40) : null,
                'beneficiary_id' => $b['id'], 'rule_id' => $ruleId, 'percent_bp' => $percents[$b['code']] ?? 0,
                'gross_minor' => $gross, 'amount_minor' => $share, 'currency' => $currency, 'occurred_on' => $date->format('Y-m-d'),
                'member_id' => $member, 'unmapped' => $unmapped, 'created_at' => $now,
            ];
            if ($b['payable_account'] !== null && $share !== 0) {
                $payables[$b['payable_account']] = ($payables[$b['payable_account']] ?? 0) + $share;
            }
            $out[] = ['beneficiary' => $b['code'], 'amount_minor' => $share, 'percent_bp' => $percents[$b['code']] ?? 0, 'rule_id' => $ruleId === null ? null : (string) $ruleId];
        }

        DB::table('revenue_allocations')->insert($rows);

        $entry = $this->ledger->postAllocation($eventId, $payables, $currency, $date,
            sprintf('%s quote-part opérateur %s (%s)', $kind === 'reversal' ? 'Annulation' : 'Constatation', $intent, $purpose), $member);
        if ($entry !== null) {
            DB::table('revenue_allocations')->where('source_event_id', $eventId)->update(['ledger_entry_id' => $entry]);
        }

        $this->outbox->record(RevenueShareEvent::allocationRecorded([
            'source_event_id' => $eventId, 'kind' => $kind, 'intent_id' => $intent, 'purpose' => $purpose, 'channel' => $channel,
            'gross_minor' => $gross, 'currency' => $currency, 'occurred_on' => $date->format('Y-m-d'), 'unmapped' => $unmapped,
            'member_id' => $member, 'shares' => $out,
        ]));
    }

    /** mtn | orange | manual, from the payload's channel/provider. */
    public static function channel(array $p): string
    {
        $hint = strtolower((string) ($p['channel'] ?? '').' '.(string) ($p['provider'] ?? ''));

        return match (true) {
            str_contains($hint, 'mtn') => 'mtn',
            str_contains($hint, 'orange') => 'orange',
            default => 'manual',
        };
    }

    /** @param list<array{id: int, code: string}> $beneficiaries */
    private function idOf(array $beneficiaries, string $code): int
    {
        foreach ($beneficiaries as $b) {
            if ($b['code'] === $code) {
                return $b['id'];
            }
        }

        return 0;
    }

    private function date(mixed $value, DateTimeImmutable $fallback): DateTimeImmutable
    {
        if (is_string($value) && $value !== '') {
            try {
                return new DateTimeImmutable($value);
            } catch (Throwable) {
                // fall through
            }
        }

        return $fallback;
    }
}
