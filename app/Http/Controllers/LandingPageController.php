<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Application\Companies\Queries\ListHomepageCompanies;
use Application\Content\Queries\PublicStatistics;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Route;

/**
 * The FECAPME public homepage. Marketing figures come from PublicStatistics (admin: live or manual);
 * the directory teaser lists real, listed member companies. The former narrative
 * landing content stays available through `GET /api/v1/landing-page` and the
 * capabilities / sectors / engagement-model pages.
 */
final class LandingPageController extends Controller
{
    public function __construct(
        private readonly ListHomepageCompanies $homepageCompanies,
        private readonly PublicStatistics $stats,
    ) {}

    public function index(): View
    {
        $directory = ($this->homepageCompanies)(6);

        $link = static fn (string $name, string $fallback = '#'): string => Route::has($name) ? route($name) : $fallback;

        return view('welcome', [
            'stats' => $this->stats->homepage(),
            'companies' => $directory['companies'],
            'sectors' => $directory['sectors'],
            'regions' => $directory['regions'],
            'links' => [
                'join' => $link('membership.index'),
                'directory' => $link('companies.index'),
                'verify' => $link('verify.index', $link('membership.track')),
                'about' => $link('about'),
                'benefits' => $link('membership.index'),
                'programmes' => $link('projects'),
                'digital' => $link('developers'),
                'accounting' => $link('developers'),
                'erp' => $link('account.company.show'),
                'portal' => $link('account.show'),
            ],
        ]);
    }
}
