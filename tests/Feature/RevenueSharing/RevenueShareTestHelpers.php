<?php

declare(strict_types=1);

namespace Tests\Feature\RevenueSharing;

use App\Models\User;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Shared\Events\OutboxEventPublished;
use Shared\Outbox\StoredEvent;

trait RevenueShareTestHelpers
{
    protected function publish(string $type, array $payload, ?string $uuid = null): string
    {
        $uuid ??= (string) Str::uuid();
        event(new OutboxEventPublished(new StoredEvent($uuid, $type, 1, 'payment_intent', (string) ($payload['intent_id'] ?? '1'), null, $payload, new DateTimeImmutable('2026-03-05 10:00:00'))));

        return $uuid;
    }

    protected function paid(string $intent, int $amount, string $purpose = 'dues', string $provider = 'mtn_momo', string $at = '2026-03-02T10:00:00Z', string $channel = 'mtn_momo'): string
    {
        return $this->publish('payments.payment.succeeded.v1', $this->payload($intent, $amount, $purpose, $provider, $at, $channel));
    }

    protected function refunded(string $intent, int $amount, int $refund, string $purpose = 'dues', string $provider = 'mtn_momo', string $at = '2026-03-10T10:00:00Z'): string
    {
        return $this->publish('payments.payment.refunded.v1', $this->payload($intent, $amount, $purpose, $provider, '2026-03-02T10:00:00Z', $provider)
            + ['refunded_amount_minor' => $refund, 'refunded_at' => $at]);
    }

    protected function payload(string $intent, int $amount, string $purpose, string $provider, string $at, string $channel): array
    {
        return [
            'intent_id' => $intent, 'purpose' => $purpose, 'payable_type' => 'x', 'payable_id' => '1', 'member_id' => 7,
            'amount_minor' => $amount, 'currency' => 'XAF', 'channel' => $channel, 'provider' => $provider,
            'provider_transaction_id' => 'TX-'.$intent, 'succeeded_at' => $at,
        ];
    }

    /** @return array<string, int> beneficiary code => sum of amounts */
    protected function shares(?string $intent = null): array
    {
        $q = DB::table('revenue_allocations as a')->join('revenue_beneficiaries as b', 'b.id', '=', 'a.beneficiary_id');
        if ($intent !== null) {
            $q->where('a.intent_id', $intent);
        }

        return $q->groupBy('b.code')->orderBy('b.code')->selectRaw('b.code, SUM(a.amount_minor) as s')->pluck('s', 'code')->map(fn ($v) => (int) $v)->all();
    }

    /** @return array<string, int> account code => debit - credit */
    protected function ledgerBalances(): array
    {
        return DB::table('ledger_lines')->groupBy('account_code')->orderBy('account_code')
            ->selectRaw('account_code, SUM(debit_minor) - SUM(credit_minor) as net')->pluck('net', 'account_code')
            ->map(fn ($v) => (int) $v)->all();
    }

    protected function financeAdmin(): User
    {
        return User::factory()->create(['is_admin' => true, 'is_finance' => true])->fresh();
    }

    protected function operatorUser(string $beneficiary = 'opesware'): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        DB::table('revenue_share_operators')->insert([
            'user_id' => $user->id, 'beneficiary_id' => DB::table('revenue_beneficiaries')->where('code', $beneficiary)->value('id'),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $user;
    }
}
