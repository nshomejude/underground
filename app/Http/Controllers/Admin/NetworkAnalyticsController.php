<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Application\Network\Opportunities\Queries\MatchmakingAnalytics;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Shared\Bus\QueryBus;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Admin matchmaking analytics: funnel, score bands, sectors, regions and response times (+ CSV). */
final class NetworkAnalyticsController extends Controller
{
    public function __construct(private readonly QueryBus $queries) {}

    public function index(Request $request): View
    {
        return view('admin.network.analytics', $this->report($request) + [
            'sectors' => (array) config('network.sectors'),
        ]);
    }

    public function csv(Request $request): StreamedResponse
    {
        $r = $this->report($request);
        $name = sprintf('matchmaking-%s-to-%s.csv', $r['range']['from'], $r['range']['to']);

        return response()->streamDownload(function () use ($r): void {
            $out = fopen('php://output', 'wb');
            fputcsv($out, ['section', 'key', 'metric', 'value']);
            foreach ($r['funnel'] as $metric => $value) {
                if (is_array($value)) {
                    foreach ($value as $currency => $amount) {
                        fputcsv($out, ['funnel', $currency, $metric, $amount]);
                    }

                    continue;
                }
                fputcsv($out, ['funnel', 'all', $metric, $value]);
            }
            foreach ($r['conversion'] as $metric => $value) {
                fputcsv($out, ['conversion', 'all', $metric, $value]);
            }
            foreach ($r['quality'] as $band => $row) {
                foreach ($row as $metric => $value) {
                    fputcsv($out, ['score_band', $band, $metric, $value]);
                }
            }
            foreach (['sectors', 'regions'] as $section) {
                foreach ($r['breakdown'][$section] as $row) {
                    foreach (['opportunities', 'responses', 'won'] as $metric) {
                        fputcsv($out, [$section, self::safe((string) $row['key']), $metric, $row[$metric]]);
                    }
                    foreach ($row['value_won'] as $currency => $amount) {
                        fputcsv($out, [$section, self::safe((string) $row['key']), 'value_won_'.$currency, $amount]);
                    }
                }
            }
            foreach ($r['response_times'] as $kind => $times) {
                foreach ($times as $metric => $value) {
                    fputcsv($out, ['response_time', $kind, $metric, $value]);
                }
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array<string, mixed> */
    private function report(Request $request): array
    {
        $v = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'sector' => ['nullable', Rule::in(array_keys((array) config('network.sectors')))],
            'region' => ['nullable', 'string', 'max:80'],
        ]);

        return $this->queries->ask(new MatchmakingAnalytics(
            $v['from'] ?? now()->subDays(29)->toDateString(),
            $v['to'] ?? now()->toDateString(),
            $v['sector'] ?? null,
            isset($v['region']) && trim($v['region']) !== '' ? trim($v['region']) : null,
        ));
    }

    /** Neutralise spreadsheet formula injection in free-text cells. */
    private static function safe(string $cell): string
    {
        return in_array($cell[0] ?? '', ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$cell : $cell;
    }
}
