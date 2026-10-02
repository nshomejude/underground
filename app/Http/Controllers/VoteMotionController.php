<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\MotionRequest;
use App\Models\Motion;
use Application\Governance\Commands\CancelMotion;
use Application\Governance\Commands\CreateMotion;
use Application\Governance\Commands\PublishMotion;
use Application\Governance\Commands\UpdateMotion;
use Application\Governance\Queries\CanCreateMotion;
use Application\Governance\Queries\GetMotionForEdit;
use Domain\Governance\Exceptions\MotionRuleViolation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** Member side: opening, editing, publishing and withdrawing a motion. */
final class VoteMotionController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function create(Request $request): View
    {
        abort_unless($this->queries->ask(new CanCreateMotion($request->user()->id)), 403);

        return view('votes.create', ['motion' => new Motion([
            'kind' => 'decision', 'min_tier_rank' => 1, 'quorum' => 10, 'pass_threshold' => 50,
            'allow_change' => true, 'show_results' => 'after_close',
        ])]);
    }

    public function store(MotionRequest $request): RedirectResponse
    {
        try {
            $id = $this->commands->dispatch(new CreateMotion($request->user()->id, $request->motionData(), $request->wantsToPublish()));
        } catch (MotionRuleViolation $e) {
            return back()->withInput()->withErrors(['closes_at' => $e->getMessage()]);
        }

        return redirect()->route('votes.show', $id)->with('status', $request->wantsToPublish() ? 'The motion has been published.' : 'Draft saved.');
    }

    public function edit(Request $request, Motion $motion): View
    {
        try {
            $editable = $this->queries->ask(new GetMotionForEdit($motion->id, $request->user()->id));
        } catch (MotionRuleViolation $e) {
            abort($e->status(), $e->getMessage());
        }

        return view('votes.create', ['motion' => $editable]);
    }

    public function update(MotionRequest $request, Motion $motion): RedirectResponse
    {
        try {
            $this->commands->dispatch(new UpdateMotion($motion->id, $request->user()->id, $request->motionData(), $request->wantsToPublish()));
        } catch (MotionRuleViolation $e) {
            $this->abortWhenNotAllowed($e);

            return back()->withInput()->withErrors(['closes_at' => $e->getMessage()]);
        }

        return redirect()->route('votes.show', $motion)->with('status', 'Motion saved.');
    }

    public function publish(Request $request, Motion $motion): RedirectResponse
    {
        try {
            $this->commands->dispatch(new PublishMotion($motion->id, $request->user()->id));
        } catch (MotionRuleViolation $e) {
            $this->abortWhenNotAllowed($e);

            return back()->withErrors(['vote' => $e->getMessage()]);
        }

        return redirect()->route('votes.show', $motion)->with('status', 'The motion has been published.');
    }

    public function cancel(Request $request, Motion $motion): RedirectResponse
    {
        $request->validate(['reason' => ['nullable', 'string', 'max:300']]);

        try {
            $this->commands->dispatch(new CancelMotion($motion->id, $request->user()->id, $request->input('reason')));
        } catch (MotionRuleViolation $e) {
            $this->abortWhenNotAllowed($e);

            return back()->withErrors(['vote' => $e->getMessage()]);
        }

        return redirect()->route('votes.index')->with('status', 'The motion has been cancelled.');
    }

    /** Not yours / not visible: a plain 403 or 404. Everything else is shown back on the form. */
    private function abortWhenNotAllowed(MotionRuleViolation $e): void
    {
        if (in_array($e->status(), [403, 404], true)) {
            abort($e->status(), $e->getMessage());
        }
    }
}
