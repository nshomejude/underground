<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Analytics;

use Application\Analytics\Queries\GetAnalytics;
use Application\Analytics\Queries\GetTransparencyStats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Shared\Bus\QueryBus;

/** GET /api/v1/analytics/{section} (analytics:read) and the public GET /api/v1/transparency. */
final class AnalyticsController extends Controller
{
    public function __construct(private readonly QueryBus $queries) {}

    public function show(Request $request, string $section): JsonResponse
    {
        [$from, $to] = self::range($request);

        return response()->json(['data' => $this->queries->ask(new GetAnalytics($section, $from, $to, (int) $request->user()->id))]);
    }

    public function transparency(): JsonResponse
    {
        return response()->json(['data' => $this->queries->ask(new GetTransparencyStats)])
            ->setPublic()->setMaxAge(300);
    }

    /** @return array{0: string, 1: string} default: the last 30 days */
    public static function range(Request $request, int $defaultDays = 30): array
    {
        $v = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $to = $v['to'] ?? now()->toDateString();

        return [$v['from'] ?? now()->parse($to)->subDays($defaultDays - 1)->toDateString(), $to];
    }
}
