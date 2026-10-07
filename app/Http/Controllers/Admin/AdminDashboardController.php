<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AdminOverview;
use Illuminate\Contracts\View\View;

/**
 * Landing page for staff at /admin: KPI cards, member growth, application
 * pipeline, members by region and the recent-activity panels. Read-only —
 * every figure comes from AdminOverview's real queries.
 */
final class AdminDashboardController extends Controller
{
    public function index(AdminOverview $overview): View
    {
        return view('admin.index', [
            'kpis' => $overview->kpis(),
            'growth' => $overview->memberGrowth(),
            'byStatus' => $overview->applicationsByStatus(),
            'byRegion' => $overview->membersByRegion(),
            'recentApplications' => $overview->recentApplications(),
            'recentCompanies' => $overview->recentCompanies(),
            'communiques' => $overview->recentCommuniques(),
            'upcomingEvents' => $overview->upcomingEvents(),
            'activity' => $overview->activity(),
        ]);
    }
}
