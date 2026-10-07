<?php

declare(strict_types=1);

namespace Application\Payments\Support;

use Illuminate\Support\Carbon;

/** The public shape of a payment intent (API resource and view model). Never exposes secrets or the clear MSISDN. */
final class PaymentPresenter
{
    public const COLUMNS = [
        'id', 'purpose', 'payable_type', 'payable_id', 'payer_user_id', 'amount_minor', 'currency', 'channel', 'provider',
        'msisdn_masked', 'status', 'description', 'redirect_url', 'failure_reason', 'expires_at', 'succeeded_at',
        'refunded_at', 'refunded_amount_minor', 'provider_transaction_id', 'manual_reason', 'created_at', 'updated_at',
    ];

    /** @return array<string, mixed> */
    public static function present(object $row): array
    {
        $iso = static fn (mixed $v): ?string => $v === null ? null : Carbon::parse((string) $v)->toIso8601String();

        return [
            'id' => (string) $row->id,
            'status' => (string) $row->status,
            'purpose' => (string) $row->purpose,
            'payable_type' => (string) $row->payable_type,
            'payable_id' => (string) $row->payable_id,
            'member_id' => $row->payer_user_id === null ? null : (int) $row->payer_user_id,
            'amount_minor' => (int) $row->amount_minor,
            'currency' => (string) $row->currency,
            'channel' => (string) $row->channel,
            'provider' => (string) $row->provider,
            'msisdn' => $row->msisdn_masked !== '' ? (string) $row->msisdn_masked : null,
            'description' => (string) $row->description,
            'redirect_url' => in_array($row->status, ['pending', 'processing'], true) ? $row->redirect_url : null,
            'failure_reason' => $row->failure_reason,
            'provider_transaction_id' => $row->provider_transaction_id,
            'refunded_amount_minor' => $row->refunded_amount_minor === null ? null : (int) $row->refunded_amount_minor,
            'expires_at' => $iso($row->expires_at),
            'succeeded_at' => $iso($row->succeeded_at),
            'refunded_at' => $iso($row->refunded_at),
            'created_at' => $iso($row->created_at),
            'updated_at' => $iso($row->updated_at),
        ];
    }
}
