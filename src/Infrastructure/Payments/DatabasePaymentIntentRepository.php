<?php

declare(strict_types=1);

namespace Infrastructure\Payments;

use DateTimeInterface;
use Domain\Payments\PaymentIntent;
use Domain\Payments\PaymentIntentRepository;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DatabasePaymentIntentRepository implements PaymentIntentRepository
{
    public function nextId(): string
    {
        return (string) Str::ulid();
    }

    public function get(string $id, bool $lock = false): ?PaymentIntent
    {
        if (preg_match('/^[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}$/', $id) !== 1) {
            return null;
        }

        $query = DB::table('payment_intents')->where('id', strtoupper($id));
        $row = ($lock ? $query->lockForUpdate() : $query)->first();

        return $row === null ? null : $this->hydrate((array) $row);
    }

    public function findByIdempotencyKey(string $key): ?PaymentIntent
    {
        $row = DB::table('payment_intents')->where('idempotency_key', $key)->first();

        return $row === null ? null : $this->hydrate((array) $row);
    }

    public function findOpenForPayable(string $payableType, string $payableId): ?PaymentIntent
    {
        $row = DB::table('payment_intents')->where('payable_type', $payableType)->where('payable_id', $payableId)
            ->whereIn('status', ['pending', 'processing'])->orderBy('created_at')->first();

        return $row === null ? null : $this->hydrate((array) $row);
    }

    public function settledSiblingId(string $payableType, string $payableId, string $exceptIntentId): ?string
    {
        $id = DB::table('payment_intents')->where('payable_type', $payableType)->where('payable_id', $payableId)
            ->where('id', '!=', $exceptIntentId)->whereIn('status', ['succeeded', 'refunded'])->whereNull('duplicate_of')
            ->orderBy('succeeded_at')->value('id');

        return $id === null ? null : (string) $id;
    }

    public function add(PaymentIntent $intent): bool
    {
        $inserted = DB::table('payment_intents')->insertOrIgnore($this->columns($intent) + [
            'id' => $intent->id,
            'purpose' => $intent->purpose,
            'payable_type' => $intent->payableType,
            'payable_id' => $intent->payableId,
            'payer_user_id' => $intent->payerUserId,
            'amount_minor' => $intent->amountMinor,
            'currency' => $intent->currency,
            'channel' => $intent->channel,
            'provider' => $intent->provider,
            'msisdn_masked' => $intent->msisdnMasked,
            'msisdn_hash' => $intent->msisdnHash,
            'idempotency_key' => $intent->idempotencyKey,
            'description' => $intent->description,
            'expires_at' => $this->ts($intent->expiresAt),
            'recorded_by' => $intent->recordedBy,
            'manual_reason' => $intent->manualReason,
            'attachment_path' => $intent->attachmentPath,
            'created_at' => now(),
        ]);

        if ($inserted === 0) {
            return false;
        }

        $this->writeHistory($intent);

        return true;
    }

    public function save(PaymentIntent $intent): void
    {
        DB::table('payment_intents')->where('id', $intent->id)->update($this->columns($intent));
        $this->writeHistory($intent);
    }

    public function recordAttempt(string $intentId, string $operation, bool $success, array $response = [], ?string $error = null): void
    {
        DB::table('payment_attempts')->insert([
            'intent_id' => $intentId,
            'operation' => $operation,
            'success' => $success,
            'response' => json_encode($response, JSON_THROW_ON_ERROR | JSON_PARTIAL_OUTPUT_ON_ERROR),
            'error' => $error === null ? null : mb_substr($error, 0, 500),
            'created_at' => now(),
        ]);
    }

    public function openException(?string $intentId, string $provider, string $kind, array $details = []): void
    {
        DB::table('reconciliation_exceptions')->insert([
            'intent_id' => $intentId,
            'provider' => $provider,
            'kind' => $kind,
            'details' => json_encode($details, JSON_THROW_ON_ERROR),
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function hasOpenException(string $intentId, string $kind): bool
    {
        return DB::table('reconciliation_exceptions')
            ->where('intent_id', $intentId)->where('kind', $kind)->where('status', 'open')->exists();
    }

    public function openIdsUpdatedBefore(DateTimeInterface $before, int $limit = 500): array
    {
        return DB::table('payment_intents')->whereIn('status', ['pending', 'processing'])
            ->where('updated_at', '<', $this->ts($before))->orderBy('updated_at')->limit($limit)
            ->pluck('id')->map(static fn ($id): string => (string) $id)->all();
    }

    public function expiredOpenIds(DateTimeInterface $now, int $limit = 500): array
    {
        return DB::table('payment_intents')->whereIn('status', ['pending', 'processing'])
            ->whereNotNull('expires_at')->where('expires_at', '<', $this->ts($now))->orderBy('expires_at')->limit($limit)
            ->pluck('id')->map(static fn ($id): string => (string) $id)->all();
    }

    /** @return array<string, mixed> mutable columns */
    private function columns(PaymentIntent $intent): array
    {
        return [
            'status' => $intent->status()->value,
            'provider_reference' => $intent->providerReference,
            'provider_transaction_id' => $intent->providerTransactionId,
            'notification_secret' => $intent->notificationSecret === null ? null : Crypt::encryptString($intent->notificationSecret),
            'redirect_url' => $intent->redirectUrl,
            'failure_reason' => $intent->failureReason === null ? null : mb_substr($intent->failureReason, 0, 255),
            'succeeded_at' => $this->ts($intent->succeededAt),
            'refunded_at' => $this->ts($intent->refundedAt),
            'refunded_amount_minor' => $intent->refundedAmountMinor,
            'duplicate_of' => $intent->duplicateOf,
            'updated_at' => now(),
        ];
    }

    private function writeHistory(PaymentIntent $intent): void
    {
        $rows = array_map(static fn (array $t): array => [
            'intent_id' => $intent->id,
            'from_status' => $t['from'],
            'to_status' => $t['to'],
            'reason' => $t['reason'] === null ? null : mb_substr($t['reason'], 0, 500),
            'actor_id' => $t['actor_id'],
            'created_at' => now(),
        ], $intent->releaseTransitions());

        if ($rows !== []) {
            DB::table('payment_status_history')->insert($rows);
        }
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): PaymentIntent
    {
        if ($row['notification_secret'] !== null) {
            $row['notification_secret'] = Crypt::decryptString((string) $row['notification_secret']);
        }

        return PaymentIntent::restore($row);
    }

    private function ts(?DateTimeInterface $at): ?string
    {
        return $at?->format('Y-m-d H:i:s');
    }
}
