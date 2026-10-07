<?php

declare(strict_types=1);

namespace Interfaces\Http\Payments;

use Application\Payments\Queries\GetPaymentIntent;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\Request;

/** Web pages: a payment the viewer may not see is a plain HTTP 404 page. Needs a $queries QueryBus. */
trait FindsPayment
{
    /** @return array<string, mixed> */
    private function payment(string $intent, Request $request): array
    {
        try {
            return $this->queries->ask(new GetPaymentIntent($intent, $request->user()->id));
        } catch (RuleViolation $violation) {
            abort($violation->status());
        }
    }
}
