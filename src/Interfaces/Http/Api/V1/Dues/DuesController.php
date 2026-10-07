<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Dues;

use Application\Dues\Commands\PayDuesInvoice;
use Application\Dues\Queries\GetMyDuesInvoice;
use Application\Dues\Queries\ListMyDuesInvoices;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Infrastructure\Persistence\Eloquent\Dues\DuesInvoiceRecord;
use Interfaces\Http\Api\V1\Requests\PageRequest;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** The key owner's dues invoices. */
final class DuesController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(PageRequest $request): JsonResponse
    {
        $page = $this->queries->ask(new ListMyDuesInvoices($request->user()->id, $request->cursorValue(), $request->limitValue()));

        return response()->json([
            'data' => array_map(fn (DuesInvoiceRecord $i) => DuesResources::invoice($i), $page['data']),
            'meta' => $page['meta'],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => DuesResources::invoice($this->queries->ask(new GetMyDuesInvoice($request->user()->id, $id)))]);
    }

    public function pay(PayRequest $request, int $id): JsonResponse
    {
        $intentId = (string) $this->commands->dispatch(new PayDuesInvoice(
            userId: $request->user()->id,
            invoiceId: $id,
            msisdn: $request->msisdn(),
            channel: $request->channel(),
            idempotencyKey: $request->paymentKey('dues:'.$id),
        ));

        return response()->json(['data' => ['intent_id' => $intentId, 'status_url' => DuesResources::paymentUrl($intentId)]], 202);
    }
}
