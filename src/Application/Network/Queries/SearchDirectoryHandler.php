<?php

declare(strict_types=1);

namespace Application\Network\Queries;

use App\Models\User;
use Application\Network\Support\DirectoryReadModel;
use Application\Network\Support\MatchRanker;
use Application\Network\Support\ViewerStatus;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;

final class SearchDirectoryHandler
{
    private const PER_PAGE = 12;

    private const SORT_POOL = 300;

    private const TOTAL_TTL_SECONDS = 60;

    public function __construct(
        private readonly DirectoryReadModel $directory,
        private readonly MatchRanker $matches,
        private readonly ViewerStatus $viewers,
    ) {}

    public function __invoke(SearchDirectory $query): DirectoryPage
    {
        $standing = $this->viewers->requireNetworkAccess($query->viewerId);
        $viewer = User::query()->findOrFail($query->viewerId);
        $mine = $viewer->profile;

        $builder = $this->directory->applyFilters($this->directory->listedFor($viewer->id)->with('user'), $query->filters);
        $sort = $query->filters['sort'];

        if ($sort === 'match' && $mine !== null) {
            $pool = $builder->latest('member_profiles.updated_at')->limit(self::SORT_POOL)->get();
            $ranked = $this->matches->rank($viewer, $mine, $pool, 0);
            $paginator = new LengthAwarePaginator(
                $ranked->forPage($query->page, self::PER_PAGE)->values(),
                $ranked->count(),
                self::PER_PAGE,
                $query->page,
                ['path' => $query->path, 'query' => $query->queryParams],
            );
            $cards = $paginator->getCollection();
        } else {
            $builder = $sort === 'name'
                ? $builder->orderByRaw('LOWER(COALESCE(member_profiles.display_name, \'\'))')
                : $builder->latest('member_profiles.id');
            // The exact total semi-joins three tables over every listed member (~0.7-2 s at 200k);
            // it is cached per viewer and filter set for a minute, the page itself is always fresh.
            $total = (int) Cache::remember(
                'directory.total:'.$viewer->id.':'.md5((string) json_encode($query->filters)),
                self::TOTAL_TTL_SECONDS,
                fn (): int => (clone $builder)->toBase()->getCountForPagination(),
            );
            $paginator = new LengthAwarePaginator(
                $builder->forPage($query->page, self::PER_PAGE)->get(),
                $total,
                self::PER_PAGE,
                $query->page,
                ['path' => $query->path, 'query' => $query->queryParams],
            );
            $cards = $this->matches->decorate($viewer, $mine, $paginator->getCollection());
            $paginator->setCollection($cards);
        }

        $top = ! $query->hasActiveFilters && $paginator->currentPage() === 1 && $mine !== null
            ? $this->matches->suggestions($viewer, 3)
            : collect();

        return new DirectoryPage(
            cards: $cards,
            paginator: $paginator,
            top: $top,
            tierNames: $this->directory->tierNames(),
            company: $this->directory->companyVerified($cards->map(fn (array $c) => (int) $c['profile']->user_id)->all()),
            countries: $this->directory->countries(),
            viewer: $this->viewers->of($viewer, $standing),
        );
    }
}
