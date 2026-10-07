<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Controllers;

use App\Models\MemberProfile;
use Application\Network\Queries\GetMatches;
use Application\Network\Queries\GetMemberProfile;
use Application\Network\Queries\ListDirectoryMembers;
use Application\Network\Support\ProfilePresenter;
use Domain\Network\Opportunities\ScoreBand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Interfaces\Http\Api\V1\Network\Resources;
use Interfaces\Http\Api\V1\Requests\PageRequest;
use Shared\Bus\QueryBus;

/** The member directory: browse listed members, open one, and see suggested matches. */
final class DirectoryController extends Controller
{
    public function __construct(
        private readonly QueryBus $queries,
        private readonly ProfilePresenter $presenter,
        private readonly ScoreBand $bands,
    ) {}

    public function index(PageRequest $request): JsonResponse
    {
        $page = $this->queries->ask(new ListDirectoryMembers(
            $request->user()->id,
            $request->directoryFilters(),
            $request->cursorValue(),
            $request->limitValue(),
        ));

        return response()->json([
            'data' => array_map(fn (MemberProfile $p) => Resources::member($this->presenter->publicPayload($p)), $page['data']),
            'meta' => $page['meta'],
        ]);
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $page = $this->queries->ask(new GetMemberProfile($request->user()->id, $slug));

        return response()->json(['data' => Resources::member($this->presenter->publicPayload($page->profile)) + [
            'relation' => $page->relation['state'],
            'is_self' => $page->isSelf,
            'match' => $page->match,
            'shared_sectors' => $page->shared,
        ]]);
    }

    public function matches(Request $request): JsonResponse
    {
        $limit = max(1, min(50, (int) $request->query('limit', 12)));
        $page = $this->queries->ask(new GetMatches($request->user()->id, $limit, 'api'));

        return response()->json(['data' => $page->cards->map(fn (array $card) => [
            'member' => Resources::member($this->presenter->publicPayload($card['profile'])),
            'score' => $card['score'],
            'band' => $this->bands->of($card['score']),
            'reasons' => $card['reasons'],
        ])->all()]);
    }
}
