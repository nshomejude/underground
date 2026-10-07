<?php

declare(strict_types=1);

namespace Infrastructure\Payments;

use Domain\Payments\Gateway\InitiationResult;
use Domain\Payments\Gateway\InvalidNotification;
use Domain\Payments\Gateway\PaymentGateway;
use Domain\Payments\Gateway\PaymentRequest;
use Domain\Payments\Gateway\ProviderNotification;
use Domain\Payments\Gateway\ProviderStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * In-process gateway for tests and local work. State lives in the cache; settle() plays the
 * payer approving or declining. Notifications authenticate with the X-Fake-Secret header.
 */
final class FakeGateway implements PaymentGateway
{
    private const PREFIX = 'payments:fake:';

    public function provider(): string
    {
        return 'fake';
    }

    public function initiate(PaymentRequest $request): InitiationResult
    {
        $reference = 'fake-'.$request->reference;
        $existing = Cache::get(self::PREFIX.$reference);

        if (! is_array($existing)) {
            $existing = [
                'status' => ProviderStatus::PENDING,
                'amount' => $request->amountMinor,
                'currency' => $request->currency,
                'secret' => Str::random(32),
                'callback' => $request->callbackUrl,
            ];
            Cache::put(self::PREFIX.$reference, $existing, now()->addDay());
        }

        return new InitiationResult($reference, null, $existing['secret'], ['status' => 'accepted']);
    }

    public function fetchStatus(string $providerReference): ProviderStatus
    {
        $state = Cache::get(self::PREFIX.$providerReference);

        if (! is_array($state)) {
            return new ProviderStatus(ProviderStatus::FAILED, failureReason: 'unknown reference');
        }

        return new ProviderStatus(
            $state['status'],
            $state['amount'],
            $state['currency'],
            $state['status'] === ProviderStatus::FAILED ? ($state['reason'] ?? 'declined') : null,
            $state['status'] === ProviderStatus::SUCCEEDED ? 'fake-tx-'.substr(md5($providerReference), 0, 12) : null,
            ['status' => $state['status']],
        );
    }

    public function verifyNotification(Request $request, ?string $expectedSecret): ProviderNotification
    {
        $given = (string) $request->header('X-Fake-Secret', '');

        if ($expectedSecret === null || ! hash_equals($expectedSecret, $given)) {
            throw new InvalidNotification('Bad fake notification secret.');
        }

        $reference = (string) $request->input('reference', '');
        $eventId = (string) $request->input('event_id', '');

        return new ProviderNotification(
            $eventId !== '' ? $eventId : hash('sha256', $request->getContent()),
            $reference,
            (string) $request->input('status', ProviderStatus::PENDING),
            (array) $request->all(),
        );
    }

    /** Test/local helper: the payer approved or declined. Optionally report a different amount. */
    public static function settle(string $providerReference, string $status, ?int $amountMinor = null, ?string $reason = null): void
    {
        $state = Cache::get(self::PREFIX.$providerReference);
        if (! is_array($state)) {
            return;
        }

        $state['status'] = $status;
        $state['reason'] = $reason;
        if ($amountMinor !== null) {
            $state['amount'] = $amountMinor;
        }
        Cache::put(self::PREFIX.$providerReference, $state, now()->addDay());
    }

    /** Test/local helper: the notification secret handed out at initiation. */
    public static function secretFor(string $providerReference): ?string
    {
        $state = Cache::get(self::PREFIX.$providerReference);

        return is_array($state) ? $state['secret'] : null;
    }
}
