<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Fees;

use Application\Fees\Commands\AdvancePrintRequest;
use Application\Fees\Commands\SaveFeePrice;
use Application\Fees\Commands\SaveTierFees;
use Application\Fees\Queries\ListPrintRequests;
use Application\Fees\Support\FeeSchedule;
use Application\Fees\Support\FeesGuard;
use Domain\Fees\PrintDocument;
use Domain\Fees\PrintRequestStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Infrastructure\Persistence\Eloquent\Fees\PrintRequestRecord;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** Staff fee management and fulfilment queue over the API (the key owner must be an admin). */
final class FeesAdminApiController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
        private readonly FeeSchedule $fees,
        private readonly FeesGuard $guard,
    ) {}

    public function fees(Request $request): JsonResponse
    {
        $this->guard->assertAdmin((int) $request->user()->id);

        return response()->json(['data' => ['tiers' => $this->fees->tiers(), 'printing' => $this->fees->printing()]]);
    }

    public function saveTier(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate([
            'registration_fee_minor' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'membership_fee_minor' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
        ]);
        $this->commands->dispatch(new SaveTierFees(
            (int) $request->user()->id, $slug, (int) $data['registration_fee_minor'],
            isset($data['membership_fee_minor']) ? (int) $data['membership_fee_minor'] : null,
            (int) ($data['year'] ?? now()->year),
        ));

        return response()->json(['data' => ['tiers' => $this->fees->tiers((int) ($data['year'] ?? now()->year))]]);
    }

    public function savePrice(Request $request, string $code): JsonResponse
    {
        $data = $request->validate(['amount_minor' => ['required', 'integer', 'min:1', 'max:100000000']]);
        $this->commands->dispatch(new SaveFeePrice((int) $request->user()->id, $code, (int) $data['amount_minor']));

        return response()->json(['data' => ['printing' => $this->fees->printing()]]);
    }

    public function queue(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(array_column(PrintRequestStatus::cases(), 'value'))],
            'document' => ['nullable', Rule::in(array_column(PrintDocument::cases(), 'value'))],
            'delivery_method' => ['nullable', Rule::in(['pickup', 'delivery'])],
            'cursor' => ['nullable', 'string', 'max:200'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $page = $this->queries->ask(new ListPrintRequests(
            (int) $request->user()->id, $data['status'] ?? null, $data['document'] ?? null, $data['delivery_method'] ?? null,
            $data['cursor'] ?? null, (int) ($data['limit'] ?? 50),
        ));

        return response()->json([
            'data' => array_map(static fn (PrintRequestRecord $r): array => FeesResources::printRequest($r, true), $page['data']),
            'meta' => $page['meta'],
        ]);
    }

    public function advance(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(PrintRequestStatus::ADMIN_TARGETS)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $this->commands->dispatch(new AdvancePrintRequest((int) $request->user()->id, $id, $data['status'], $data['note'] ?? null));

        return response()->json(['data' => FeesResources::printRequest(PrintRequestRecord::query()->findOrFail($id), true)]);
    }
}
