<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Application\Network\Queries\GetMemberProfile;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Shared\Bus\QueryBus;

final class NetworkMemberController extends Controller
{
    public function __construct(private readonly QueryBus $queries) {}

    public function show(Request $request, string $slug): View
    {
        $page = $this->queries->ask(new GetMemberProfile($request->user()->id, $slug));

        return view('network.show', [
            'profile' => $page->profile,
            'isSelf' => $page->isSelf,
            'relation' => $page->relation,
            'conversation' => $page->conversation,
            'tier' => $page->tier,
            'tierNames' => $page->tierNames,
            'companyVerified' => $page->companyVerified,
            'match' => $page->match,
            'shared' => $page->shared,
            'connections' => $page->connections,
            'connectionCount' => $page->connectionCount,
            'mutualIds' => $page->mutualIds,
            'mutualCount' => $page->mutualCount,
            'canConnect' => $page->canConnect,
        ]);
    }
}
