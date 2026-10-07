<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\MotionVoteRequest;
use App\Models\Motion;
use Application\Governance\Commands\CastVote;
use Application\Governance\Commands\CloseDueMotions;
use Application\Governance\Commands\CloseMotionIfDue;
use Application\Governance\Queries\GetMotion;
use Application\Governance\Queries\ListMotionsForMember;
use Application\Governance\Proposals\Queries\ProposalForMotion;
use Domain\Governance\Exceptions\MotionRuleViolation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** Member side of internal voting: list, read, cast. */
final class VoteController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(Request $request): View
    {
        $this->commands->dispatch(new CloseDueMotions);

        return view('votes.index', $this->queries->ask(new ListMotionsForMember($request->user()->id))->toViewData());
    }

    public function show(Request $request, Motion $motion): View
    {
        $this->commands->dispatch(new CloseMotionIfDue($motion->id));

        try {
            $detail = $this->queries->ask(new GetMotion($motion->id, $request->user()->id, max(1, $request->integer('page', 1))));
        } catch (MotionRuleViolation $e) {
            abort($e->status(), $e->getMessage());
        }

        return view('votes.show', $detail->toViewData() + [
            'originProposal' => $this->queries->ask(new ProposalForMotion($motion->id)),
        ]);
    }

    public function cast(MotionVoteRequest $request, Motion $motion): RedirectResponse
    {
        try {
            $this->commands->dispatch(new CastVote($motion->id, $request->user()->id, (string) $request->input('choice'), $request->input('comment')));
        } catch (MotionRuleViolation $e) {
            return redirect()->route('votes.show', $motion)->withErrors(['vote' => $e->getMessage()]);
        }

        return redirect()->route('votes.show', $motion)->with('status', 'Your vote has been recorded. Thank you.');
    }
}
