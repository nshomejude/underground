<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Payments;

use Application\Payments\Commands\InitiatePayment;
use Application\Payments\Queries\GetPaymentIntent;
use Application\Payments\Queries\ListPayments;
use Domain\Payments\PaymentStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** /api/v1/payments: the key holder's own payments. */
final class PaymentController
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'cursor' => ['nullable', 'string', 'max:200'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'status' => ['nullable', Rule::in(array_column(PaymentStatus::cases(), 'value'))],
        ]);
        $userId = $request->user()->id;

        return response()->json($this->queries->ask(new ListPayments(
            $userId, $userId, $data['status'] ?? null, null, $data['cursor'] ?? null, (int) ($data['limit'] ?? 25),
        )));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json(['data' => $this->queries->ask(new GetPaymentIntent($id, $request->user()->id))]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'purpose' => ['required', 'string', Rule::in((array) config('payments.api_purposes', ['donation']))],
            'payable_type' => ['nullable', 'string', 'max:60', 'regex:/^[a-z_]+$/'],
            'payable_id' => ['nullable', 'string', 'max:64'],
            'amount_minor' => ['required', 'integer', 'min:1', 'max:100000000'],
            'currency' => ['nullable', 'string', Rule::in(['XAF'])],
            'channel' => ['nullable', Rule::in(InitiatePayment::CHANNELS)],
            'msisdn' => ['required', 'string', 'max:20'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);
        $user = $request->user();
        $key = (string) ($request->header('Idempotency-Key') ?: Str::ulid());

        $id = $this->commands->dispatch(new InitiatePayment(
            purpose: $data['purpose'],
            payableType: $data['payable_type'] ?? $data['purpose'],
            payableId: $data['payable_id'] ?? (string) $user->id,
            payerUserId: $user->id,
            amountMinor: (int) $data['amount_minor'],
            currency: $data['currency'] ?? 'XAF',
            channel: $data['channel'] ?? null,
            msisdn: $data['msisdn'],
            idempotencyKey: 'api:'.$user->id.':'.mb_substr($key, 0, 200),
            description: $data['description'] ?? '',
        ));

        $payment = $this->queries->ask(new GetPaymentIntent($id, $user->id));

        return response()->json(['data' => $payment], 201)
            ->header('Location', route('api.v1.payments.show', $id));
    }
}
