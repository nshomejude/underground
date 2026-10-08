<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;

/**
 * Static institutional pages. Copy comes from lang/{fr,en}/pages.php; the only live data
 * is the count of active member companies per region (companies.region).
 */
final class InstitutionalPagesController extends Controller
{
    public function governance(): View
    {
        return view('pages.governance');
    }

    public function regions(): View
    {
        /** @var array<string, int> $counts */
        $counts = DB::table('companies')
            ->whereNull('deleted_at')
            ->where('status', 'active')
            ->whereNotNull('region')
            ->groupBy('region')
            ->selectRaw('region, count(*) as total')
            ->pluck('total', 'region')
            ->map(static fn ($n): int => (int) $n)
            ->all();

        return view('pages.regions', [
            'regions' => array_keys((array) config('companies.regions', [])),
            'counts' => $counts,
        ]);
    }

    public function documents(): View
    {
        return view('pages.documents');
    }

    public function faq(): View
    {
        return view('pages.faq');
    }
}
