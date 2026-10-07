<?php

declare(strict_types=1);

namespace Domain\Payments;

/** Persistence port for payment intents and their audit trail. */
interface PaymentIntentRepository
{
    public function nextId(): string;

    /** @param bool $lock take a row lock (lockForUpdate) for a state transition */
    public function get(string $id, bool $lock = false): ?PaymentIntent;

    public function findByIdempotencyKey(string $key): ?PaymentIntent;

    /** The open (pending/processing) intent for a payable, if any. */
    public function findOpenForPayable(string $payableType, string $payableId): ?PaymentIntent;

    /** Id of another intent that already succeeded (or was refunded) for this payable, if any. */
    public function settledSiblingId(string $payableType, string $payableId, string $exceptIntentId): ?string;

    /**
     * Inserts a new intent; false when its idempotency key is already taken, or when the payable
     * already has an open intent (one active intent per single-settlement payable). No exception,
     * safe inside a transaction.
     */
    public function add(PaymentIntent $intent): bool;

    /** Persists state and appends released transitions to the status history. */
    public function save(PaymentIntent $intent): void;

    /** @param array<string, mixed> $response redacted provider data */
    public function recordAttempt(string $intentId, string $operation, bool $success, array $response = [], ?string $error = null): void;

    /** @param array<string, mixed> $details */
    public function openException(?string $intentId, string $provider, string $kind, array $details = []): void;

    public function hasOpenException(string $intentId, string $kind): bool;

    /**
     * Ids of open (pending/processing) intents last touched before $before, oldest first.
     *
     * @return list<string>
     */
    public function openIdsUpdatedBefore(\DateTimeInterface $before, int $limit = 500): array;

    /**
     * Ids of open intents whose expiry has passed.
     *
     * @return list<string>
     */
    public function expiredOpenIds(\DateTimeInterface $now, int $limit = 500): array;
}
