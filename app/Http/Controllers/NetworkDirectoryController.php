<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\NetworkDirectoryRequest;
use Application\Network\Queries\GetMatches;
use Application\Network\Queries\SearchDirectory;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Shared\Bus\QueryBus;

final class NetworkDirectoryController extends Controller
{
    public function __construct(private readonly QueryBus $queries) {}

    public function index(NetworkDirectoryRequest $request): View
    {
        $page = $this->queries->ask(new SearchDirectory(
            viewerId: $request->user()->id,
            filters: $request->filters(),
            hasActiveFilters: $request->hasActiveFilters(),
            page: LengthAwarePaginator::resolveCurrentPage(),
            path: $request->url(),
            queryParams: $request->query(),
        ));

        return view('network.index', [
            'cards' => $page->cards,
            'paginator' => $page->paginator,
            'filters' => $request->filters(),
            'active' => $request->hasActiveFilters(),
            'top' => $page->top,
            'tierNames' => $page->tierNames,
            'company' => $page->company,
            'countries' => $page->countries,
            'viewer' => $page->viewer,
        ]);
    }

    public function matches(NetworkDirectoryRequest $request): View
    {
        $page = $this->queries->ask(new GetMatches($request->user()->id, 24));

        return view('network.matches', [
            'cards' => $page->cards,
            'tierNames' => $page->tierNames,
            'company' => $page->company,
            'viewer' => $page->viewer,
        ]);
    }
}
