<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Fees;

use Application\Fees\Commands\CancelPrintRequest;
use Application\Fees\Commands\PayPrintRequest;
use Application\Fees\Queries\GetFeeSchedule;
use Application\Fees\Queries\GetMyPrintRequest;
use Application\Fees\Queries\GetPrintOptions;
use Application\Fees\Queries\ListMyPrintRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Infrastructure\Persistence\Eloquent\Fees\PrintRequestRecord;
use Interfaces\Http\Api\V1\Dues\PayRequest;
use Interfaces\Http\Api\V1\Requests\PageRequest;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** Public fee schedule and the key owner's print requests. */
final class FeesApiController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function schedule(): JsonResponse
    {
        $rows = $this->queries->ask(new GetFeeSchedule);

        return response()->json(['data' => array_map(static fn (array $r): array => [
            'tier' => $r['tier'], 'name' => $r['name'],
            'registration_fee' => ['fee_code' => 'registration_fee', 'amount_minor' => $r['registration_fee_minor'], 'currency' => $r['currency']],
            'membership_fee' => ['fee_code' => 'membership_fee', 'amount_minor' => $r['membership_fee_minor'], 'currency' => $r['currency'], 'year' => $r['year']],
        ], $rows)]);
    }

    public function options(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->queries->ask(new GetPrintOptions((int) $request->user()->id))]);
    }

    public function index(PageRequest $request): JsonResponse
    {
        $page = $this->queries->ask(new ListMyPrintRequests((int) $request->user()->id, $request->cursorValue(), $request->limitValue()));

        return response()->json([
            'data' => array_map(static fn (PrintRequestRecord $r): array => FeesResources::printRequest($r), $page['data']),
            'meta' => $page['meta'],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => FeesResources::printRequest($this->queries->ask(new GetMyPrintRequest((int) $request->user()->id, $id)))]);
    }

    public function store(PrintOrderRequest $request): JsonResponse
    {
        $result = $this->commands->dispatch($request->toCommand($request->paymentKey('print')));

        return response()->json(['data' => [
            'id' => $result['request_id'],
            'intent_id' => $result['intent_id'],
            'status_url' => FeesResources::paymentUrl($result['intent_id']),
        ]], 202);
    }

    public function pay(PayRequest $request, int $id): JsonResponse
    {
        $intentId = (string) $this->commands->dispatch(new PayPrintRequest(
            (int) $request->user()->id, $id, $request->msisdn(), $request->channel(), $request->paymentKey('print:'.$id),
        ));

        return response()->json(['data' => ['intent_id' => $intentId, 'status_url' => FeesResources::paymentUrl($intentId)]], 202);
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $this->commands->dispatch(new CancelPrintRequest((int) $request->user()->id, $id));

        return response()->json(['data' => FeesResources::printRequest($this->queries->ask(new GetMyPrintRequest((int) $request->user()->id, $id)))]);
    }
}
