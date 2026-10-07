<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Dues;

use Illuminate\Support\Facades\Route;
use Infrastructure\Persistence\Eloquent\Dues\DuesInvoiceRecord;
use Infrastructure\Persistence\Eloquent\Plans\PlanSubscriptionRecord;

/** JSON shapes of the dues and subscription endpoints (also used by the web pages). */
final class DuesResources
{
    /** @return array<string, mixed> */
    public static function invoice(DuesInvoiceRecord $i): array
    {
        return [
            'id' => (int) $i->id,
            'number' => $i->number,
            'year' => (int) $i->year,
            'tier' => $i->tier_slug,
            'amount_minor' => (int) $i->amount_minor,
            'currency' => $i->currency,
            'status' => $i->displayStatus(),
            'due_date' => $i->due_date->format('Y-m-d'),
            'grace_until' => $i->grace_until->format('Y-m-d'),
            'issued_at' => $i->issued_at->toIso8601String(),
            'paid_at' => $i->paid_at?->toIso8601String(),
            'intent_id' => $i->intent_id,
        ];
    }

    /** @return array<string, mixed> */
    public static function subscription(PlanSubscriptionRecord $s): array
    {
        return [
            'id' => (int) $s->id,
            'plan' => ['id' => (int) $s->plan_id, 'name' => $s->plan?->name, 'tier' => $s->plan?->tier_slug],
            'status' => $s->status,
            'period_start' => $s->period_start?->format('Y-m-d'),
            'period_end' => $s->period_end?->format('Y-m-d'),
            'amount_minor' => (int) $s->amount_minor,
            'currency' => $s->currency,
        ];
    }

    /** Where the payer follows their payment (the route belongs to the Payments context). */
    public static function paymentUrl(string $intentId): string
    {
        return Route::has('payments.status') ? route('payments.status', $intentId) : url('/payments/'.rawurlencode($intentId));
    }
}
