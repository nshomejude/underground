<?php

declare(strict_types=1);

namespace Application\Payments\Queries;

use Application\Payments\Support\PaymentPolicy;
use Application\Payments\Support\PaymentPresenter;
use Domain\Payments\PaymentIntentRepository;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;

final readonly class GetPaymentIntentHandler
{
    public function __construct(
        private PaymentIntentRepository $intents,
        private PaymentPolicy $policy,
    ) {}

    /** @return array<string, mixed> */
    public function __invoke(GetPaymentIntent $query): array
    {
        $intent = $this->intents->get($query->intentId);

        if ($intent === null || ! $this->policy->canView($query->viewerId === null ? null : (string) $query->viewerId, $intent)) {
            throw RuleViolation::notFound('Payment not found.');
        }

        $row = DB::table('payment_intents')->where('id', $intent->id)->first(PaymentPresenter::COLUMNS);

        return PaymentPresenter::present($row);
    }
}
