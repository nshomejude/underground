<?php

declare(strict_types=1);

namespace Interfaces\Http\Proposals\Api;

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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Interfaces\Http\Api\V1\Support\Paging;
use Interfaces\Http\Proposals\ProposalPayloadRequest;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** /api/v1/proposals: thin adapter over the proposal commands and queries. */
final class ProposalApiController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(ProposalStatus::values())],
            'category' => ['nullable', Rule::in(ProposalCategory::values())],
            'sector' => ['nullable', 'string', 'max:80'],
            'q' => ['nullable', 'string', 'max:100'],
            'mine' => ['nullable', 'boolean'],
            'supported' => ['nullable', 'boolean'],
        ]);
        $filters['mine'] = $request->boolean('mine');
        $filters['supported'] = $request->boolean('supported');

        $limit = Paging::limit($request);
        $page = $this->queries->ask(new ListProposals($request->user()->id, $filters, $limit, Paging::cursor($request)));

        return response()->json(Paging::envelope($page['items'], $limit, $page['hasMore']));
    }

    public function show(Request $request, string $proposal): JsonResponse
    {
        return response()->json(['data' => $this->detail((int) $proposal, $request->user()->id)]);
    }

    public function store(ProposalPayloadRequest $request): JsonResponse
    {
        $id = (int) $this->commands->dispatch(new CreateProposal($request->user()->id, $request->proposalData(), $request->wantsToSubmit()));

        return response()->json(['data' => $this->detail($id, $request->user()->id)], 201, ['Location' => url("/api/v1/proposals/{$id}")]);
    }

    public function update(ProposalPayloadRequest $request, string $proposal): JsonResponse
    {
        $this->commands->dispatch(new UpdateProposal((int) $proposal, $request->user()->id, $request->proposalData(), $request->wantsToSubmit()));

        return response()->json(['data' => $this->detail((int) $proposal, $request->user()->id)]);
    }

    public function submit(Request $request, string $proposal): JsonResponse
    {
        $this->commands->dispatch(new SubmitProposal((int) $proposal, $request->user()->id));

        return response()->json(['data' => $this->detail((int) $proposal, $request->user()->id)]);
    }

    public function support(Request $request, string $proposal): JsonResponse
    {
        $this->commands->dispatch(new SupportProposal((int) $proposal, $request->user()->id));

        return response()->json(['data' => $this->detail((int) $proposal, $request->user()->id)]);
    }

    public function withdrawSupport(Request $request, string $proposal): JsonResponse
    {
        $this->commands->dispatch(new WithdrawProposalSupport((int) $proposal, $request->user()->id));

        return response()->json(['data' => $this->detail((int) $proposal, $request->user()->id)]);
    }

    public function comments(Request $request, string $proposal): JsonResponse
    {
        $limit = Paging::limit($request);
        $page = $this->queries->ask(new ListProposalComments((int) $proposal, $request->user()->id, $limit, Paging::cursor($request)));

        return response()->json(Paging::envelope($page['items'], $limit, $page['hasMore']));
    }

    public function comment(Request $request, string $proposal): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'parent_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $id = (int) $this->commands->dispatch(new CommentOnProposal((int) $proposal, $request->user()->id, $data['body'], isset($data['parent_id']) ? (int) $data['parent_id'] : null));

        return response()->json(['data' => ['id' => $id]], 201);
    }

    public function report(Request $request, string $proposal, string $comment): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        $this->commands->dispatch(new ReportProposalComment((int) $proposal, (int) $comment, $request->user()->id, $data['reason'] ?? null));

        return response()->json(['data' => ['reported' => true]], 202);
    }

    /** @return array<string, mixed> */
    private function detail(int $proposalId, int $viewerId): array
    {
        return $this->queries->ask(new GetProposal($proposalId, $viewerId));
    }
}
