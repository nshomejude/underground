<?php

declare(strict_types=1);

namespace Interfaces\Http\Payments;

use Application\Payments\Commands\InitiatePayment;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Shared\Bus\CommandBus;

/** Web twin of POST /api/v1/payments (purpose "donation"): a member gives to FECAPME by mobile money. */
final class DonationController
{
    public function __construct(private readonly CommandBus $commands) {}

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:100', 'max:100000000'],
            'channel' => ['nullable', Rule::in(InitiatePayment::CHANNELS)],
            'msisdn' => ['required', 'string', 'max:20', 'regex:/^[0-9 +().-]{8,20}$/'],
            'note' => ['nullable', 'string', 'max:200'],
            'form_token' => ['required', 'string', 'max:64'],
        ], [], ['amount_minor' => 'amount', 'msisdn' => 'mobile number']);
        $user = $request->user();

        try {
            $id = $this->commands->dispatch(new InitiatePayment(
                purpose: 'donation',
                payableType: 'donation',
                payableId: (string) $user->id,
                payerUserId: $user->id,
                amountMinor: (int) $data['amount_minor'],
                currency: 'XAF',
                channel: $data['channel'] ?? null,
                msisdn: $data['msisdn'],
                idempotencyKey: 'web-donation:'.$user->id.':'.$data['form_token'],
                description: trim('Donation '.($data['note'] ?? '')),
            ));
        } catch (RuleViolation $e) {
            return back()->withInput()->withErrors([$e->field() ?? 'amount_minor' => $e->getMessage()]);
        }

        return redirect()->route('payments.status', $id);
    }
}
