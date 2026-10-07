<?php

declare(strict_types=1);

namespace Interfaces\Http\Payments;

use Application\Payments\Queries\ListPayments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Shared\Bus\QueryBus;

/** The payer's pages: the polling status page after checkout, and their payment history. */
final class PaymentStatusController
{
    use FindsPayment;

    public function __construct(private readonly QueryBus $queries) {}

    public function show(Request $request, string $intent): View
    {
        return view('payments.status', [
            'payment' => $this->payment($intent, $request),
        ]);
    }

    /** JSON polled by the status page until the payment leaves pending/processing. */
    public function poll(Request $request, string $intent): JsonResponse
    {
        $payment = $this->payment($intent, $request);

        return response()->json(['data' => [
            'id' => $payment['id'],
            'status' => $payment['status'],
            'failure_reason' => $payment['failure_reason'],
            'redirect_url' => $payment['redirect_url'],
        ]])->header('Cache-Control', 'no-store');
    }

    public function index(Request $request): View
    {
        $request->validate(['cursor' => ['nullable', 'string', 'max:200']]);
        $userId = $request->user()->id;

        return view('payments.account', [
            'page' => $this->queries->ask(new ListPayments($userId, $userId, cursor: $request->query('cursor'), limit: 25)),
        ]);
    }
}
