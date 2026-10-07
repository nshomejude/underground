<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\MembershipPlan;
use Application\Plans\Commands\StartPlanCheckout;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Interfaces\Http\Api\V1\Dues\DuesResources;
use Interfaces\Http\Api\V1\Dues\PayRequest;
use Shared\Bus\CommandBus;

/** Buy or renew a plan online (XAF, mobile money). */
final class PlanCheckoutController extends Controller
{
    public function __construct(private readonly CommandBus $commands) {}

    public function show(int $plan): View
    {
        $model = MembershipPlan::query()->where('is_active', true)->findOrFail($plan);

        return view('plans.checkout', ['plan' => $model]);
    }

    public function store(PayRequest $request, int $plan): RedirectResponse
    {
        try {
            $intentId = (string) $this->commands->dispatch(new StartPlanCheckout(
                userId: $request->user()->id,
                planId: $plan,
                msisdn: $request->msisdn(),
                channel: $request->channel(),
                idempotencyKey: $request->paymentKey('plan:'.$plan),
            ));
        } catch (RuleViolation $violation) {
            if ($violation->status() === 404) {
                abort(404);
            }

            return redirect()->route('plans.checkout', $plan)->withErrors([$violation->field() ?? 'msisdn' => $violation->getMessage()]);
        }

        return redirect()->to(DuesResources::paymentUrl($intentId));
    }
}
