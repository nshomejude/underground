<?php

declare(strict_types=1);

namespace Interfaces\Http\Proposals;

use App\Http\Controllers\Controller;
use Application\Governance\Proposals\Commands\ModerateProposalComment;
use Application\Governance\Proposals\Commands\PromoteProposal;
use Application\Governance\Proposals\Commands\ReviewProposal;
use Application\Governance\Proposals\Queries\GetProposalAdmin;
use Application\Governance\Proposals\Queries\ListProposalsAdmin;
use Domain\Governance\Exceptions\MotionRuleViolation;
use Domain\Governance\Proposals\ProposalCategory;
use Domain\Governance\Proposals\ProposalStatus;
use Domain\Governance\Proposals\ReviewDecision;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** /admin/proposals: the secretariat review queue, decisions with reasons, promotion to a motion and moderation. */
final class ProposalAdminController extends Controller
{
    use HandlesProposalViolations;

    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->only(['status', 'category', 'q']);

        return view('admin.proposals.index', [
            'proposals' => $this->queries->ask(new ListProposalsAdmin($request->user()->id, $filters))->withQueryString(),
            'filters' => $filters,
            'statuses' => array_filter(ProposalStatus::cases(), fn (ProposalStatus $s) => $s !== ProposalStatus::Draft),
            'categories' => ProposalCategory::values(),
        ]);
    }

    public function show(Request $request, int $proposal): View
    {
        return view('admin.proposals.show', $this->visible(fn () => $this->queries->ask(new GetProposalAdmin($proposal, $request->user()->id))));
    }

    public function review(Request $request, int $proposal): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(ReviewDecision::values())],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);

        return $this->attempt(function () use ($request, $proposal, $data): RedirectResponse {
            $this->commands->dispatch(new ReviewProposal($proposal, $request->user()->id, $data['decision'], $data['reason'] ?? null));

            return redirect()->route('admin.proposals.show', $proposal)->with('status', 'Decision recorded and the author notified.');
        }, 'reason');
    }

    public function promote(Request $request, int $proposal): RedirectResponse
    {
        $data = $request->validate([
            'closes_at' => ['required', 'date', 'after:now'],
            'opens_at' => ['nullable', 'date', 'before:closes_at'],
            'quorum' => ['required', 'integer', 'min:1', 'max:100000'],
            'min_tier_rank' => ['required', 'integer', 'min:1', 'max:3'],
            'pass_threshold' => ['nullable', 'numeric', 'min:50', 'max:100'],
            'publish' => ['nullable', 'boolean'],
        ]);

        try {
            return $this->attempt(function () use ($request, $proposal, $data): RedirectResponse {
                $motionId = $this->commands->dispatch(new PromoteProposal($proposal, $request->user()->id, [
                    'closes_at' => $data['closes_at'], 'opens_at' => $data['opens_at'] ?? null,
                    'quorum' => (int) $data['quorum'], 'min_tier_rank' => (int) $data['min_tier_rank'],
                    'pass_threshold' => isset($data['pass_threshold']) ? (float) $data['pass_threshold'] : null,
                ], $request->boolean('publish')));

                return redirect()->route('admin.motions.show', $motionId)->with('status', 'Proposal put to the vote as a motion.');
            }, 'closes_at');
        } catch (MotionRuleViolation $e) {
            return back()->withInput()->withErrors(['closes_at' => $e->getMessage()]);
        }
    }

    public function moderate(Request $request, int $proposal, int $comment): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['hide', 'restore'])], 'reason' => ['nullable', 'string', 'max:300']]);

        return $this->attempt(function () use ($request, $proposal, $comment, $data): RedirectResponse {
            $this->commands->dispatch(new ModerateProposalComment($proposal, $comment, $request->user()->id, $data['action'] === 'hide', $data['reason'] ?? null));

            return redirect()->to(route('admin.proposals.show', $proposal).'#comments')->with('status', $data['action'] === 'hide' ? 'Comment hidden.' : 'Comment restored.');
        }, 'moderation');
    }
}
