<?php

declare(strict_types=1);

namespace Domain\Payments;

use DateTimeImmutable;
use DateTimeInterface;
use Domain\Payments\Events\PaymentFailed;
use Domain\Payments\Events\PaymentInitiated;
use Domain\Payments\Events\PaymentRefunded;
use Domain\Payments\Events\PaymentSucceeded;
use Domain\Shared\Concerns\RecordsDomainEvents;
use Domain\Shared\Exceptions\RuleViolation;

/**
 * Aggregate: one attempt to collect money for a payable (dues invoice, plan change, project, donation).
 * Status changes go through the PaymentStatus state machine; each records an outbox event and a
 * status-history transition.
 */
final class PaymentIntent
{
    use RecordsDomainEvents;

    /** @var list<array{from: ?string, to: string, reason: ?string, actor_id: ?string}> */
    private array $transitions = [];

    private ?string $actorId = null;

    private function __construct(
        public readonly string $id,
        public readonly string $purpose,
        public readonly string $payableType,
        public readonly string $payableId,
        public readonly ?int $payerUserId,
        public readonly int $amountMinor,
        public readonly string $currency,
        public readonly string $channel,
        public readonly string $provider,
        public readonly string $msisdnMasked,
        public readonly string $msisdnHash,
        public readonly string $idempotencyKey,
        public readonly string $description,
        public readonly ?DateTimeImmutable $expiresAt,
        private PaymentStatus $status,
        public ?string $providerReference = null,
        public ?string $providerTransactionId = null,
        public ?string $notificationSecret = null,
        public ?string $redirectUrl = null,
        public ?string $failureReason = null,
        public ?DateTimeImmutable $succeededAt = null,
        public ?DateTimeImmutable $refundedAt = null,
        public ?int $refundedAmountMinor = null,
        public ?int $recordedBy = null,
        public ?string $manualReason = null,
        public ?string $attachmentPath = null,
        public ?DateTimeImmutable $createdAt = null,
        // Set when this success is for a payable another intent already settled (refund due, never revenue).
        public ?string $duplicateOf = null,
    ) {}

    public static function open(
        string $id,
        string $purpose,
        string $payableType,
        string $payableId,
        ?int $payerUserId,
        int $amountMinor,
        string $currency,
        string $channel,
        string $provider,
        Msisdn $msisdn,
        string $msisdnHash,
        string $idempotencyKey,
        string $description,
        ?DateTimeImmutable $expiresAt,
        ?string $actorId = null,
    ): self {
        if ($amountMinor <= 0) {
            throw RuleViolation::invalid('The amount must be greater than zero.', 'amount_minor');
        }
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw RuleViolation::invalid('The currency must be an ISO 4217 code.', 'currency');
        }

        $intent = new self(
            $id, $purpose, $payableType, $payableId, $payerUserId, $amountMinor, $currency, $channel, $provider,
            $msisdn->masked(), $msisdnHash, $idempotencyKey, $description, $expiresAt, PaymentStatus::Pending,
            createdAt: new DateTimeImmutable,
        );
        $intent->actorId = $actorId ?? ($payerUserId === null ? null : (string) $payerUserId);
        $intent->transitions[] = ['from' => null, 'to' => PaymentStatus::Pending->value, 'reason' => null, 'actor_id' => $intent->actorId];
        $intent->recordThat(fn () => new PaymentInitiated($intent->id, $intent->actorId, $intent->basePayload()));

        return $intent;
    }

    /**
     * Money received outside the providers (cash, bank transfer), recorded by finance staff with a
     * reason and evidence. It is initiated and succeeds at once, so consumers react as for any payment.
     */
    public static function recordManual(
        string $id,
        string $purpose,
        string $payableType,
        string $payableId,
        ?int $payerUserId,
        int $amountMinor,
        string $currency,
        string $method,
        string $idempotencyKey,
        string $description,
        int $recordedBy,
        string $reason,
        string $attachmentPath,
        ?string $externalReference,
    ): self {
        if ($amountMinor <= 0) {
            throw RuleViolation::invalid('The amount must be greater than zero.', 'amount_minor');
        }
        if (trim($reason) === '') {
            throw RuleViolation::invalid('A reason is required.', 'reason');
        }
        if (trim($attachmentPath) === '') {
            throw RuleViolation::invalid('Attach the receipt or bank statement.', 'attachment');
        }

        $intent = new self(
            $id, $purpose, $payableType, $payableId, $payerUserId, $amountMinor, $currency, 'manual', $method,
            '', '', $idempotencyKey, $description, null, PaymentStatus::Pending,
            recordedBy: $recordedBy, manualReason: $reason, attachmentPath: $attachmentPath, createdAt: new DateTimeImmutable,
        );
        $intent->actorId = (string) $recordedBy;
        $intent->transitions[] = ['from' => null, 'to' => PaymentStatus::Pending->value, 'reason' => $reason, 'actor_id' => $intent->actorId];
        $intent->recordThat(fn () => new PaymentInitiated($intent->id, $intent->actorId, $intent->basePayload()));
        $intent->succeed($externalReference, new DateTimeImmutable, 'manual: '.$reason);

        return $intent;
    }

    /**
     * Rebuilds a stored intent (repository use only; records nothing).
     *
     * @param  array<string, mixed>  $state
     */
    public static function restore(array $state): self
    {
        $date = static fn (mixed $v): ?DateTimeImmutable => $v === null ? null : new DateTimeImmutable((string) $v);

        return new self(
            id: (string) $state['id'],
            purpose: (string) $state['purpose'],
            payableType: (string) $state['payable_type'],
            payableId: (string) $state['payable_id'],
            payerUserId: $state['payer_user_id'] === null ? null : (int) $state['payer_user_id'],
            amountMinor: (int) $state['amount_minor'],
            currency: (string) $state['currency'],
            channel: (string) $state['channel'],
            provider: (string) $state['provider'],
            msisdnMasked: (string) $state['msisdn_masked'],
            msisdnHash: (string) $state['msisdn_hash'],
            idempotencyKey: (string) $state['idempotency_key'],
            description: (string) $state['description'],
            expiresAt: $date($state['expires_at']),
            status: PaymentStatus::from((string) $state['status']),
            providerReference: $state['provider_reference'],
            providerTransactionId: $state['provider_transaction_id'],
            notificationSecret: $state['notification_secret'],
            redirectUrl: $state['redirect_url'],
            failureReason: $state['failure_reason'],
            succeededAt: $date($state['succeeded_at']),
            refundedAt: $date($state['refunded_at']),
            refundedAmountMinor: $state['refunded_amount_minor'] === null ? null : (int) $state['refunded_amount_minor'],
            recordedBy: $state['recorded_by'] === null ? null : (int) $state['recorded_by'],
            manualReason: $state['manual_reason'],
            attachmentPath: $state['attachment_path'],
            createdAt: $date($state['created_at']),
            duplicateOf: isset($state['duplicate_of']) ? (string) $state['duplicate_of'] : null,
        );
    }

    /** Who causes the next transitions (admin id, payer id, or null for system/provider). */
    public function actingAs(?string $actorId): self
    {
        $this->actorId = $actorId;

        return $this;
    }

    public function status(): PaymentStatus
    {
        return $this->status;
    }

    public function isExpiredAt(DateTimeInterface $now): bool
    {
        return $this->expiresAt !== null && $this->expiresAt < $now;
    }

    /** The provider accepted the collection request and the payer is being asked to approve. */
    public function markProcessing(string $providerReference, ?string $notificationSecret = null, ?string $redirectUrl = null): void
    {
        $this->transition(PaymentStatus::Processing);
        $this->providerReference = $providerReference;
        $this->notificationSecret = $notificationSecret;
        $this->redirectUrl = $redirectUrl;
    }

    /**
     * @param  ?string  $duplicateOf  the intent that already settled the same payable: this money was
     *                                collected twice, so consumers book it to suspense and refund it.
     */
    public function succeed(?string $providerTransactionId, DateTimeImmutable $at, ?string $reason = null, ?string $duplicateOf = null): void
    {
        $this->transition(PaymentStatus::Succeeded, $reason ?? ($duplicateOf === null ? null : 'duplicate of '.$duplicateOf));
        $this->duplicateOf = $duplicateOf;
        $this->providerTransactionId = $providerTransactionId;
        $this->succeededAt = $at;
        $this->recordThat(fn () => new PaymentSucceeded($this->id, $this->actorId, $this->succeededPayload()));
    }

    public function fail(string $reason): void
    {
        $this->transition(PaymentStatus::Failed, $reason);
        $this->failureReason = $reason;
        $this->recordThat(fn () => new PaymentFailed($this->id, $this->actorId, $this->basePayload() + ['reason' => $reason]));
    }

    /** Nobody approved in time. Consumers see it as a failure with reason "expired". */
    public function expire(): void
    {
        $this->transition(PaymentStatus::Expired, 'expired');
        $this->failureReason = 'expired';
        $this->recordThat(fn () => new PaymentFailed($this->id, $this->actorId, $this->basePayload() + ['reason' => 'expired']));
    }

    public function refund(int $amountMinor, DateTimeImmutable $at, string $reason): void
    {
        if ($amountMinor <= 0 || $amountMinor > $this->amountMinor) {
            throw RuleViolation::invalid('The refund must be between 1 and the amount paid.', 'amount_minor');
        }

        $this->transition(PaymentStatus::Refunded, $reason);
        $this->refundedAmountMinor = $amountMinor;
        $this->refundedAt = $at;
        $this->recordThat(fn () => new PaymentRefunded($this->id, $this->actorId, $this->succeededPayload() + [
            'refunded_amount_minor' => $amountMinor,
            'refunded_at' => $at->format(DateTimeInterface::ATOM),
        ]));
    }

    /** @return list<array{from: ?string, to: string, reason: ?string, actor_id: ?string}> */
    public function releaseTransitions(): array
    {
        $transitions = $this->transitions;
        $this->transitions = [];

        return $transitions;
    }

    private function transition(PaymentStatus $to, ?string $reason = null): void
    {
        if (! $this->status->canTransitionTo($to)) {
            throw RuleViolation::conflict(sprintf('A %s payment cannot become %s.', $this->status->value, $to->value));
        }

        $this->transitions[] = ['from' => $this->status->value, 'to' => $to->value, 'reason' => $reason, 'actor_id' => $this->actorId];
        $this->status = $to;
    }

    /** @return array<string, mixed> */
    private function basePayload(): array
    {
        $duplicate = $this->duplicateOf === null ? [] : ['duplicate_of' => $this->duplicateOf];

        return $duplicate + [
            'intent_id' => $this->id,
            'purpose' => $this->purpose,
            'payable_type' => $this->payableType,
            'payable_id' => $this->payableId,
            'member_id' => $this->payerUserId,
            'amount_minor' => $this->amountMinor,
            'currency' => $this->currency,
            'channel' => $this->channel,
            'provider' => $this->provider,
        ];
    }

    /** @return array<string, mixed> */
    private function succeededPayload(): array
    {
        return $this->basePayload() + [
            'provider_transaction_id' => $this->providerTransactionId,
            'succeeded_at' => $this->succeededAt?->format(DateTimeInterface::ATOM),
        ];
    }
}
