<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\MotionRequest;
use App\Models\Motion;
use Application\Governance\Commands\CancelMotion;
use Application\Governance\Commands\CloseDueMotions;
use Application\Governance\Commands\CloseMotionEarly;
use Application\Governance\Commands\CloseMotionIfDue;
use Application\Governance\Commands\CreateMotion;
use Application\Governance\Proposals\Queries\ProposalForMotion;
use Application\Governance\Queries\ExportMotions;
use Application\Governance\Queries\GetMotionAdmin;
use Application\Governance\Queries\ListMotionsAdmin;
use Domain\Governance\Exceptions\MotionRuleViolation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class MotionAdminController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(Request $request): View
    {
        $this->commands->dispatch(new CloseDueMotions);

        return view('admin.motions.index', [
            'motions' => $this->queries->ask(new ListMotionsAdmin($request->only(['status', 'kind', 'q'])))->withQueryString(),
            'filters' => $request->only(['status', 'kind', 'q']),
            'statuses' => [Motion::DRAFT, Motion::OPEN, Motion::PASSED, Motion::REJECTED, Motion::CLOSED, Motion::CANCELLED],
        ]);
    }

    public function create(): View
    {
        return view('admin.motions.create', ['motion' => new Motion([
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

        return redirect()->route('admin.motions.show', $id)->with('status', 'Motion saved.');
    }

    public function show(Request $request, Motion $motion): View
    {
        $this->commands->dispatch(new CloseMotionIfDue($motion->id));

        return view('admin.motions.show', $this->queries->ask(new GetMotionAdmin($motion->id, $request->user()->id, max(1, $request->integer('page', 1))))->toViewData() + [
            'originProposal' => $this->queries->ask(new ProposalForMotion($motion->id)),
        ]);
    }

    public function cancel(Request $request, Motion $motion): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300']]);

        try {
            $this->commands->dispatch(new CancelMotion($motion->id, $request->user()->id, $data['reason']));
        } catch (MotionRuleViolation $e) {
            return back()->withErrors(['reason' => $e->getMessage()]);
        }

        return redirect()->route('admin.motions.show', $motion)->with('status', 'Motion cancelled.');
    }

    public function close(Request $request, Motion $motion): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300']]);

        try {
            $this->commands->dispatch(new CloseMotionEarly($motion->id, $request->user()->id, $data['reason']));
        } catch (MotionRuleViolation $e) {
            return back()->withErrors(['reason' => $e->getMessage()]);
        }

        return redirect()->route('admin.motions.show', $motion)->with('status', 'Motion closed and the result recorded.');
    }

    /** Result summary only: never individual votes. */
    public function export(Request $request): StreamedResponse
    {
        $this->commands->dispatch(new CloseDueMotions);
        $motions = $this->queries->ask(new ExportMotions($request->only(['status', 'kind', 'q'])));

        return response()->streamDownload(function () use ($motions): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['ID', 'Title', 'Kind', 'Status', 'Outcome', 'Minimum tier', 'Anonymous', 'Weighted', 'Quorum', 'Threshold %', 'Voters', 'Counts', 'Opens', 'Closes', 'Closed at']);
            foreach ($motions as $m) {
                $counts = collect($m->result['counts'] ?? [])->map(fn ($n, $c) => $c.': '.$n)->implode('; ');
                fputcsv($out, [
                    $m->id, $this->safe($m->title), $m->kind, $m->status, $m->outcome, $m->tierLabel(),
                    $m->anonymous ? 'yes' : 'no', $m->weighted ? 'yes' : 'no', $m->quorum,
                    $m->isDecision() ? $m->pass_threshold : '', $m->votes_count, $this->safe($counts),
                    $m->opens_at?->toDateTimeString(), $m->closes_at?->toDateTimeString(), $m->closed_at?->toDateTimeString(),
                ]);
            }
            fclose($out);
        }, 'motions-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv']);
    }

    /** Neutralise spreadsheet formula injection. */
    private function safe(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
