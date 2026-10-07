<?php

declare(strict_types=1);

namespace Interfaces\Http\Web\Analytics;

use Application\Analytics\Queries\GetAnalytics;
use Application\Analytics\Queries\GetTransparencyStats;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Interfaces\Http\Api\V1\Analytics\AnalyticsController;
use Shared\Bus\QueryBus;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** /admin/analytics (dashboard + CSV export) and the public /transparency page. */
final class AnalyticsWebController extends Controller
{
    public function __construct(private readonly QueryBus $queries) {}

    public function index(Request $request): View
    {
        [$from, $to] = AnalyticsController::range($request, 90);
        $actor = (int) $request->user()->id;

        $sections = [];
        foreach (GetAnalytics::SECTIONS as $section) {
            $sections[$section] = $this->queries->ask(new GetAnalytics($section, $from, $to, $actor));
        }

        return view('admin.analytics.index', ['sections' => $sections, 'from' => $from, 'to' => $to]);
    }

    /** Streams one section as long-format CSV: kind, name, key, value. */
    public function export(Request $request, string $section): StreamedResponse
    {
        [$from, $to] = AnalyticsController::range($request, 90);
        $data = $this->queries->ask(new GetAnalytics($section, $from, $to, (int) $request->user()->id));

        return response()->streamDownload(function () use ($data): void {
            $out = fopen('php://output', 'wb');
            fputcsv($out, ['kind', 'name', 'key', 'value']);
            foreach ($data['summary'] as $name => $value) {
                fputcsv($out, ['summary', $name, '', $value]);
            }
            foreach ($data['series'] as $name => $points) {
                foreach ($points as $date => $value) {
                    fputcsv($out, ['series', $name, $date, $value]);
                }
            }
            foreach ($data['breakdowns'] as $name => $buckets) {
                foreach ($buckets as $label => $value) {
                    fputcsv($out, ['breakdown', $name, self::safe((string) $label), $value]);
                }
            }
            foreach ($data['table'] as $row) {
                fputcsv($out, ['row', (string) ($row['motion_id'] ?? ''), self::safe((string) ($row['title'] ?? '')), json_encode($row, JSON_THROW_ON_ERROR)]);
            }
            fclose($out);
        }, "analytics-{$section}-{$from}-{$to}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function transparency(): View
    {
        return view('analytics.transparency', ['stats' => $this->queries->ask(new GetTransparencyStats)]);
    }

    /** Neutralise spreadsheet formula injection in free-text cells. */
    private static function safe(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
