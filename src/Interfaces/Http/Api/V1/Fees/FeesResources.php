<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Fees;

use Domain\Fees\PrintDocument;
use Illuminate\Support\Facades\Route;
use Infrastructure\Persistence\Eloquent\Fees\PrintRequestRecord;
use Shared\Money\Money;

final class FeesResources
{
    /** @return array<string, mixed> */
    public static function printRequest(PrintRequestRecord $r, bool $staff = false): array
    {
        return [
            'id' => (int) $r->id,
            'document' => (string) $r->document,
            'document_label' => PrintDocument::tryFrom((string) $r->document)?->label(),
            'document_ref' => $r->document_ref,
            'fee_code' => (string) $r->fee_code,
            'amount_minor' => (int) $r->amount_minor,
            'currency' => (string) $r->currency,
            'amount_display' => Money::format((int) $r->amount_minor, (string) $r->currency),
            'status' => (string) $r->status,
            'delivery_method' => (string) $r->delivery_method,
            'delivery_address' => $r->delivery_address,
            'delivery_phone' => $r->delivery_phone,
            'intent_id' => $r->intent_id,
            'paid_at' => $r->paid_at?->format(DATE_ATOM),
            'created_at' => $r->created_at?->toIso8601String(),
            'updated_at' => $r->updated_at?->toIso8601String(),
        ] + ($staff ? ['member_id' => (int) $r->user_id, 'card_ready' => $r->card_path !== null] : []);
    }

    public static function paymentUrl(string $intentId): string
    {
        return Route::has('payments.status') ? route('payments.status', $intentId) : url('/payments/'.rawurlencode($intentId));
    }
}
