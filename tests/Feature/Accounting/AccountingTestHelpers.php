<?php

declare(strict_types=1);

namespace Tests\Feature\Accounting;

use App\Models\User;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Shared\Events\OutboxEventPublished;
use Shared\Outbox\StoredEvent;

trait AccountingTestHelpers
{
    protected function publish(string $type, array $payload, ?string $uuid = null, string $occurredAt = '2026-03-05 10:00:00'): string
    {
        $uuid ??= (string) Str::uuid();
        event(new OutboxEventPublished(new StoredEvent($uuid, $type, 1, 'test', '1', null, $payload, new DateTimeImmutable($occurredAt))));

        return $uuid;
    }

    protected function financeAdmin(): User
    {
        return User::factory()->create(['is_admin' => true, 'is_finance' => true])->fresh();
    }

    protected function payment(string $intent = 'I1', int $amount = 25000, string $provider = 'mtn_momo', string $at = '2026-03-02T10:00:00Z'): array
    {
        return [
            'intent_id' => $intent, 'purpose' => 'dues', 'payable_type' => 'dues_invoice', 'payable_id' => '9', 'member_id' => 7,
            'amount_minor' => $amount, 'currency' => 'XAF', 'channel' => 'mobile', 'provider' => $provider,
            'provider_transaction_id' => 'TX-'.$intent, 'succeeded_at' => $at,
        ];
    }

    /** @return array<string, int> code => debit - credit */
    protected function balances(): array
    {
        return DB::table('ledger_lines')->groupBy('account_code')->orderBy('account_code')
            ->selectRaw('account_code, SUM(debit_minor) - SUM(credit_minor) as net')->pluck('net', 'account_code')
            ->map(fn ($v) => (int) $v)->all();
    }
}
