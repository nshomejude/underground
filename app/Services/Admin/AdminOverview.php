<?php

declare(strict_types=1);

namespace App\Services\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Infrastructure\Companies\Models\Company;
use Infrastructure\Persistence\Eloquent\Models\EventRecord;
use Infrastructure\Persistence\Eloquent\Models\InquiryRecord;
use Infrastructure\Persistence\Eloquent\Models\InsightRecord;
use Infrastructure\Persistence\Eloquent\Models\MembershipApplicationRecord;
use Infrastructure\Persistence\Eloquent\Models\ProjectRecord;

/**
 * Read-only figures for the admin dashboard and the sidebar badges.
 * Every number comes from a real table; deltas compare the last 30 days
 * with the 30 days before (null when there is no baseline).
 */
final class AdminOverview
{
    public const PENDING_APPLICATION_STATUSES = ['submitted', 'under_review'];

    public const OPEN_INQUIRY_STATUSES = ['received', 'under_review'];

    /** @var array<string, int>|null */
    private ?array $badges = null;

    /** @return array<string, int> route name => count shown as a sidebar badge */
    public function badges(): array
    {
        return $this->badges ??= array_filter([
            'admin.applications.index' => MembershipApplicationRecord::query()->whereIn('status', self::PENDING_APPLICATION_STATUSES)->count(),
            'admin.inquiries.index' => InquiryRecord::query()->whereIn('status', self::OPEN_INQUIRY_STATUSES)->count(),
        ]);
    }

    /** @var array<string, array{count: int, route: string}>|null */
    private ?array $alerts = null;

    /**
     * Top-bar alerts (triangle): items needing staff attention beyond the
     * review queues — verifications awaiting review, company documents
     * awaiting review and, for finance staff, open reconciliation exceptions.
     *
     * @return array<string, array{count: int, route: string}> key => count + target route (zero counts dropped)
     */
    public function alerts(bool $finance): array
    {
        if ($this->alerts !== null) {
            return $this->alerts;
        }

        $reviewable = ['submitted', 'in_review'];
        $alerts = [
            'verifications' => ['route' => 'admin.verifications.index', 'count' => DB::table('identity_verifications')->whereIn('status', $reviewable)->count()
                + DB::table('company_verifications')->whereIn('status', $reviewable)->count()],
            'documents' => ['route' => 'admin.companies.index', 'count' => DB::table('company_documents')->where('status', 'pending')->count()],
        ];

        if ($finance) {
            $alerts['reconciliation'] = ['route' => 'admin.payments.reconciliation', 'count' => DB::table('reconciliation_exceptions')->where('status', 'open')->count()];
        }

        return $this->alerts = array_filter($alerts, static fn (array $a): bool => $a['count'] > 0 && Route::has($a['route']));
    }

    /** @return list<array{key: string, value: int, delta: ?int, icon: string, tone: string, route: string}> */
    public function kpis(): array
    {
        $now = CarbonImmutable::now();

        $companies = Company::query()->where('status', 'active');
        $published = InsightRecord::query()->whereNotNull('published_at')->where('published_at', '<=', $now);

        return [
            [
                'key' => 'companies', 'icon' => 'users', 'tone' => 'green', 'route' => 'admin.companies.index',
                'value' => (clone $companies)->count(),
                'delta' => $this->growth((clone $companies), 'created_at'),
            ],
            [
                'key' => 'applications', 'icon' => 'file-text', 'tone' => 'gold', 'route' => 'admin.applications.index',
                'value' => MembershipApplicationRecord::query()->whereIn('status', self::PENDING_APPLICATION_STATUSES)->count(),
                'delta' => $this->periodChange(MembershipApplicationRecord::query(), 'created_at'),
            ],
            [
                'key' => 'programmes', 'icon' => 'target', 'tone' => 'deep', 'route' => 'admin.projects.index',
                'value' => ProjectRecord::query()->count(),
                'delta' => $this->growth(ProjectRecord::query(), 'created_at'),
            ],
            [
                'key' => 'communiques', 'icon' => 'newspaper', 'tone' => 'bronze', 'route' => 'admin.insights.index',
                'value' => (clone $published)->count(),
                'delta' => $this->growth((clone $published), 'published_at'),
            ],
            [
                'key' => 'events', 'icon' => 'calendar', 'tone' => 'blue', 'route' => 'admin.events.index',
                'value' => EventRecord::query()->where('date', '>=', $now->toDateString())->count(),
                'delta' => null,
            ],
            [
                'key' => 'messages', 'icon' => 'mail', 'tone' => 'red', 'route' => 'admin.inquiries.index',
                'value' => InquiryRecord::query()->whereIn('status', self::OPEN_INQUIRY_STATUSES)->count(),
                'delta' => $this->periodChange(InquiryRecord::query(), 'created_at'),
            ],
        ];
    }

    /** @return list<array{label: CarbonImmutable, value: int}> cumulative active companies at each month end */
    public function memberGrowth(int $months = 12): array
    {
        $start = CarbonImmutable::now()->startOfMonth()->subMonths($months - 1);
        $dates = Company::query()->where('status', 'active')->pluck('created_at')
            ->map(fn ($d) => CarbonImmutable::parse($d));

        $series = [];
        for ($i = 0; $i < $months; $i++) {
            $month = $start->addMonths($i);
            $end = $month->endOfMonth();
            $series[] = ['label' => $month, 'value' => $dates->filter(fn (CarbonImmutable $d) => $d->lte($end))->count()];
        }

        return $series;
    }

    /** @return array<string, int> status => count */
    public function applicationsByStatus(): array
    {
        $counts = MembershipApplicationRecord::query()
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($v) => (int) $v)
            ->all();

        $ordered = [];
        foreach (['submitted', 'under_review', 'approved', 'declined'] as $status) {
            $ordered[$status] = $counts[$status] ?? 0;
        }

        return $ordered;
    }

    /** @return array<string, int> region slug => active companies, every configured region present */
    public function membersByRegion(): array
    {
        $counts = Company::query()->where('status', 'active')->whereNotNull('region')
            ->select('region', DB::raw('count(*) as total'))
            ->groupBy('region')
            ->pluck('total', 'region')
            ->all();

        $regions = [];
        foreach (array_keys((array) config('companies.regions', [])) as $slug) {
            $regions[$slug] = (int) ($counts[$slug] ?? 0);
        }
        arsort($regions);

        return $regions;
    }

    public function recentApplications(int $limit = 5): Collection
    {
        return MembershipApplicationRecord::query()->latest('created_at')->limit($limit)->get();
    }

    public function recentCompanies(int $limit = 5): Collection
    {
        return Company::query()->latest('created_at')->limit($limit)->get();
    }

    public function recentCommuniques(int $limit = 3): Collection
    {
        return InsightRecord::query()->latest('updated_at')->limit($limit)->get();
    }

    public function upcomingEvents(int $limit = 3): Collection
    {
        return EventRecord::query()->where('date', '>=', now()->toDateString())->orderBy('date')->limit($limit)->get();
    }

    /** @return Collection<int, object> latest audited commands */
    public function activity(int $limit = 5): Collection
    {
        if (! Schema::hasTable('audit_logs')) {
            return collect();
        }

        return DB::table('audit_logs')->latest('created_at')->latest('id')->limit($limit)->get()
            ->map(function (object $row): object {
                $row->name = ucfirst(trim((string) preg_replace('/(?<!^)[A-Z]/', ' $0', class_basename((string) $row->command))));
                $row->at = $row->created_at ? CarbonImmutable::parse($row->created_at) : null;

                return $row;
            });
    }

    /** Percent change of the running total over the last 30 days. */
    private function growth($query, string $column): ?int
    {
        $before = (clone $query)->where($column, '<', now()->subDays(30))->count();
        $total = (clone $query)->count();

        return $before > 0 ? (int) round(($total - $before) / $before * 100) : null;
    }

    /** Percent change of new rows: last 30 days vs the 30 days before. */
    private function periodChange($query, string $column): ?int
    {
        $recent = (clone $query)->where($column, '>=', now()->subDays(30))->count();
        $previous = (clone $query)->whereBetween($column, [now()->subDays(60), now()->subDays(30)])->count();

        return $previous > 0 ? (int) round(($recent - $previous) / $previous * 100) : null;
    }
}
