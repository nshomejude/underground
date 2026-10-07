<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\MemberAccess;
use Application\Companies\Queries\SearchCompanies;
use Application\Companies\Support\CompanyFilters;
use Application\Content\Queries\ListSectors;
use Application\Insights\Queries\ListInsights;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Shared\Bus\QueryBus;

/**
 * Header search: sectors and news for everyone, member companies only for approved members
 * (the company registry itself is members-only, so search never widens that audience).
 */
final class SiteSearchController extends Controller
{
    public function __construct(
        private readonly ListSectors $sectors,
        private readonly ListInsights $insights,
        private readonly QueryBus $queries,
        private readonly MemberAccess $access,
    ) {}

    public function __invoke(Request $request): View
    {
        $q = trim((string) ($request->validate(['q' => ['nullable', 'string', 'max:120']])['q'] ?? ''));
        $ready = mb_strlen($q) >= 2;
        $user = $request->user();
        $member = $user !== null && $this->access->canUseNetwork($user);

        $sectors = $news = $companies = [];

        if ($ready) {
            $match = static fn (string ...$fields): bool => collect($fields)->contains(static fn (string $f): bool => Str::contains($f, $q, ignoreCase: true));

            foreach (($this->sectors)() as $s) {
                if ($match($s->name, $s->summary)) {
                    $sectors[] = ['title' => $s->name, 'text' => $s->summary, 'url' => route('sectors.show', $s->slug->value)];
                }
            }

            foreach (($this->insights)() as $i) {
                if ($match($i->title, $i->excerpt, $i->category)) {
                    $news[] = ['title' => $i->title, 'text' => $i->category.' · '.$i->excerpt, 'url' => route('insights.show', $i->slug->value)];
                }
            }

            if ($member) {
                $page = $this->queries->ask(new SearchCompanies(CompanyFilters::fromArray(['q' => $q]), null, 12));
                foreach ($page['data'] as $c) {
                    $companies[] = [
                        'title' => $c['name'],
                        'text' => collect([collect($c['sectors'])->pluck('name')->first(), $c['city'], $c['region_name']])->filter()->implode(' · '),
                        'url' => route('companies.show', $c['slug']),
                    ];
                }
            }
        }

        return view('search.index', [
            'q' => $q,
            'ready' => $ready,
            'member' => $member,
            'groups' => array_filter([
                'companies' => $companies,
                'sectors' => $sectors,
                'news' => $news,
            ]),
        ]);
    }
}
