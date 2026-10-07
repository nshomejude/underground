<?php

declare(strict_types=1);

namespace Interfaces\Http\Proposals;

use App\Http\Controllers\Controller;
use Application\Governance\Proposals\Commands\CommentOnProposal;
use Application\Governance\Proposals\Commands\CreateProposal;
use Application\Governance\Proposals\Commands\ReportProposalComment;
use Application\Governance\Proposals\Commands\SubmitProposal;
use Application\Governance\Proposals\Commands\SupportProposal;
use Application\Governance\Proposals\Commands\UpdateProposal;
use Application\Governance\Proposals\Commands\WithdrawProposalSupport;
use Application\Governance\Proposals\Queries\GetProposal;
use Application\Governance\Proposals\Queries\ListProposalComments;
use Application\Governance\Proposals\Queries\ListProposals;
use Domain\Governance\Proposals\ProposalCategory;
use Domain\Governance\Proposals\ProposalStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** Member pages: browse, draft, submit, co-sign and discuss proposals. Same handlers as the API. */
final class ProposalController extends Controller
{
    use HandlesProposalViolations;

    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(ProposalStatus::values())],
            'category' => ['nullable', Rule::in(ProposalCategory::values())],
            'q' => ['nullable', 'string', 'max:100'],
            'mine' => ['nullable', 'boolean'],
            'before' => ['nullable', 'integer', 'min:1'],
        ]);

        $page = $this->queries->ask(new ListProposals($request->user()->id, [
            'status' => $filters['status'] ?? null, 'category' => $filters['category'] ?? null,
            'q' => $filters['q'] ?? null, 'mine' => $request->boolean('mine'),
        ], 20, isset($filters['before']) ? (int) $filters['before'] : null));

        return view('proposals.index', [
            'proposals' => $page['items'],
            'hasMore' => $page['hasMore'],
            'filters' => $filters,
            'statuses' => ProposalStatus::cases(),
            'categories' => ProposalCategory::values(),
        ]);
    }

    public function create(): View
    {
        return view('proposals.form', ['proposal' => null, 'categories' => ProposalCategory::values()]);
    }

    public function store(ProposalPayloadRequest $request): RedirectResponse
    {
        return $this->attempt(function () use ($request): RedirectResponse {
            $id = $this->commands->dispatch(new CreateProposal($request->user()->id, $request->proposalData(), $request->wantsToSubmit()));

            return redirect()->route('proposals.show', $id)->with('status', $request->wantsToSubmit() ? 'Proposal submitted to the membership.' : 'Draft saved.');
        });
    }

    public function show(Request $request, int $proposal): View
    {
        $detail = $this->visible(fn () => $this->queries->ask(new GetProposal($proposal, $request->user()->id)));
        $comments = $this->queries->ask(new ListProposalComments($proposal, $request->user()->id, 500))['items'];

        $threads = [];
        foreach ($comments as $c) {
            if ($c['parent_id'] === null) {
                $threads[$c['id']] = $c + ['replies' => []];
            } elseif (isset($threads[$c['parent_id']])) {
                $threads[$c['parent_id']]['replies'][] = $c;
            }
        }

        return view('proposals.show', ['proposal' => $detail, 'threads' => array_values($threads)]);
    }

    public function edit(Request $request, int $proposal): View
    {
        $detail = $this->visible(fn () => $this->queries->ask(new GetProposal($proposal, $request->user()->id)));
        abort_unless($detail['viewer']['can_edit'], 403);

        return view('proposals.form', [
            'proposal' => $detail,
            'categories' => ProposalCategory::values(),
        ]);
    }

    public function update(ProposalPayloadRequest $request, int $proposal): RedirectResponse
    {
        return $this->attempt(function () use ($request, $proposal): RedirectResponse {
            $this->commands->dispatch(new UpdateProposal($proposal, $request->user()->id, $request->proposalData(), $request->wantsToSubmit()));

            return redirect()->route('proposals.show', $proposal)->with('status', $request->wantsToSubmit() ? 'Proposal submitted to the membership.' : 'Changes saved.');
        });
    }

    public function submit(Request $request, int $proposal): RedirectResponse
    {
        return $this->attempt(function () use ($request, $proposal): RedirectResponse {
            $this->commands->dispatch(new SubmitProposal($proposal, $request->user()->id));

            return redirect()->route('proposals.show', $proposal)->with('status', 'Proposal submitted to the membership.');
        });
    }

    public function support(Request $request, int $proposal): RedirectResponse
    {
        return $this->attempt(function () use ($request, $proposal): RedirectResponse {
            $this->commands->dispatch(new SupportProposal($proposal, $request->user()->id));

            return redirect()->route('proposals.show', $proposal)->with('status', 'Thank you: your co-signature was recorded.');
        });
    }

    public function withdrawSupport(Request $request, int $proposal): RedirectResponse
    {
        return $this->attempt(function () use ($request, $proposal): RedirectResponse {
            $this->commands->dispatch(new WithdrawProposalSupport($proposal, $request->user()->id));

            return redirect()->route('proposals.show', $proposal)->with('status', 'Your co-signature was withdrawn.');
        });
    }

    public function comment(Request $request, int $proposal): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:2000'], 'parent_id' => ['nullable', 'integer', 'min:1']]);

        return $this->attempt(function () use ($request, $proposal, $data): RedirectResponse {
            $this->commands->dispatch(new CommentOnProposal($proposal, $request->user()->id, $data['body'], isset($data['parent_id']) ? (int) $data['parent_id'] : null));

            return redirect()->to(route('proposals.show', $proposal).'#discussion')->with('status', 'Comment posted.');
        }, 'body');
    }

    public function report(Request $request, int $proposal, int $comment): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        return $this->attempt(function () use ($request, $proposal, $comment, $data): RedirectResponse {
            $this->commands->dispatch(new ReportProposalComment($proposal, $comment, $request->user()->id, $data['reason'] ?? null));

            return redirect()->to(route('proposals.show', $proposal).'#discussion')->with('status', 'Thank you. The moderators will review that comment.');
        });
    }
}
