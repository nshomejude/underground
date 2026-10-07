<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Dues;

use Application\Plans\Commands\StartPlanCheckout;
use Application\Plans\Queries\GetMySubscriptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Infrastructure\Persistence\Eloquent\Plans\PlanSubscriptionRecord;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** Paid plan subscriptions and online plan checkout. */
final class SubscriptionController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function me(Request $request): JsonResponse
    {
        $subs = $this->queries->ask(new GetMySubscriptions($request->user()->id));

        return response()->json(['data' => [
            'current' => $subs['current'] === null ? null : DuesResources::subscription($subs['current']),
            'history' => array_map(fn (PlanSubscriptionRecord $s) => DuesResources::subscription($s), $subs['history']),
        ]]);
    }

    public function checkout(PayRequest $request, int $id): JsonResponse
    {
        $intentId = (string) $this->commands->dispatch(new StartPlanCheckout(
            userId: $request->user()->id,
            planId: $id,
            msisdn: $request->msisdn(),
            channel: $request->channel(),
            idempotencyKey: $request->paymentKey('plan:'.$id),
        ));

        return response()->json(['data' => ['intent_id' => $intentId, 'status_url' => DuesResources::paymentUrl($intentId)]], 202);
    }
}
