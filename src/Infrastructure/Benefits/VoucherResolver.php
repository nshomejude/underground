<?php

declare(strict_types=1);

namespace Infrastructure\Benefits;

use Infrastructure\Benefits\Models\Voucher;
use Shared\Verification\VerifiableResolver;
use Shared\Verification\VerifiedDocument;

/**
 * /verify/{token} for benefit vouchers. Shows only public facts: the benefit, the partner,
 * the status and dates, and a masked code. Never the holder's identity.
 */
final class VoucherResolver implements VerifiableResolver
{
    public function resolve(string $token): ?VerifiedDocument
    {
        if (! preg_match('/^[a-f0-9]{40}$/', $token)) {
            return null;
        }

        $voucher = Voucher::query()->with('benefit.partner')->where('verify_token', $token)->first();

        if ($voucher === null) {
            return null;
        }

        $status = $voucher->displayStatus();

        return new VerifiedDocument(
            kind: 'benefit_voucher',
            title: 'FECAPME member benefit voucher',
            valid: $status === 'issued',
            facts: array_filter([
                'Benefit' => $voucher->benefit->title,
                'Partner' => $voucher->benefit->partner->name,
                'Status' => ucfirst($status),
                'Code' => substr($voucher->code, 0, 3).'••••-'.substr($voucher->code, -4),
                'Issued' => $voucher->issued_at->format('j M Y'),
                'Expires' => $voucher->expires_at?->format('j M Y'),
                'Redeemed' => $voucher->redeemed_at?->format('j M Y'),
            ], static fn (?string $v): bool => $v !== null),
        );
    }
}
