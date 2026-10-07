<?php

declare(strict_types=1);

namespace Interfaces\Http\Web\Benefits;

use Application\Benefits\Commands\ClaimBenefit;
use Application\Benefits\Queries\GetBenefit;
use Application\Benefits\Queries\ListBenefits;
use Application\Benefits\Queries\ListMyVouchers;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** Member pages: /benefits, /benefits/{slug} (+ claim) and /account/benefits. Same handlers as the API. */
final class MemberBenefitsController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(Request $request): View
    {
        $category = $request->validate(['category' => ['nullable', 'string', 'max:64'], 'cursor' => ['nullable', 'string', 'max:200']]);
        $page = $this->queries->ask(new ListBenefits((int) $request->user()->id, $category['category'] ?? null, $category['cursor'] ?? null, 24));

        return view('benefits.index', ['benefits' => $page['data'], 'meta' => $page['meta'], 'category' => $category['category'] ?? null]);
    }

    public function show(Request $request, string $slug): View
    {
        return view('benefits.show', ['benefit' => $this->queries->ask(new GetBenefit((int) $request->user()->id, $slug))]);
    }

    public function claim(Request $request, string $slug): RedirectResponse
    {
        $benefit = $this->queries->ask(new GetBenefit((int) $request->user()->id, $slug));

        try {
            $this->commands->dispatch(new ClaimBenefit((int) $benefit['id'], (int) $request->user()->id));
        } catch (RuleViolation $violation) {
            if ($violation->status() === 404) {
                throw $violation;
            }

            return back()->with('benefit_error', $violation->getMessage());
        }

        return redirect()->route('account.benefits')->with('status', 'Your voucher is ready. Show the code to '.$benefit['partner']['name'].'.');
    }

    public function account(Request $request): View
    {
        $cursor = $request->validate(['cursor' => ['nullable', 'string', 'max:200']])['cursor'] ?? null;
        $page = $this->queries->ask(new ListMyVouchers((int) $request->user()->id, $cursor, 25));

        return view('benefits.account', ['vouchers' => $page['data'], 'meta' => $page['meta']]);
    }
}
