<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Benefits;

use Application\Benefits\Commands\ClaimBenefit;
use Application\Benefits\Commands\RedeemVoucher;
use Application\Benefits\Queries\GetBenefit;
use Application\Benefits\Queries\ListBenefits;
use Application\Benefits\Queries\ListMyVouchers;
use Application\Benefits\Support\BenefitPresenter;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Infrastructure\Benefits\Models\Voucher;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** /api/v1/benefits and /api/v1/vouchers: the member catalogue, claims, and partner redemption. */
final class BenefitController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $v = $request->validate([
            'cursor' => ['nullable', 'string', 'max:200'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'category' => ['nullable', 'string', 'max:64'],
        ]);

        return response()->json($this->queries->ask(new ListBenefits(
            (int) $request->user()->id, $v['category'] ?? null, $v['cursor'] ?? null, isset($v['limit']) ? (int) $v['limit'] : null, withinTier: true,
        )));
    }

    public function show(Request $request, string $benefit): JsonResponse
    {
        return response()->json(['data' => $this->queries->ask(new GetBenefit((int) $request->user()->id, $benefit))]);
    }

    public function claim(Request $request, int $benefit): JsonResponse
    {
        $id = $this->commands->dispatch(new ClaimBenefit($benefit, (int) $request->user()->id));

        return response()->json(['data' => $this->voucher($id)], 201);
    }

    public function vouchers(Request $request): JsonResponse
    {
        $v = $request->validate([
            'cursor' => ['nullable', 'string', 'max:200'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return response()->json($this->queries->ask(new ListMyVouchers(
            (int) $request->user()->id, $v['cursor'] ?? null, isset($v['limit']) ? (int) $v['limit'] : null,
        )));
    }

    public function redeem(Request $request): JsonResponse
    {
        $v = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        $id = $this->commands->dispatch(new RedeemVoucher($v['code'], (int) $request->user()->id, $v['note'] ?? null));
        $voucher = Voucher::query()->with('benefit.partner')->findOrFail($id);

        // The partner sees the redemption outcome, not the member's identity.
        return response()->json(['data' => [
            'id' => $voucher->id,
            'code' => $voucher->code,
            'status' => $voucher->displayStatus(),
            'benefit' => ['id' => $voucher->benefit->id, 'title' => $voucher->benefit->title],
            'redeemed_at' => $voucher->redeemed_at?->toIso8601String(),
        ]]);
    }

    /** @return array<string, mixed> */
    private function voucher(int $id): array
    {
        $voucher = Voucher::query()->with('benefit.partner')->find($id) ?? throw RuleViolation::notFound();

        return BenefitPresenter::voucher($voucher);
    }
}
