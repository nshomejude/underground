<?php

declare(strict_types=1);

namespace Application\RevenueSharing\Services;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/** Reads beneficiaries and the versioned split rules (the rule in force on a date). */
final class SplitRules
{
    /** @return list<array{id: int, code: string, name: string, is_residual: bool, payable_account: ?string}> */
    public function beneficiaries(): array
    {
        return DB::table('revenue_beneficiaries')->orderByDesc('is_residual')->orderBy('id')->get()
            ->map(static fn (object $b): array => [
                'id' => (int) $b->id, 'code' => (string) $b->code, 'name' => (string) $b->name,
                'is_residual' => (bool) $b->is_residual, 'payable_account' => $b->payable_account === null ? null : (string) $b->payable_account,
            ])->all();
    }

    public function residualCode(): string
    {
        return (string) (DB::table('revenue_beneficiaries')->where('is_residual', true)->value('code') ?? config('revenue_share.residual', 'fecapme'));
    }

    /** @return array{id: int, purpose: string, effective_from: string, shares: array<string, int>}|null */
    public function effective(string $purpose, DateTimeImmutable $on): ?array
    {
        $rule = DB::table('revenue_split_rules')->where('purpose', $purpose)
            ->where('effective_from', '<=', $on->format('Y-m-d'))->orderByDesc('effective_from')->first();

        return $rule === null ? null : $this->shape($rule);
    }

    /** All versions, newest first per purpose. @return list<array<string, mixed>> */
    public function all(): array
    {
        return DB::table('revenue_split_rules')->orderBy('purpose')->orderByDesc('effective_from')->get()
            ->map(fn (object $r): array => $this->shape($r) + ['reason' => $r->reason, 'created_by' => $r->created_by === null ? null : (int) $r->created_by])
            ->all();
    }

    /** @return array{id: int, purpose: string, effective_from: string, shares: array<string, int>} */
    private function shape(object $rule): array
    {
        $shares = DB::table('revenue_split_rule_shares as s')->join('revenue_beneficiaries as b', 'b.id', '=', 's.beneficiary_id')
            ->where('s.rule_id', $rule->id)->orderBy('b.id')->pluck('s.percent_bp', 'b.code')->map(static fn ($v): int => (int) $v)->all();

        return ['id' => (int) $rule->id, 'purpose' => (string) $rule->purpose, 'effective_from' => substr((string) $rule->effective_from, 0, 10), 'shares' => $shares];
    }
}
