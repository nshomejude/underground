<?php

declare(strict_types=1);

namespace App\Http\Controllers\Network;

use App\Http\Controllers\Concerns\ReportsRuleViolations;
use App\Http\Controllers\Controller;
use Application\Network\Opportunities\Commands\AdvanceDealStage;
use Application\Network\Opportunities\Commands\CreateDeal;
use Application\Network\Opportunities\Queries\ListDeals;
use Application\Network\Opportunities\Queries\MyMatchmakingStats;
use Domain\Network\Opportunities\DealStage;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Interfaces\Http\Api\V1\Opportunities\OpportunityInput;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** The member's deal pipeline board and their own matchmaking stats. */
final class DealPagesController extends Controller
{
    use ReportsRuleViolations;

    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(Request $request): View
    {
        $me = (int) $request->user()->id;
        $deals = collect($this->queries->ask(new ListDeals($me, null, null, 100))['data']);

        return view('opportunities.deals', [
            'columns' => collect(DealStage::cases())->mapWithKeys(fn (DealStage $s) => [$s->value => $deals->where('stage', $s->value)->values()]),
            'stats' => $this->queries->ask(new MyMatchmakingStats($me, now()->subDays(89)->toDateString(), now()->toDateString())),
            'currencies' => (array) config('matchmaking.currencies'),
            'me' => $me,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $v = $request->validate(OpportunityInput::deal());

        try {
            $this->commands->dispatch(new CreateDeal(
                ownerId: (int) $request->user()->id,
                counterpartySlug: $v['member'],
                title: $v['title'],
                valueMinor: isset($v['value_minor']) ? (int) $v['value_minor'] : null,
                currency: $v['currency'] ?? (string) config('matchmaking.default_currency', 'XAF'),
                opportunityId: isset($v['opportunity_id']) ? (int) $v['opportunity_id'] : null,
                stage: $v['stage'] ?? DealStage::Lead->value,
            ));
        } catch (RuleViolation $e) {
            if ($e->status() === 404) {
                return back()->withInput()->withErrors(['member' => 'We could not find that member.']);
            }

            throw $this->asValidationError($e);
        }

        return redirect()->route('deals.index')->with('status', 'Deal logged.');
    }

    public function stage(Request $request, int $id): RedirectResponse
    {
        $v = $request->validate(OpportunityInput::stage());

        try {
            $this->commands->dispatch(new AdvanceDealStage(
                dealId: $id,
                actorId: (int) $request->user()->id,
                stage: $v['stage'],
                valueMinor: isset($v['value_minor']) ? (int) $v['value_minor'] : null,
                lostReason: $v['lost_reason'] ?? null,
            ));
        } catch (RuleViolation $e) {
            if ($e->status() === 404) {
                throw $e;
            }

            return back()->with('network_error', $e->getMessage());
        }

        return redirect()->route('deals.index')->with('status', 'Deal moved to '.$v['stage'].'.');
    }
}
