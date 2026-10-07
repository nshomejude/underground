<?php

declare(strict_types=1);

namespace App\Http\Controllers\Network;

use App\Http\Controllers\Concerns\ReportsRuleViolations;
use App\Http\Controllers\Controller;
use Application\Network\Opportunities\Commands\ChangeOpportunityStatus;
use Application\Network\Opportunities\Commands\CreateOpportunity;
use Application\Network\Opportunities\Commands\DecideOpportunityResponse;
use Application\Network\Opportunities\Commands\RateMatch;
use Application\Network\Opportunities\Commands\RespondToOpportunity;
use Application\Network\Opportunities\Queries\GetMatchedOpportunities;
use Application\Network\Opportunities\Queries\GetOpportunity;
use Application\Network\Opportunities\Queries\GetOpportunityMatches;
use Application\Network\Opportunities\Queries\ListOpportunities;
use Application\Network\Opportunities\Queries\ListOpportunityResponses;
use Domain\Network\Opportunities\OpportunityType;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Interfaces\Http\Api\V1\Opportunities\OpportunityInput;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** Member pages for B2B opportunities. Same commands and queries as the API. */
final class OpportunityPagesController extends Controller
{
    use ReportsRuleViolations;

    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(Request $request): View
    {
        $f = $request->validate([
            'type' => ['nullable', Rule::in(OpportunityType::values())],
            'sector' => ['nullable', Rule::in(array_keys((array) config('network.sectors')))],
            'cursor' => ['nullable', 'string', 'max:200'],
        ]);
        $me = (int) $request->user()->id;

        return view('opportunities.index', [
            'mine' => $this->queries->ask(new ListOpportunities($me, ['mine' => true], null, 50))['data'],
            'matched' => $this->queries->ask(new GetMatchedOpportunities($me, 6, 'opportunity_feed')),
            'browse' => $this->queries->ask(new ListOpportunities($me, array_filter([
                'type' => $f['type'] ?? null,
                'sector' => isset($f['sector']) ? [$f['sector']] : null,
            ]), $f['cursor'] ?? null, 20)),
            'filters' => $f,
            'types' => OpportunityType::cases(),
            'sectors' => (array) config('network.sectors'),
            'roles' => (array) config('network.supply_chain_roles'),
            'currencies' => (array) config('matchmaking.currencies'),
            'me' => $me,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $v = $request->validate(OpportunityInput::opportunity());

        try {
            $id = $this->commands->dispatch(new CreateOpportunity(
                memberId: (int) $request->user()->id,
                type: $v['type'],
                title: $v['title'],
                description: $v['description'],
                sectors: $v['sectors'],
                wantedRoles: $v['wanted_roles'] ?? [],
                region: $v['region'] ?? null,
                valueMinMinor: isset($v['value_min_minor']) ? (int) $v['value_min_minor'] : null,
                valueMaxMinor: isset($v['value_max_minor']) ? (int) $v['value_max_minor'] : null,
                currency: $v['currency'] ?? (string) config('matchmaking.default_currency', 'XAF'),
                deadline: $v['deadline'] ?? null,
                visibility: $v['visibility'] ?? 'members',
            ));
        } catch (RuleViolation $e) {
            throw $this->asValidationError($e);
        }

        return redirect()->route('opportunities.show', $id)->with('status', 'Opportunity posted.');
    }

    public function show(Request $request, int $id): View
    {
        $me = (int) $request->user()->id;
        $page = $this->queries->ask(new GetOpportunity($me, $id));

        return view('opportunities.show', $page + [
            'matches' => $page['is_owner'] ? $this->queries->ask(new GetOpportunityMatches($me, $id, 12)) : collect(),
            'responses' => $page['is_owner'] ? $this->queries->ask(new ListOpportunityResponses($me, $id, null, 100))['data'] : [],
            'sectors' => (array) config('network.sectors'),
            'roles' => (array) config('network.supply_chain_roles'),
        ]);
    }

    public function respond(Request $request, int $id): RedirectResponse
    {
        $v = $request->validate(OpportunityInput::respond());

        try {
            $this->commands->dispatch(new RespondToOpportunity($id, (int) $request->user()->id, $v['message']));
        } catch (RuleViolation $e) {
            if ($e->status() === 404) {
                throw $e;
            }

            return back()->withInput()->with('network_error', $e->getMessage());
        }

        return redirect()->route('opportunities.show', $id)->with('status', 'Your interest was sent.');
    }

    public function status(Request $request, int $id): RedirectResponse
    {
        $v = $request->validate(['status' => ['required', Rule::in(['closed', 'withdrawn'])]]);
        $this->commands->dispatch(new ChangeOpportunityStatus($id, (int) $request->user()->id, $v['status']));

        return redirect()->route('opportunities.show', $id)->with('status', 'Opportunity '.$v['status'].'.');
    }

    public function decide(Request $request, int $id, int $responseId): RedirectResponse
    {
        $v = $request->validate(['action' => ['required', 'in:accept,decline']]);

        try {
            $dealId = $this->commands->dispatch(new DecideOpportunityResponse($id, $responseId, (int) $request->user()->id, $v['action'] === 'accept'));
        } catch (RuleViolation $e) {
            if ($e->status() === 404) {
                throw $e;
            }

            return back()->with('network_error', $e->getMessage());
        }

        return $dealId !== null
            ? redirect()->route('deals.index')->with('status', 'Response accepted. A deal was added to your pipeline.')
            : back()->with('status', 'Response declined.');
    }

    public function feedback(Request $request): RedirectResponse
    {
        $v = $request->validate(OpportunityInput::feedback());

        $this->commands->dispatch(new RateMatch(
            raterId: (int) $request->user()->id,
            subjectType: $v['subject_type'],
            subject: (string) $v['subject'],
            useful: (bool) $v['useful'],
            reasons: $v['reasons'] ?? [],
        ));

        return back()->with('status', 'Thanks, your feedback improves future matches.');
    }
}
